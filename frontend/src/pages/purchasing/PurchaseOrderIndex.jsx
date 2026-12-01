// src/pages/purchasing/PurchaseOrderIndex.jsx — /purchasing/orders: purchase orders, newest first.

import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Button, Input, Select, Space, Table, Tag, Tooltip } from 'antd';
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import LocationSelect from '../../components/inputs/LocationSelect';
import SupplierSelect from '../../components/inputs/SupplierSelect';
import usePagedList from '../../hooks/usePagedList';
import useAuth from '../../hooks/useAuth';
import purchaseOrderApi, { PO_STATUS } from '../../services/purchasing/purchaseOrderApi';
import { formatDate, formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import PurchaseOrderFormModal from './PurchaseOrderFormModal';

const PurchaseOrderIndex = () => {
  const navigate = useNavigate();
  const { can } = useAuth();
  const list = usePagedList(purchaseOrderApi.list);
  const [creating, setCreating] = useState(false);

  const columns = [
    { title: 'Number', dataIndex: 'number', key: 'number', width: 130, render: (n, p) => <Link to={`/purchasing/orders/${p.id}`}>{n}</Link> },
    { title: 'Status', dataIndex: 'status', key: 'status', width: 150, render: (s) => <Tag color={PO_STATUS[s]?.color}>{PO_STATUS[s]?.label}</Tag> },
    { title: 'Supplier', key: 'supplier', ellipsis: true, render: (_, p) => p.supplier?.name },
    { title: 'Deliver to', key: 'location', width: 110, render: (_, p) => <Tag>{p.location?.code}</Tag> },
    { title: 'Expected', dataIndex: 'expected_date', key: 'exp', width: 130, render: (d) => (d ? formatDate(d) : '—') },
    { title: 'Lines', dataIndex: 'lines_count', key: 'lines', width: 70, align: 'right' },
    { title: 'Total', dataIndex: 'total', key: 'total', width: 140, align: 'right', render: (t) => <span className="money">{formatMoney(t)}</span> },
    { title: 'Created', dataIndex: 'created_at', key: 'created', width: 180, render: formatDateTime },
  ];

  return (
    <>
      <PageHeader title="Purchase orders" subtitle="Order from suppliers, receive into stock"
        extra={can('purchase-order-create') && <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>New order</Button>} />
      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="PO number" allowClear style={{ width: 200 }} onSearch={(search) => list.reload({ search: search || undefined })} />
        <Select placeholder="Status" allowClear style={{ width: 160 }} value={list.params.status} onChange={(status) => list.reload({ status })}
          options={Object.entries(PO_STATUS).map(([value, s]) => ({ value, label: s.label }))} />
        <SupplierSelect allowClear style={{ width: 240 }} value={list.params.supplier_id} onChange={(id) => list.reload({ supplier_id: id })} />
        <LocationSelect allowAll value={list.params.location_id ?? null} onChange={(id) => list.reload({ location_id: id ?? undefined })} style={{ width: 200 }} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>
      <Table rowKey="id" columns={columns} dataSource={list.items} loading={list.loading} scroll={{ x: 1000 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} order${n === 1 ? '' : 's'}` }} />
      {creating && <PurchaseOrderFormModal onClose={() => setCreating(false)} onSaved={(po) => navigate(`/purchasing/orders/${po.id}`)} />}
    </>
  );
};

export default PurchaseOrderIndex;
