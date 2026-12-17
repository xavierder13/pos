// src/pages/shifts/ShiftView.jsx — /shifts/:id: one shift's reading (X live while open, Z frozen once
// closed) as printed, its pay-ins / pay-outs, and its sales.

import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { App, Button, Card, Col, Row, Spin, Table, Tag } from 'antd';
import { PrinterOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import ViewSection from '../../components/ViewSection';
import RecordNotFound from '../../components/RecordNotFound';
import PrintPortal from '../../components/print/PrintPortal';
import ReadingSlip from '../../components/print/ReadingSlip';
import usePagedList from '../../hooks/usePagedList';
import useAuth from '../../hooks/useAuth';
import shiftApi from '../../services/shifts/shiftApi';
import saleApi from '../../services/sales/saleApi';
import storeSettingApi from '../../services/settings/storeSettingApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import { denominationLabel } from '../../utils/denominations';
import SaleTags from '../sales/SaleTags';
import OverShort from './OverShort';

const ShiftSales = ({ shiftId }) => {
  const list = usePagedList(saleApi.list, { shift_id: shiftId, per_page: 10 });
  return (
    <Table rowKey="id" size="middle" dataSource={list.items} loading={list.loading}
      onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
      pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, hideOnSinglePage: true }}
      columns={[
        { title: 'Number', dataIndex: 'number', key: 'n', render: (n, s) => <Link to={`/sales/${s.id}`}>{n}</Link> },
        { title: 'Type', key: 't', render: (_, s) => <SaleTags sale={s} /> },
        { title: 'Time', dataIndex: 'completed_at', key: 'd', render: formatDateTime },
        { title: 'Total', dataIndex: 'total', key: 'total', align: 'right', render: (t, s) => <span className="money">{s.type === 'return' ? '−' : ''}{formatMoney(t)}</span> },
      ]} />
  );
};

const ShiftView = () => {
  const { id } = useParams();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [shift, setShift] = useState(null);
  const [settings, setSettings] = useState(null);
  const [state, setState] = useState('loading');
  const [printing, setPrinting] = useState(false);

  useEffect(() => {
    let alive = true;
    Promise.all([shiftApi.get(id), storeSettingApi.get()])
      .then(([{ data }, s]) => { if (alive) { setShift(data.data); setSettings(s.data.data); setState('ready'); } })
      .catch((error) => {
        if (error.response?.status !== 404) handleApiError(error, message);
        if (alive) setState('missing');
      });
    return () => { alive = false; };
  }, [id, message]);

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Shift not found" backTo="/shifts" />;

  const r = shift.report;
  return (
    <>
      <ViewHeader backTo="/shifts" title={`Shift #${shift.id}`}
        tags={shift.status === 'open' ? <Tag color="green">Open · X reading</Tag> : <Tag>Closed · Z #{shift.z_number}</Tag>}
        subtitle={`${shift.terminal?.code} · ${shift.terminal?.name} · opened ${formatDateTime(shift.opened_at)} by ${shift.user?.name}`}
        extra={<Button icon={<PrinterOutlined />} onClick={() => setPrinting(true)}>Print {r.kind} reading</Button>} />
      <Row gutter={[16, 16]}>
        <Col xs={24} xl={16}>
          <Row gutter={[16, 16]}>
            <Col xs={24} md={12}>
              <ViewSection title="Cash" items={[
                ['Opening float', <span key="f" className="money">{formatMoney(r.cash.opening_float)}</span>],
                ['Cash sales', r.blind ? null : <span key="s" className="money">{formatMoney(r.cash.cash_sales)}</span>],
                ['Cash refunds', r.blind ? null : <span key="r" className="money">−{formatMoney(r.cash.cash_refunds)}</span>],
                ['Pay-ins · pay-outs', <span key="p" className="money">{formatMoney(r.cash.pay_in)} · −{formatMoney(r.cash.pay_out)}</span>],
                ['Expected', r.blind ? <Tag key="e">Hidden until the count (blind close)</Tag> : <strong key="e" className="money">{formatMoney(r.cash.expected)}</strong>],
                ['Counted', shift.counted_cash === null ? 'Not closed yet' : <span key="c" className="money">{formatMoney(shift.counted_cash)}</span>],
                ['Over / short', <OverShort key="o" value={shift.cash_difference} />],
                ['Closed', shift.closed_at ? `${formatDateTime(shift.closed_at)} by ${shift.closer?.name}` : null],
                ['Notes', shift.notes],
              ]} />
              {shift.cash_count?.length > 0 && (
                <ViewSection title="Cash count" items={shift.cash_count.map((c) => [`${denominationLabel(c.value)} × ${c.pieces}`,
                  <span key={c.value} className="money">{formatMoney(c.value * c.pieces)}</span>])} />
              )}
            </Col>
            <Col xs={24} md={12}>
              <ViewSection title="Pay-ins, pay-outs, no-sale openings">
                {shift.cash_movements.length === 0 ? <span className="muted-sm">None</span> : (
                  <Table rowKey="id" size="small" pagination={false} dataSource={shift.cash_movements} columns={[
                    { title: 'Type', dataIndex: 'type', key: 't', render: (t) => ({ pay_in: <Tag color="green">In</Tag>, pay_out: <Tag color="orange">Out</Tag>, no_sale: <Tag>No sale</Tag> }[t]) },
                    { title: 'Reason', dataIndex: 'reason', key: 'r', ellipsis: true },
                    { title: 'Amount', dataIndex: 'amount', key: 'a', align: 'right', render: (a) => <span className="money">{formatMoney(a)}</span> },
                  ]} />
                )}
              </ViewSection>
            </Col>
            <Col xs={24}>
              <Card title="Sales and returns" size="small">
                {can('sale-list') || can('sale-return') ? <ShiftSales shiftId={shift.id} /> : <span className="muted-sm">You can't see sales.</span>}
              </Card>
            </Col>
          </Row>
        </Col>
        <Col xs={24} xl={8}>
          <Card title={`${r.kind} reading`} size="small"><div className="slip-preview"><ReadingSlip report={r} settings={settings} cashier={shift.user?.name} /></div></Card>
        </Col>
      </Row>
      {printing && <PrintPortal onDone={() => setPrinting(false)}><ReadingSlip report={r} settings={settings} cashier={shift.user?.name} /></PrintPortal>}
    </>
  );
};

export default ShiftView;
