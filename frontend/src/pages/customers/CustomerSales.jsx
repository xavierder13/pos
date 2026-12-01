// src/pages/customers/CustomerSales.jsx — a customer's sales and returns (newest first), on their view page.
// Needs sale-list (or sale-return); without it the card says so instead of failing.

import { Link } from 'react-router-dom';
import { Card, Empty, Table, Tag } from 'antd';
import usePagedList from '../../hooks/usePagedList';
import useAuth from '../../hooks/useAuth';
import saleApi from '../../services/sales/saleApi';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';

const Sales = ({ customerId }) => {
  const list = usePagedList(saleApi.list, { customer_id: customerId, per_page: 10 });
  const columns = [
    { title: 'Number', dataIndex: 'number', key: 'number', render: (n, s) => <Link to={`/sales/${s.id}`}>{n}</Link> },
    { title: 'Type', key: 'type', width: 140, render: (_, s) => <>{s.type === 'return' ? <Tag color="cyan">Return</Tag> : <Tag color="volcano">Sale</Tag>}{s.status === 'voided' && <Tag color="red">Voided</Tag>}</> },
    { title: 'Date', dataIndex: 'completed_at', key: 'date', width: 190, render: formatDateTime },
    { title: 'Points', key: 'points', width: 110, align: 'right', render: (_, s) => (s.points_earned ? `+${s.points_earned}` : '') + (s.points_redeemed ? ` −${s.points_redeemed}` : '') },
    { title: 'Total', dataIndex: 'total', key: 'total', width: 140, align: 'right', render: (t, s) => <span className="money">{s.type === 'return' ? '−' : ''}{formatMoney(t)}</span> },
  ];
  return (
    <Table rowKey="id" size="middle" columns={columns} dataSource={list.items} loading={list.loading}
      onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
      pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, hideOnSinglePage: true }} />
  );
};

const CustomerSales = ({ customerId }) => {
  const { can } = useAuth();
  return (
    <Card title="Purchases" size="small">
      {can('sale-list') || can('sale-return')
        ? <Sales customerId={customerId} />
        : <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="You can't see sales" />}
    </Card>
  );
};

export default CustomerSales;
