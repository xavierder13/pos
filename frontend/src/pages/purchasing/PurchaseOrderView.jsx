// src/pages/purchasing/PurchaseOrderView.jsx — /purchasing/orders/:id: one purchase order: lines with what was
// received, the receipts posted against it, and its actions by status: draft → Edit / Send / Delete;
// ordered or partial → Receive; draft or ordered → Cancel.

import { useCallback, useEffect, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { App, Button, Card, Col, Popconfirm, Progress, Row, Spin, Table, Tag } from 'antd';
import { DeleteOutlined, EditOutlined, ImportOutlined, SendOutlined, StopOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import ViewSection from '../../components/ViewSection';
import RecordNotFound from '../../components/RecordNotFound';
import AuditHistory from '../../components/AuditHistory';
import Attachments from '../../components/Attachments';
import useAuth from '../../hooks/useAuth';
import purchaseOrderApi, { PO_STATUS } from '../../services/purchasing/purchaseOrderApi';
import handleApiError from '../../utils/handleApiError';
import { formatDate, formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import PurchaseOrderFormModal from './PurchaseOrderFormModal';
import ReceiveModal from './ReceiveModal';

const LIST = '/purchasing/orders';

const PurchaseOrderView = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [po, setPo] = useState(null);
  const [state, setState] = useState('loading');
  const [dialog, setDialog] = useState(null);   // edit | receive

  const load = useCallback(async () => {
    try {
      const { data } = await purchaseOrderApi.get(id);
      setPo(data.data);
      setState('ready');
    } catch (error) {
      if (error.response?.status !== 404) handleApiError(error, message);
      setState((s) => (s === 'loading' ? 'missing' : s));
    }
  }, [id, message]);

  useEffect(() => {
    const run = async () => { await load(); };
    run();
  }, [load]);

  const act = async (call, after) => {
    try {
      const { data } = await call(po.id);
      message.success(data.message);
      if (after) after(); else setPo(data.data);
    } catch (error) {
      handleApiError(error, message);
    }
  };

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Purchase order not found" backTo={LIST} />;

  const st = PO_STATUS[po.status];
  const canEdit = can('purchase-order-edit');
  const ordered = po.lines.reduce((s, l) => s + l.quantity, 0);
  const received = po.lines.reduce((s, l) => s + l.received_quantity, 0);

  return (
    <>
      <ViewHeader backTo={LIST} title={po.number} tags={<Tag color={st?.color}>{st?.label}</Tag>}
        subtitle={`${po.supplier?.name} → ${po.location?.code} · by ${po.user?.name} ${formatDateTime(po.created_at)}`}
        extra={<>
          {po.status === 'draft' && canEdit && <Button icon={<EditOutlined />} onClick={() => setDialog('edit')}>Edit</Button>}
          {po.status === 'draft' && canEdit && (
            <Popconfirm title="Send this order?" description="It can't be edited afterwards." okText="Send" onConfirm={() => act(purchaseOrderApi.order)}>
              <Button type="primary" icon={<SendOutlined />}>Mark as ordered</Button>
            </Popconfirm>
          )}
          {['ordered', 'partial'].includes(po.status) && can('purchase-order-receive') && (
            <Button type="primary" icon={<ImportOutlined />} onClick={() => setDialog('receive')}>Receive</Button>
          )}
          {['draft', 'ordered'].includes(po.status) && canEdit && (
            <Popconfirm title="Cancel this order?" okText="Cancel order" okButtonProps={{ danger: true }} onConfirm={() => act(purchaseOrderApi.cancel)}>
              <Button danger icon={<StopOutlined />}>Cancel order</Button>
            </Popconfirm>
          )}
          {po.status === 'draft' && canEdit && (
            <Popconfirm title="Delete this draft?" okText="Delete" okButtonProps={{ danger: true }} onConfirm={() => act(purchaseOrderApi.remove, () => navigate(LIST))}>
              <Button danger icon={<DeleteOutlined />} />
            </Popconfirm>
          )}
        </>} />
      <Row gutter={[16, 16]}>
        <Col xs={24} xl={16}>
          <Card title={`Lines (${po.lines.length})`} size="small">
            <Table rowKey="id" size="middle" pagination={false} dataSource={po.lines} scroll={{ x: 640 }} columns={[
              { title: 'Product', key: 'p', render: (_, l) => <Link to={`/products/${l.product_id}`}>{l.product.sku} · {l.product.name}</Link> },
              { title: 'Ordered', key: 'q', width: 110, align: 'right', render: (_, l) => formatQty(l.quantity, l.product.unit) },
              { title: 'Received', key: 'r', width: 110, align: 'right', render: (_, l) => formatQty(l.received_quantity, l.product.unit) },
              { title: 'Unit cost', dataIndex: 'unit_cost', key: 'c', width: 120, align: 'right', render: (c) => <span className="money">{formatMoney(c)}</span> },
              { title: 'Line total', key: 't', width: 130, align: 'right', render: (_, l) => <span className="money">{formatMoney(Math.round(l.unit_cost * l.quantity))}</span> },
            ]} />
          </Card>
        </Col>
        <Col xs={24} xl={8}>
          <ViewSection title="Order" items={[
            ['Supplier', <Link key="s" to={`/suppliers/${po.supplier.id}`}>{po.supplier.name}</Link>],
            ['Terms', po.supplier.payment_terms ? `${po.supplier.payment_terms} days` : 'Cash / COD'],
            ['Deliver to', `${po.location.code} · ${po.location.name}`],
            ['Expected', po.expected_date ? formatDate(po.expected_date) : null],
            ['Ordered', po.ordered_at ? formatDateTime(po.ordered_at) : null],
            ['Total', <strong key="t" className="money">{formatMoney(po.total)}</strong>],
            ['Received', <Progress key="p" percent={ordered ? Math.round((received / ordered) * 100) : 0} size="small" />],
            ['Note', po.note],
          ]} />
          <Card title="Receipts" size="small" style={{ marginTop: 16 }}>
            {po.receipts.length === 0 ? <span className="muted-sm">Nothing received yet</span> : po.receipts.map((r) => (
              <div key={r.id}><Link to={`/inventory/documents/${r.id}`}>{r.number}</Link> · {formatDateTime(r.created_at)}{r.reference ? ` · ${r.reference}` : ''}</div>
            ))}
          </Card>
        </Col>
        <Col xs={24} xl={12}><Attachments type="purchase-order" recordId={po.id} /></Col>
        <Col xs={24} xl={12}><AuditHistory record="Purchase Order" recordId={po.id} /></Col>
      </Row>
      {dialog === 'edit' && <PurchaseOrderFormModal record={po} onClose={() => setDialog(null)} onSaved={(d) => { setDialog(null); setPo(d); }} />}
      {dialog === 'receive' && <ReceiveModal order={po} onClose={() => setDialog(null)} onPosted={() => { setDialog(null); load(); }} />}
    </>
  );
};

export default PurchaseOrderView;
