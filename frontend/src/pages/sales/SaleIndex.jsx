// src/pages/sales/SaleIndex.jsx — /sales: every sale and return, newest first, with filters (date range in
// the store's days, terminal, type, status, senior / PWD only). The number opens the receipt.

import { Link } from 'react-router-dom';
import { Button, DatePicker, Input, Select, Space, Table, Tag, Tooltip } from 'antd';
import { ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import TerminalSelect from '../../components/inputs/TerminalSelect';
import usePagedList from '../../hooks/usePagedList';
import saleApi from '../../services/sales/saleApi';
import SaleTags from './SaleTags';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';

const SaleIndex = () => {
  const list = usePagedList(saleApi.list);

  const columns = [
    { title: 'Number', dataIndex: 'number', key: 'number', width: 190, render: (n, s) => <Link to={`/sales/${s.id}`}>{n}</Link> },
    { title: 'Type', key: 'type', width: 200, render: (_, s) => <SaleTags sale={s} /> },
    { title: 'Date', dataIndex: 'completed_at', key: 'date', width: 180, render: formatDateTime },
    { title: 'Terminal', key: 'terminal', width: 110, render: (_, s) => <Tag>{s.terminal?.code}</Tag> },
    { title: 'Cashier', key: 'user', width: 150, ellipsis: true, render: (_, s) => s.user?.name },
    { title: 'Customer', key: 'customer', ellipsis: true, render: (_, s) => s.customer?.name ?? s.statutory_name ?? '—' },
    { title: 'Items', dataIndex: 'lines_count', key: 'lines', width: 70, align: 'right' },
    {
      title: 'Total', dataIndex: 'total', key: 'total', width: 140, align: 'right',
      render: (t, s) => <span className="money" style={{ textDecoration: s.status === 'voided' ? 'line-through' : undefined }}>{s.type === 'return' ? '−' : ''}{formatMoney(t)}</span>,
    },
  ];

  return (
    <>
      <PageHeader title="Sales" subtitle="Invoices and returns (a completed sale never changes)" />
      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="Number or senior / PWD name" allowClear style={{ width: 250 }} onSearch={(search) => list.reload({ search: search || undefined })} />
        <DatePicker.RangePicker allowEmpty={[true, true]}
          onChange={(r) => list.reload({ date_from: r?.[0]?.format('YYYY-MM-DD'), date_to: r?.[1]?.format('YYYY-MM-DD') })} />
        <TerminalSelect allowAll value={list.params.terminal_id ?? null} onChange={(id) => list.reload({ terminal_id: id ?? undefined })} style={{ width: 200 }} />
        <Select placeholder="Type" allowClear style={{ width: 120 }} value={list.params.type} onChange={(type) => list.reload({ type })}
          options={[{ value: 'sale', label: 'Sales' }, { value: 'return', label: 'Returns' }]} />
        <Select placeholder="Status" allowClear style={{ width: 130 }} value={list.params.status} onChange={(status) => list.reload({ status })}
          options={[{ value: 'completed', label: 'Completed' }, { value: 'voided', label: 'Voided' }]} />
        <Select placeholder="Discount" allowClear style={{ width: 150 }} value={list.params.statutory} onChange={(statutory) => list.reload({ statutory })}
          options={[{ value: 1, label: 'Senior / PWD only' }]} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>
      <Table rowKey="id" columns={columns} dataSource={list.items} loading={list.loading} scroll={{ x: 1100 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} document${n === 1 ? '' : 's'}` }} />
    </>
  );
};

export default SaleIndex;
