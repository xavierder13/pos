// src/pages/dashboard/DashboardPage.jsx
//
// The store's day at a glance: today's sales KPIs (GET /reports/today), quick actions (the
// register first), payments and top products today, recent sales, and low stock (all locations).
// Each card shows only what the user may see.

import { useEffect, useState } from 'react';
import { Card, Col, Empty, Row, Spin, Tag } from 'antd';
import {
  CheckSquareOutlined, DollarOutlined, FileTextOutlined, InboxOutlined, SafetyOutlined, ShopOutlined,
  ImportOutlined, ShoppingOutlined, TagsOutlined, TeamOutlined, TransactionOutlined,
} from '@ant-design/icons';
import { Link, useNavigate } from 'react-router-dom';
import inventoryApi from '../../services/inventory/inventoryApi';
import reportApi from '../../services/reports/reportApi';
import saleApi, { METHOD_LABELS } from '../../services/sales/saleApi';
import { formatDateTime } from '../../utils/formatDate';
import { formatQty } from '../../utils/quantity';
import dayjs from 'dayjs';
import PageHeader from '../../components/PageHeader';
import useAuth from '../../hooks/useAuth';
import { REGISTER_PATH, REGISTER_PERMISSION } from '../../config/menu';
import { COLORS } from '../../utils/theme';
import { formatMoney } from '../../utils/money';

const greeting = () => {
  const h = dayjs().hour();
  if (h < 12) return 'Good morning';
  if (h < 18) return 'Good afternoon';
  return 'Good evening';
};

const kpisOf = (t) => [
  { key: 'sales', label: "Today's net sales", value: t ? formatMoney(t.summary.net_sales) : '—', hint: t ? `VAT ${formatMoney(t.summary.vat_amount)}` : '', icon: <DollarOutlined />, tone: COLORS.accent },
  { key: 'tx', label: 'Transactions', value: t ? t.summary.sales_count : '—', hint: t ? `${t.summary.returns_count} returns · ${t.summary.voids_count} voids` : '', icon: <TransactionOutlined />, tone: COLORS.info },
  { key: 'avg', label: 'Average sale', value: t?.summary.sales_count ? formatMoney(t.summary.average_sale) : '—', hint: 'Before returns', icon: <FileTextOutlined />, tone: COLORS.success },
  { key: 'items', label: 'Senior / PWD discounts', value: t ? formatMoney(t.summary.statutory_discounts + t.summary.vat_exemptions) : '—', hint: 'Discount + VAT exemption', icon: <ShoppingOutlined />, tone: COLORS.actionDownload },
];

const Kpi = ({ label, value, hint, icon, tone }) => (
  <Card className="kpi-card">
    <div className="kpi" style={{ '--kpi': tone }}>
      <span className="kpi__icon">{icon}</span>
      <div>
        <div className="kpi__label">{label}</div>
        <div className="kpi__value">{value}</div>
        <div className="kpi__hint">{hint}</div>
      </div>
    </div>
  </Card>
);

