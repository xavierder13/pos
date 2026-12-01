// src/pages/reports/SalesReportPage.jsx — /reports/sales: sales over a date range (the store's days):
// net sales after returns, deductions, the VAT breakdown, payments, and breakdowns per day, cashier,
// category and product, plus the senior / PWD sales list BIR asks for. Reads stored documents only.
// Exports (CSV, same filters): the e-journal (every document) and the daily sales summary per terminal.

import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { App, Button, Card, Col, DatePicker, Descriptions, Row, Space, Spin, Table, Tabs, Tag } from 'antd';
import { DollarOutlined, DownloadOutlined, FileTextOutlined, ReloadOutlined, RollbackOutlined, StopOutlined } from '@ant-design/icons';
import downloadFile from '../../utils/downloadFile';
import dayjs from 'dayjs';
import PageHeader from '../../components/PageHeader';
import LocationSelect from '../../components/inputs/LocationSelect';
import TerminalSelect from '../../components/inputs/TerminalSelect';
import reportApi from '../../services/reports/reportApi';
import { METHOD_LABELS, STATUTORY_LABELS } from '../../services/sales/saleApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import { COLORS } from '../../utils/theme';

const money = (v) => <span className="money">{formatMoney(v)}</span>;
const PRESETS = [
  { label: 'Today', value: [dayjs(), dayjs()] },
  { label: 'Yesterday', value: [dayjs().subtract(1, 'day'), dayjs().subtract(1, 'day')] },
  { label: 'Last 7 days', value: [dayjs().subtract(6, 'day'), dayjs()] },
  { label: 'This month', value: [dayjs().startOf('month'), dayjs()] },
  { label: 'Last month', value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')] },
];

const Kpi = ({ label, value, hint, icon, tone }) => (
  <Card className="kpi-card">
    <div className="kpi" style={{ '--kpi': tone }}>
      <span className="kpi__icon">{icon}</span>
      <div><div className="kpi__label">{label}</div><div className="kpi__value">{value}</div>{hint && <div className="kpi__hint">{hint}</div>}</div>
    </div>
  </Card>
);

const SalesReportPage = () => {
  const { message } = App.useApp();
  const [filters, setFilters] = useState({ date_from: dayjs().format('YYYY-MM-DD'), date_to: dayjs().format('YYYY-MM-DD') });
  const [report, setReport] = useState(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await reportApi.sales(filters);
      setReport(data.data);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setLoading(false);
    }
  }, [filters, message]);

  useEffect(() => {
    const run = async () => { await load(); };
    run();
  }, [load]);

  const exportCsv = async (call, fallback) => {
    try {
      await downloadFile(await call(filters), fallback, message);
    } catch (error) {
      handleApiError(error, message);
    }
  };

  const s = report?.summary;
  const range = [dayjs(filters.date_from), dayjs(filters.date_to)];

  return (
    <>
      <PageHeader title="Sales report" subtitle="Net of returns; voids listed apart" extra={<>
        <Button icon={<DownloadOutlined />} onClick={() => exportCsv(reportApi.journal, 'e-journal.csv')}>E-journal (CSV)</Button>
        <Button icon={<DownloadOutlined />} onClick={() => exportCsv(reportApi.dailySales, 'daily-sales.csv')}>Daily sales (CSV)</Button>
      </>} />
      <Space wrap style={{ marginBottom: 16 }}>
        <DatePicker.RangePicker value={range} presets={PRESETS} allowClear={false}
          onChange={(r) => r && setFilters((f) => ({ ...f, date_from: r[0].format('YYYY-MM-DD'), date_to: r[1].format('YYYY-MM-DD') }))} />
        <LocationSelect allowAll type="store" value={filters.location_id ?? null} style={{ width: 200 }}
          onChange={(id) => setFilters((f) => ({ ...f, location_id: id ?? undefined }))} />
        <TerminalSelect allowAll value={filters.terminal_id ?? null} style={{ width: 200 }}
          onChange={(id) => setFilters((f) => ({ ...f, terminal_id: id ?? undefined }))} />
        <Button icon={<ReloadOutlined />} onClick={load}>Refresh</Button>
      </Space>

      {!report ? <Spin size="large" style={{ display: 'block', margin: '80px auto' }} /> : (
        <Spin spinning={loading}>
          <Row gutter={[16, 16]}>
            <Col xs={24} sm={12} xl={6}><Kpi label="Net sales" value={formatMoney(s.net_sales)} hint={`VAT ${formatMoney(s.vat_amount)}`} icon={<DollarOutlined />} tone={COLORS.accent} /></Col>
            <Col xs={24} sm={12} xl={6}><Kpi label="Sales" value={s.sales_count} hint={`Average ${formatMoney(s.average_sale)}`} icon={<FileTextOutlined />} tone={COLORS.info} /></Col>
            <Col xs={24} sm={12} xl={6}><Kpi label="Returns" value={formatMoney(s.returns_total)} hint={`${s.returns_count} return${s.returns_count === 1 ? '' : 's'}`} icon={<RollbackOutlined />} tone={COLORS.warning} /></Col>
            <Col xs={24} sm={12} xl={6}><Kpi label="Voids" value={formatMoney(s.voids_total)} hint={`${s.voids_count} voided`} icon={<StopOutlined />} tone={COLORS.error} /></Col>

            <Col xs={24} lg={12}>
              <Card title="Summary" size="small">
                <Descriptions size="small" bordered column={1} styles={{ label: { width: 220 } }} items={[
                  ['Gross sales', money(s.gross_sales)],
                  ['Discounts', <span key="d" className="money">−{formatMoney(s.discounts)}</span>],
                  ['SC/PWD discounts', <span key="s" className="money">−{formatMoney(s.statutory_discounts)}</span>],
                  ['SC/PWD VAT exemption', <span key="v" className="money">−{formatMoney(s.vat_exemptions)}</span>],
                  ['Returns', <span key="r" className="money">−{formatMoney(s.returns_total)}</span>],
                  ['Net sales', <strong key="n" className="money">{formatMoney(s.net_sales)}</strong>],
                  ['VATable sales', money(s.vatable_sales)],
                  ['VAT', money(s.vat_amount)],
                  ['VAT-exempt sales', money(s.exempt_sales)],
                  ['Zero-rated sales', money(s.zero_rated_sales)],
                ].map(([label, children]) => ({ key: label, label, children }))} />
              </Card>
            </Col>
            <Col xs={24} lg={12}>
              <Card title="Payments" size="small">
                <Table rowKey="method" size="small" pagination={false} dataSource={report.by_payment} columns={[
                  { title: 'Method', dataIndex: 'method', key: 'm', render: (m) => METHOD_LABELS[m] ?? m },
                  { title: 'Count', dataIndex: 'count', key: 'c', align: 'right' },
                  { title: 'Taken', dataIndex: 'taken', key: 't', align: 'right', render: money },
                  { title: 'Refunded', dataIndex: 'refunded', key: 'r', align: 'right', render: (v) => (v ? <span className="money">−{formatMoney(v)}</span> : '—') },
                  { title: 'Net', dataIndex: 'net', key: 'n', align: 'right', render: (v) => <strong className="money">{formatMoney(v)}</strong> },
                ]} />
              </Card>
              <Card title="Cashiers" size="small" style={{ marginTop: 16 }}>
                <Table rowKey="id" size="small" pagination={false} dataSource={report.by_cashier} columns={[
                  { title: 'Cashier', dataIndex: 'name', key: 'n' },
                  { title: 'Sales', dataIndex: 'sales_count', key: 'c', align: 'right' },
                  { title: 'Net sales', dataIndex: 'net_sales', key: 's', align: 'right', render: money },
                ]} />
              </Card>
            </Col>

            <Col xs={24}>
              <Card size="small">
                <Tabs items={[
                  {
                    key: 'products', label: 'Products',
                    children: <Table rowKey="product_id" size="small" pagination={{ pageSize: 15, hideOnSinglePage: true }} dataSource={report.by_product} columns={[
                      { title: 'Product', key: 'p', render: (_, r) => <Link to={`/products/${r.product_id}`}>{r.sku} · {r.name}</Link> },
                      { title: 'Quantity', key: 'q', align: 'right', render: (_, r) => formatQty(r.quantity, r.unit) },
                      { title: 'Net sales', dataIndex: 'net_sales', key: 's', align: 'right', render: money },
                    ]} />,
                  },
                  {
                    key: 'categories', label: 'Categories',
                    children: <Table rowKey={(r) => r.id ?? 'none'} size="small" pagination={false} dataSource={report.by_category} columns={[
                      { title: 'Category', dataIndex: 'name', key: 'n' },
                      { title: 'Net sales', dataIndex: 'net_sales', key: 's', align: 'right', render: money },
                    ]} />,
                  },
                  {
                    key: 'days', label: 'Days',
                    children: <Table rowKey="day" size="small" pagination={{ pageSize: 31, hideOnSinglePage: true }} dataSource={report.by_day} columns={[
                      { title: 'Day', dataIndex: 'day', key: 'd', render: (d) => dayjs(d).format('ddd, MMM D, YYYY') },
                      { title: 'Sales', dataIndex: 'sales_count', key: 'c', align: 'right' },
                      { title: 'VAT', dataIndex: 'vat_amount', key: 'v', align: 'right', render: money },
                      { title: 'Net sales', dataIndex: 'net_sales', key: 's', align: 'right', render: money },
                    ]} />,
                  },
                  {
                    key: 'statutory', label: `Senior / PWD (${report.statutory.length})`,
                    children: <Table rowKey="id" size="small" pagination={{ pageSize: 20, hideOnSinglePage: true }} dataSource={report.statutory} scroll={{ x: 900 }} columns={[
                      { title: 'Date', dataIndex: 'completed_at', key: 'd', render: formatDateTime },
                      { title: 'Number', dataIndex: 'number', key: 'n', render: (n, r) => <><Link to={`/sales/${r.id}`}>{n}</Link>{r.type === 'return' && <Tag color="cyan" style={{ marginLeft: 6 }}>Return</Tag>}</> },
                      { title: 'Type', dataIndex: 'statutory_type', key: 't', render: (t) => STATUTORY_LABELS[t] },
                      { title: 'Name', dataIndex: 'name', key: 'nm' },
                      { title: 'ID no.', dataIndex: 'id_no', key: 'id' },
                      { title: 'Gross', dataIndex: 'gross', key: 'g', align: 'right', render: money },
                      { title: 'VAT exempt', dataIndex: 'vat_exemption', key: 'v', align: 'right', render: money },
                      { title: 'Discount', dataIndex: 'discount', key: 'ds', align: 'right', render: money },
                      { title: 'Net', dataIndex: 'total', key: 'tt', align: 'right', render: (v, r) => <span className="money">{r.type === 'return' ? '−' : ''}{formatMoney(v)}</span> },
                    ]} />,
                  },
                ]} />
              </Card>
            </Col>
          </Row>
        </Spin>
      )}
    </>
  );
};

export default SalesReportPage;
