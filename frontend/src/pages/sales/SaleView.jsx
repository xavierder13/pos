// src/pages/sales/SaleView.jsx — /sales/:id: one sale or return: its receipt as printed, the amounts,
// payments, returns made against it, and Void (sale-void: only while its shift is open, with a reason)
// and Print. Returns are taken at the register (they need an open shift).

import { useCallback, useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { App, Button, Card, Col, Input, Modal, Row, Spin, Table } from 'antd';
import { PrinterOutlined, StopOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import ViewSection from '../../components/ViewSection';
import RecordNotFound from '../../components/RecordNotFound';
import PrintPortal from '../../components/print/PrintPortal';
import Receipt from '../../components/print/Receipt';
import useAuth from '../../hooks/useAuth';
import saleApi, { STATUTORY_LABELS, paymentLabel } from '../../services/sales/saleApi';
import storeSettingApi from '../../services/settings/storeSettingApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import SaleTags from './SaleTags';

const LIST_PATH = '/sales';

const SaleView = () => {
  const { id } = useParams();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [sale, setSale] = useState(null);
  const [settings, setSettings] = useState(null);
  const [state, setState] = useState('loading');
  const [voiding, setVoiding] = useState(false);
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [printing, setPrinting] = useState(false);

  const load = useCallback(async () => {
    try {
      const [{ data }, s] = await Promise.all([saleApi.get(id), storeSettingApi.get()]);
      setSale(data.data);
      setSettings(s.data.data);
      setState('ready');
    } catch (error) {
      if (error.response?.status !== 404) handleApiError(error, message);
      setState((st) => (st === 'loading' ? 'missing' : st));
    }
  }, [id, message]);

  useEffect(() => {
    const run = async () => { await load(); };
    run();
  }, [load]);

  const doVoid = async () => {
    setBusy(true);
    try {
      const { data } = await saleApi.void(sale.id, { reason: reason.trim() });
      message.success(data.message);
      setSale(data.data);
      setVoiding(false);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setBusy(false);
    }
  };

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Sale not found" backTo={LIST_PATH} />;

  const isReturn = sale.type === 'return';
  const columns = [
    { title: 'Item', key: 'name', render: (_, l) => <><Link to={`/products/${l.product_id}`}>{l.name}</Link><div className="muted-sm">{l.sku}{l.modifiers?.length ? ` · ${l.modifiers.map((m) => m.name).join(', ')}` : ''}</div></> },
    { title: 'Qty', key: 'q', width: 90, align: 'right', render: (_, l) => formatQty(l.quantity, l.unit) },
    { title: 'Price', dataIndex: 'price', key: 'p', width: 110, align: 'right', render: (v) => <span className="money">{formatMoney(v)}</span> },
    { title: 'Discounts', key: 'd', width: 130, align: 'right', render: (_, l) => { const d = l.discount_amount + l.statutory_discount + l.vat_exemption; return d ? <span className="money">−{formatMoney(d)}</span> : '—'; } },
    { title: 'VAT', dataIndex: 'vat_amount', key: 'v', width: 100, align: 'right', render: (v) => <span className="money">{formatMoney(v)}</span> },
    { title: 'Total', dataIndex: 'net_total', key: 't', width: 120, align: 'right', render: (v) => <strong className="money">{formatMoney(v)}</strong> },
    ...(!isReturn ? [{ title: 'Returned', dataIndex: 'returned_quantity', key: 'r', width: 100, align: 'right', render: (v, l) => (v ? formatQty(v, l.unit) : '—') }] : []),
  ];

  return (
    <>
      <ViewHeader backTo={LIST_PATH} title={sale.number} tags={<SaleTags sale={sale} />}
        subtitle={`${formatDateTime(sale.completed_at)} · ${sale.terminal?.code} · ${sale.user?.name}`}
        extra={<>
          <Button icon={<PrinterOutlined />} onClick={() => setPrinting(true)}>Print</Button>
          {!isReturn && sale.status === 'completed' && can('sale-void') && (
            <Button danger icon={<StopOutlined />} onClick={() => { setReason(''); setVoiding(true); }}>Void</Button>
          )}
        </>} />

      <Row gutter={[16, 16]}>
        <Col xs={24} xl={16}>
          <Card title={`Lines (${sale.lines.length})`} size="small">
            <Table rowKey="id" size="middle" columns={columns} dataSource={sale.lines} pagination={false} scroll={{ x: 760 }} />
          </Card>
          <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
            <Col xs={24} md={12}>
              <ViewSection title="Amounts" items={[
                ['Subtotal', <span key="s" className="money">{formatMoney(sale.subtotal)}</span>],
                ['Discount', sale.discount_amount ? <span key="d" className="money">−{formatMoney(sale.discount_amount)} ({Number(sale.discount_pct)}%)</span> : null],
                ['SC/PWD VAT exemption', sale.vat_exemption ? <span key="v" className="money">−{formatMoney(sale.vat_exemption)}</span> : null],
                ['SC/PWD discount', sale.statutory_discount ? <span key="sd" className="money">−{formatMoney(sale.statutory_discount)}</span> : null],
                [isReturn ? 'Refunded' : 'Total', <strong key="t" className="money">{formatMoney(sale.total)}</strong>],
                ['VATable sales', <span key="vs" className="money">{formatMoney(sale.vatable_sales)}</span>],
                ['VAT', <span key="va" className="money">{formatMoney(sale.vat_amount)}</span>],
                ['VAT-exempt sales', <span key="e" className="money">{formatMoney(sale.exempt_sales)}</span>],
                ['Zero-rated sales', <span key="z" className="money">{formatMoney(sale.zero_rated_sales)}</span>],
              ]} />
            </Col>
            <Col xs={24} md={12}>
              <ViewSection title={isReturn ? 'Refund' : 'Payments'} items={[
                ...sale.payments.map((p) => [`${paymentLabel(p)}${p.reference ? ` · ${p.reference}` : ''}`,
                  <span key={p.id} className="money">{formatMoney(p.amount)}{p.tendered && p.tendered !== p.amount ? ` (tendered ${formatMoney(p.tendered)})` : ''}</span>]),
                ...(sale.change_amount ? [['Change', <span key="c" className="money">{formatMoney(sale.change_amount)}</span>]] : []),
                ...(sale.approver ? [['Approved by', sale.approver.name]] : []),
                ['Customer', sale.customer ? <Link key="cu" to={`/customers/${sale.customer.id}`}>{sale.customer.name}</Link> : 'Walk-in'],
                ...(sale.statutory_type ? [[STATUTORY_LABELS[sale.statutory_type], `${sale.statutory_name} · ID ${sale.statutory_id_no}`]] : []),
                ...(sale.points_earned || sale.points_redeemed ? [['Points', `${sale.points_earned ? `+${sale.points_earned} earned` : ''} ${sale.points_redeemed ? `${sale.points_redeemed} ${isReturn ? 'taken back' : 'used'}` : ''}`]] : []),
                ...(isReturn ? [['For invoice', sale.original ? <Link key="o" to={`/sales/${sale.original.id}`}>{sale.original.number}</Link> : null], ['Reason', sale.reason]] : []),
                ...(sale.returns?.length ? [['Returns', sale.returns.map((r) => <div key={r.id}><Link to={`/sales/${r.id}`}>{r.number}</Link> · <span className="money">−{formatMoney(r.total)}</span></div>)]] : []),
                ...(sale.status === 'voided' ? [['Voided', `${formatDateTime(sale.voided_at)} by ${sale.voider?.name}: ${sale.void_reason}`]] : []),
                ['Stock document', sale.stock_document_id ? <Link key="sd" to={`/inventory/documents/${sale.stock_document_id}`}>View movements</Link> : 'No stocked items'],
                ['Shift', sale.shift_id ? <Link key="sh" to={`/shifts/${sale.shift_id}`}>#{sale.shift_id}</Link> : null],
              ]} />
            </Col>
          </Row>
        </Col>
        <Col xs={24} xl={8}>
          <Card title="Receipt" size="small"><div className="slip-preview"><Receipt sale={sale} settings={settings} /></div></Card>
        </Col>
      </Row>

      <Modal open={voiding} title={`Void ${sale.number}?`} keyboard={false} onCancel={() => setVoiding(false)} okText="Void sale"
        okButtonProps={{ danger: true, disabled: !reason.trim(), loading: busy }} onOk={doVoid}>
        <p>The stock goes back and loyalty points are undone. The invoice number stays in the journal, marked voided. Only a sale of a shift that is still open can be voided: otherwise take a return at the register.</p>
        <Input.TextArea rows={2} autoFocus placeholder="Reason (required)" maxLength={255} value={reason} onChange={(e) => setReason(e.target.value)} />
      </Modal>
      {printing && <PrintPortal onDone={() => setPrinting(false)}><Receipt sale={sale} settings={settings} reprint /></PrintPortal>}
    </>
  );
};

export default SaleView;
