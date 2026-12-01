// src/pages/sales/SaleView.jsx — /sales/:id, one sales invoice or refund, laid out like the invoice:
// lines, the PH VAT breakdown (VATable / VAT / VAT-exempt / zero-rated), the SC/PWD holder, payments,
// and its refunds (or, for a refund, the sale it came from). Read only: a sale never changes. Refund
// (sale-refund) opens RefundModal for what is left.

import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { App, Button, Col, Row, Spin, Table, Tag } from 'antd';
import { RollbackOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import ViewSection from '../../components/ViewSection';
import AuditHistory from '../../components/AuditHistory';
import RecordNotFound from '../../components/RecordNotFound';
import useAuth from '../../hooks/useAuth';
import saleApi, { PAYMENT_METHODS, SALE_TYPES } from '../../services/sales/saleApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import { TAX_CLASSES } from '../../utils/tax';
import RefundModal from './RefundModal';
import './sales.css';

const LIST_PATH = '/sales';
const money = (minor, sign = '') => <span className="money">{sign}{formatMoney(minor)}</span>;

const SaleView = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [sale, setSale] = useState(null);
  const [state, setState] = useState('loading');   // loading | ready | missing
  const [refunding, setRefunding] = useState(false);

  const load = useCallback(async () => {
    try {
      const { data } = await saleApi.getById(id);
      setSale(data.data);
      setState('ready');
    } catch (error) {
      if (error.response?.status !== 404) handleApiError(error, message);
      setState((s) => (s === 'loading' ? 'missing' : s));
    }
  }, [id, message]);

  useEffect(() => {
    const run = async () => { setState('loading'); await load(); };
    run();
  }, [load]);

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Sale not found" backTo={LIST_PATH} />;

  const isRefund = sale.type === 'refund';
  const leftToRefund = !isRefund && sale.lines.some((l) => l.quantity > (l.refunded_quantity ?? 0));
  const sign = isRefund ? '−' : '';

  const columns = [
    {
      title: 'Item', key: 'item',
      render: (_, l) => (
        <>
          <div>{l.name}</div>
          <small className="sale-muted">{l.sku}{l.sc_pwd_applied ? ' · SC/PWD' : ''}</small>
        </>
      ),
    },
    { title: 'Qty', key: 'qty', width: 90, align: 'right', render: (_, l) => <span className="money">{formatQty(l.quantity, l.unit)}</span> },
    { title: 'Price', dataIndex: 'unit_price', key: 'price', width: 110, align: 'right', render: (v) => money(v) },
    {
      title: 'Tax', dataIndex: 'invoice_class', key: 'class', width: 110,
      render: (c) => <Tag color={TAX_CLASSES[c]?.color}>{TAX_CLASSES[c]?.label ?? c}</Tag>,
    },
    {
      title: 'Less', key: 'less', width: 110, align: 'right',
      render: (_, l) => (l.discount_amount + l.vat_exempt_amount ? money(l.discount_amount + l.vat_exempt_amount, '−') : '—'),
    },
    { title: 'Amount', dataIndex: 'net_amount', key: 'net', width: 120, align: 'right', render: (v) => money(v) },
    ...(!isRefund ? [{
      title: 'Refunded', key: 'refunded', width: 100, align: 'right',
      render: (_, l) => (l.refunded_quantity ? <Tag color="volcano">{formatQty(l.refunded_quantity, l.unit)}</Tag> : '—'),
    }] : []),
  ];

  const totals = [
    ['Subtotal', money(sale.subtotal)],
    sale.vat_exempt_amount > 0 && [`Less VAT (${sale.statutory?.label ?? 'SC/PWD'})`, money(sale.vat_exempt_amount, '−')],
    sale.sc_pwd_discount_amount > 0 && [`${sale.statutory?.label ?? 'SC/PWD'} discount`, money(sale.sc_pwd_discount_amount, '−')],
    sale.discount_amount > 0 && [`Discount ${sale.discount_pct}%`, money(sale.discount_amount, '−')],
    [isRefund ? 'Refund total' : 'Total', <strong key="t">{money(sale.total, sign)}</strong>],
    ['VATable sales', money(sale.vatable_sales)],
    [`VAT ${sale.vat_rate_bp / 100}%`, money(sale.vat_amount)],
    ['VAT-exempt sales', money(sale.vat_exempt_sales)],
    ['Zero-rated sales', money(sale.zero_rated_sales)],
  ].filter(Boolean);

  return (
    <>
      <ViewHeader
        backTo={LIST_PATH}
        title={sale.display_number}
        tags={<>
          <Tag color={SALE_TYPES[sale.type]?.color}>{isRefund ? 'Refund' : 'Sales invoice'}</Tag>
          {sale.statutory && <Tag color="purple">{sale.statutory.label}</Tag>}
        </>}
        subtitle={`${formatDateTime(sale.completed_at)} · ${sale.terminal.code} at ${sale.location.name} · ${sale.user.name}`}
        extra={!isRefund && can('sale-refund') && (
          <Button icon={<RollbackOutlined />} disabled={!leftToRefund} onClick={() => setRefunding(true)}>
            {leftToRefund ? 'Refund' : 'Fully refunded'}
          </Button>
        )}
      />

      <Row gutter={[16, 16]}>
        <Col xs={24} xl={16}>
          <ViewSection title={isRefund ? 'Refunded items' : 'Items'}>
            <Table rowKey="id" size="small" columns={columns} dataSource={sale.lines} pagination={false} scroll={{ x: 640 }} />
          </ViewSection>
        </Col>
        <Col xs={24} xl={8}>
          <ViewSection title="Totals" items={totals} />
        </Col>

        <Col xs={24} xl={8}>
          <ViewSection title={isRefund ? 'Money back' : 'Payments'} items={[
            ...sale.payments.map((p) => [
              `${PAYMENT_METHODS[p.method]?.label ?? p.method}${p.reference ? ` · ${p.reference}` : ''}`, money(p.amount),
            ]),
            ...(sale.change_amount > 0 ? [['Change', money(sale.change_amount)]] : []),
          ]} />
        </Col>
        {sale.statutory && (
          <Col xs={24} xl={8}>
            <ViewSection title={`${sale.statutory.label} details`} items={[
              ['Name', sale.statutory.name],
              ['ID number', sale.statutory.id_no],
              ['TIN', sale.statutory.tin],
            ]} />
          </Col>
        )}
        <Col xs={24} xl={8}>
          <ViewSection title="Terminal" items={[
            ['Terminal', `${sale.terminal.code} · ${sale.terminal.name}`],
            ['Store', sale.location.name],
            ['MIN', sale.terminal.machine_id],
            ['Serial no.', sale.terminal.serial_no],
            ['PTU no.', sale.terminal.ptu_no],
          ]} />
        </Col>

        {isRefund ? (
          <Col xs={24} xl={8}>
            <ViewSection title="Refund" items={[
              ['Of sale', sale.original && <Link key="o" to={`/sales/${sale.original.id}`}>{sale.original.display_number}</Link>],
              ['Reason', sale.reason],
              ['Back to stock', sale.restocked ? 'Yes' : 'No'],
              ['Note', sale.note],
            ]} />
          </Col>
        ) : sale.refunds.length > 0 && (
          <Col xs={24} xl={8}>
            <ViewSection title="Refunds" items={sale.refunds.map((r) => [
              <Link key={r.id} to={`/sales/${r.id}`}>{r.display_number}</Link>,
              <span key={`t${r.id}`}>{money(r.total, '−')} <small className="sale-muted">· {r.reason} · {formatDateTime(r.completed_at)}</small></span>,
            ])} />
          </Col>
        )}

        {!isRefund && (
          <Col xs={24}>
            <AuditHistory record="Sale" recordId={sale.id} />
          </Col>
        )}
      </Row>

      {refunding && (
        <RefundModal sale={sale} onClose={() => setRefunding(false)}
          onRefunded={(refund) => { setRefunding(false); navigate(`/sales/${refund.id}`); }} />
      )}
    </>
  );
};

export default SaleView;