const DashboardPage = () => {
  const navigate = useNavigate();
  const { user, can } = useAuth();
  const firstName = user?.name?.split(/\s+/)[0] ?? '';
  const canSeeStock = can('inventory-list');
  const [low, setLow] = useState({ items: [], loading: canSeeStock });
  const canSeeToday = can('report-view') || can(REGISTER_PERMISSION);
  const canSeeSales = can('sale-list');
  const [today, setToday] = useState(null);
  const [recent, setRecent] = useState({ items: [], loading: canSeeSales });

  useEffect(() => {
    let alive = true;
    if (canSeeToday) reportApi.today().then(({ data }) => alive && setToday(data.data)).catch(() => {});
    if (canSeeSales) {
      saleApi.list({ per_page: 6 }).then(({ data }) => alive && setRecent({ items: data.data, loading: false }))
        .catch(() => alive && setRecent({ items: [], loading: false }));
    }
    return () => { alive = false; };
  }, [canSeeToday, canSeeSales]);

  useEffect(() => {
    if (!canSeeStock) return undefined;
    let alive = true;
    inventoryApi.lowStock()
      .then(({ data }) => alive && setLow({ items: data.data, loading: false }))
      .catch(() => alive && setLow({ items: [], loading: false }));
    return () => { alive = false; };
  }, [canSeeStock]);

  const actions = [
    can(REGISTER_PERMISSION) && { key: 'register', primary: true, icon: <ShopOutlined />, label: 'Open Register', hint: 'Start selling', path: REGISTER_PATH },
    can('sale-list') && { key: 'sales', icon: <FileTextOutlined />, label: 'Sales', hint: 'Invoices, returns, voids', path: '/sales' },
    can('report-view') && { key: 'reports', icon: <DollarOutlined />, label: 'Sales report', hint: 'Day, cashier, product', path: '/reports/sales' },
    can('inventory-receive') && { key: 'receive', icon: <ImportOutlined />, label: 'Stock', hint: 'Receive, adjust, transfer', path: '/inventory/stock' },
    can('product-list') && { key: 'products', icon: <TagsOutlined />, label: 'Products', hint: 'Prices, barcodes, VAT', path: '/products' },
    { key: 'approvals', icon: <CheckSquareOutlined />, label: 'Approvals', hint: 'Requests waiting on you', path: '/approvals' },
    can('user-list') && { key: 'users', icon: <TeamOutlined />, label: 'Staff accounts', hint: 'Cashiers, managers', path: '/administration/users' },
    can('role-list') && { key: 'roles', icon: <SafetyOutlined />, label: 'Roles', hint: 'Who can do what', path: '/administration/roles' },
  ].filter(Boolean);

  return (
    <>
      <PageHeader title={`${greeting()}, ${firstName}`} subtitle={dayjs().format('dddd, MMMM D, YYYY')} />

      <Row gutter={[16, 16]}>
        {kpisOf(today).map(({ key, ...k }) => (
          <Col key={key} xs={24} sm={12} xl={6}><Kpi {...k} /></Col>
        ))}

        <Col xs={24} xl={10}>
          <Card title="Quick actions" style={{ height: '100%' }}>
            <div className="quick-actions">
              {actions.map((a) => (
                <button key={a.key} type="button" className={`quick-action${a.primary ? ' quick-action--primary' : ''}`} onClick={() => navigate(a.path)}>
                  {a.icon}
                  <span>{a.label}<br /><small>{a.hint}</small></span>
                </button>
              ))}
            </div>
          </Card>
        </Col>

        <Col xs={24} xl={14}>
          <Card title="Today" extra={can('report-view') && <Link to="/reports/sales">Full report</Link>} style={{ height: '100%' }}>
            {!today || today.summary.sales_count === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={canSeeToday ? 'No sales recorded today' : "You don't have access to sales figures"} /> : (
              <div className="today-grid">
                <div>
                  <div className="today-grid__title">Payments</div>
                  <ul className="low-list">
                    {today.by_payment.map((p) => (
                      <li key={p.method}><div>{METHOD_LABELS[p.method] ?? p.method}<small>{p.count} payment{p.count === 1 ? '' : 's'}</small></div><span className="money">{formatMoney(p.net)}</span></li>
                    ))}
                  </ul>
                </div>
                <div>
                  <div className="today-grid__title">Top products</div>
                  <ul className="low-list">
                    {today.top_products.map((p) => (
                      <li key={p.product_id}><div>{p.name}<small>{formatQty(p.quantity, p.unit)} sold</small></div><span className="money">{formatMoney(p.net_sales)}</span></li>
                    ))}
                  </ul>
                </div>
              </div>
            )}
          </Card>
        </Col>

        <Col xs={24} lg={14}>
          <Card title="Recent sales" extra={canSeeSales && <Link to="/sales">All sales</Link>}>
            {!canSeeSales ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="You don't have access to sales" />
              : recent.loading ? <Spin style={{ display: 'block', margin: '24px auto' }} />
                : recent.items.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="No sales yet" /> : (
                  <ul className="low-list">
                    {recent.items.map((s) => (
                      <li key={s.id}>
                        <div>
                          <Link to={`/sales/${s.id}`}>{s.number}</Link>
                          <small>{formatDateTime(s.completed_at)} · {s.user?.name}{s.customer ? ` · ${s.customer.name}` : ''}</small>
                        </div>
                        {s.type === 'return' && <Tag color="cyan">Return</Tag>}
                        {s.status === 'voided' && <Tag color="red">Voided</Tag>}
                        <span className="money">{s.type === 'return' ? '−' : ''}{formatMoney(s.total)}</span>
                      </li>
                    ))}
                  </ul>
                )}
          </Card>
        </Col>

        <Col xs={24} lg={10}>
          <Card title={<span><InboxOutlined /> Low stock</span>}
            extra={canSeeStock && <Link to="/inventory/stock">View stock</Link>}>
            {canSeeStock ? (
              low.loading ? <Spin style={{ display: 'block', margin: '24px auto' }} />
                : low.items.length === 0 ? <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Nothing at or below its reorder level" />
                  : (
                    <ul className="low-list">
                      {low.items.map((p) => (
                        <li key={`${p.id}-${p.location.id}`}>
                          <div>
                            <Link to={`/products/${p.id}`}>{p.name}</Link>
                            <small><Tag>{p.location.code}</Tag>{p.sku} · reorder at {formatQty(p.reorder_level)}</small>
                          </div>
                          {p.quantity <= 0 && <Tag color="error">Out</Tag>}
                          <span className="money" style={{ color: p.quantity <= 0 ? COLORS.error : COLORS.warning }}>{formatQty(p.quantity, p.unit)}</span>
                        </li>
                      ))}
                    </ul>
                  )
            ) : (
              <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="You don't have access to stock" />
            )}
          </Card>
        </Col>
      </Row>
    </>
  );
};

export default DashboardPage;
