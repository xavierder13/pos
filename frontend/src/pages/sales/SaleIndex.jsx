// src/pages/sales/SaleIndex.jsx — /sales: every sales invoice and refund, newest first. Filters: number or
// SC/PWD name, type, terminal, dates, SC/PWD only. A sale never changes; a refund is its own document.

import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Button, Checkbox, DatePicker, Input, Select, Space, Table, Tag, Tooltip } from 'antd';
import { ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import usePagedList from '../../hooks/usePagedList';
import saleApi, { SALE_TYPES } from '../../services/sales/saleApi';
import terminalApi from '../../services/terminals/terminalApi';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';

const SORT_ORDER = { asc: 'ascend', desc: 'descend' };

const SaleIndex = () => {
  const list = usePagedList(saleApi.getAll);
  const [terminals, setTerminals] = useState([]);

  useEffect(() => {
    let alive = true;
    terminalApi.getAll({ per_page: 100 }).then(({ data }) => alive && setTerminals(data.data)).catch(() => {});
    return () => { alive = false; };
  }, []);

  const sortOrder = (key) => (list.params.sort === key ? SORT_ORDER[list.params.order] : null);

  const columns = [
    {
      title: 'Number', dataIndex: 'display_number', key: 'number', width: 150, sorter: true, sortOrder: sortOrder('number'),
      render: (n, s) => <Link to={`/sales/${s.id}`} className="money">{n}</Link>,
    },
    { title: 'Type', dataIndex: 'type', key: 'type', width: 100, render: (t) => <Tag color={SALE_TYPES[t]?.color}>{SALE_TYPES[t]?.label}</Tag> },
    { title: 'Date', dataIndex: 'completed_at', key: 'completed_at', width: 170, sorter: true, sortOrder: sortOrder('completed_at'), render: formatDateTime },
    {
      title: 'Terminal', key: 'terminal', width: 150,
      render: (_, s) => <Tooltip title={s.terminal?.name}><Tag>{s.terminal?.code}</Tag> {s.location?.code}</Tooltip>,
    },
    { title: 'Cashier', key: 'user', ellipsis: true, render: (_, s) => s.user?.name },
    {
      title: 'Discount', key: 'discount', width: 170, ellipsis: true,
      render: (_, s) => (s.statutory
        ? <Tag color="purple">{s.statutory.label}: {s.statutory.name}</Tag>
        : s.discount_amount > 0 ? `${s.discount_pct}% off` : '—'),
    },
    { title: 'Items', dataIndex: 'lines_count', key: 'lines', width: 70, align: 'right' },
    {
      title: 'Total', dataIndex: 'total', key: 'total', width: 130, align: 'right', sorter: true, sortOrder: sortOrder('total'),
      render: (t, s) => <span className="money">{s.type === 'refund' ? '−' : ''}{formatMoney(t)}</span>,
    },
  ];

  const onTableChange = (pagination, _filters, sorter) => {
    const order = sorter?.order ? (sorter.order === 'ascend' ? 'asc' : 'desc') : undefined;
    list.reload({ page: pagination.current, per_page: pagination.pageSize, sort: order ? sorter.columnKey : undefined, order });
  };

  return (
    <>
      <PageHeader title="Sales" subtitle="Sales invoices and refunds from every till" />

      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="Invoice no. or SC/PWD name" allowClear style={{ width: 240 }}
          onSearch={(search) => list.reload({ search: search || undefined })} />
        <Select placeholder="Type" allowClear style={{ width: 120 }} value={list.params.type}
          options={Object.entries(SALE_TYPES).map(([value, t]) => ({ value, label: t.label }))}
          onChange={(type) => list.reload({ type })} />
        <Select placeholder="Terminal" allowClear style={{ width: 180 }} value={list.params.terminal_id}
          options={terminals.map((t) => ({ value: t.id, label: `${t.code} · ${t.name}` }))}
          onChange={(terminal_id) => list.reload({ terminal_id })} />
        <DatePicker.RangePicker allowEmpty={[true, true]}
          onChange={(range) => list.reload({ date_from: range?.[0]?.format('YYYY-MM-DD'), date_to: range?.[1]?.format('YYYY-MM-DD') })} />
        <Checkbox checked={!!list.params.statutory} onChange={(e) => list.reload({ statutory: e.target.checked ? 1 : undefined })}>
          SC / PWD only
        </Checkbox>
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>

      <Table rowKey="id" columns={columns} dataSource={list.items} loading={list.loading} scroll={{ x: 1000 }} onChange={onTableChange}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} document${n === 1 ? '' : 's'}` }} />
    </>
  );
};

export default SaleIndex;
