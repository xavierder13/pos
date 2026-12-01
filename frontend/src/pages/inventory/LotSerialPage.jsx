// src/pages/inventory/LotSerialPage.jsx — /inventory/lots: tracked stock. "Lots" lists batches holding stock,
// soonest expiry first (expired in red, within 30 days in orange), filterable by expiry window and location;
// "Serials" finds a unit by serial number: where it is, or the sale that took it.

import { Link } from 'react-router-dom';
import { Button, Input, Select, Space, Table, Tabs, Tag, Tooltip } from 'antd';
import { ReloadOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import PageHeader from '../../components/PageHeader';
import LocationSelect from '../../components/inputs/LocationSelect';
import usePagedList from '../../hooks/usePagedList';
import inventoryApi from '../../services/inventory/inventoryApi';
import { formatDateTime } from '../../utils/formatDate';
import { formatQty } from '../../utils/quantity';

const expiryTag = (d) => {
  if (!d) return <Tag>No expiry</Tag>;
  const days = dayjs(d).startOf('day').diff(dayjs().startOf('day'), 'day');
  if (days < 0) return <Tag color="red">Expired {dayjs(d).format('MMM D, YYYY')}</Tag>;
  if (days <= 30) return <Tag color="orange">{dayjs(d).format('MMM D, YYYY')} · {days} day{days === 1 ? '' : 's'}</Tag>;
  return <Tag color="green">{dayjs(d).format('MMM D, YYYY')}</Tag>;
};

const Lots = () => {
  const list = usePagedList(inventoryApi.lots);
  return (
    <>
      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="Lot no. or product" allowClear style={{ width: 240 }} onSearch={(search) => list.reload({ search: search || undefined })} />
        <Select placeholder="Expiry" allowClear style={{ width: 200 }} value={list.params.expiring_within} onChange={(v) => list.reload({ expiring_within: v })}
          options={[{ value: 0, label: 'Expired' }, { value: 30, label: 'Expiring in 30 days' }, { value: 60, label: 'In 60 days' }, { value: 90, label: 'In 90 days' }]} />
        <LocationSelect allowAll value={list.params.location_id ?? null} onChange={(id) => list.reload({ location_id: id ?? undefined })} style={{ width: 220 }} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>
      <Table rowKey="id" dataSource={list.items} loading={list.loading} scroll={{ x: 800 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} lot${n === 1 ? '' : 's'}` }}
        columns={[
          { title: 'Product', key: 'p', render: (_, l) => <Link to={`/products/${l.product.id}`}>{l.product.sku} · {l.product.name}</Link> },
          { title: 'Lot', dataIndex: 'lot_no', key: 'lot', width: 160 },
          { title: 'Expiry', dataIndex: 'expiry_date', key: 'exp', width: 230, render: expiryTag },
          { title: 'Location', key: 'loc', width: 110, render: (_, l) => <Tag>{l.location.code}</Tag> },
          { title: 'On hand', key: 'q', width: 120, align: 'right', render: (_, l) => <strong className="money">{formatQty(l.quantity, l.product.unit)}</strong> },
        ]} />
    </>
  );
};

const STATUS = { in_stock: { label: 'In stock', color: 'green' }, sold: { label: 'Sold', color: 'volcano' }, out: { label: 'Out', color: 'default' } };

const Serials = () => {
  const list = usePagedList(inventoryApi.serials);
  return (
    <>
      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="Serial number or product" allowClear style={{ width: 260 }} onSearch={(search) => list.reload({ search: search || undefined })} />
        <Select placeholder="Status" allowClear style={{ width: 140 }} value={list.params.status} onChange={(status) => list.reload({ status })}
          options={Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label }))} />
        <LocationSelect allowAll value={list.params.location_id ?? null} onChange={(id) => list.reload({ location_id: id ?? undefined })} style={{ width: 220 }} />
      </Space>
      <Table rowKey="id" dataSource={list.items} loading={list.loading} scroll={{ x: 800 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} unit${n === 1 ? '' : 's'}` }}
        columns={[
          { title: 'Serial', dataIndex: 'serial', key: 's', width: 200, render: (s) => <strong>{s}</strong> },
          { title: 'Product', key: 'p', render: (_, r) => <Link to={`/products/${r.product.id}`}>{r.product.sku} · {r.product.name}</Link> },
          { title: 'Status', dataIndex: 'status', key: 'st', width: 110, render: (s) => <Tag color={STATUS[s]?.color}>{STATUS[s]?.label}</Tag> },
          { title: 'Where', key: 'w', width: 220, render: (_, r) => (r.location ? <Tag>{r.location.code}</Tag> : r.sale ? <Link to={`/sales/${r.sale.id}`}>{r.sale.number}</Link> : '—') },
          { title: 'Last change', dataIndex: 'updated_at', key: 'u', width: 180, render: formatDateTime },
        ]} />
    </>
  );
};

const LotSerialPage = () => (
  <>
    <PageHeader title="Lots & serials" subtitle="Batch expiry and serial-numbered units (products with tracking on)" />
    <Tabs items={[{ key: 'lots', label: 'Lots & expiry', children: <Lots /> }, { key: 'serials', label: 'Serial numbers', children: <Serials /> }]} />
  </>
);

export default LotSerialPage;
