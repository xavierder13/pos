// src/pages/erp/ErpSyncPage.jsx — Administration → ERP Sync: each closed shift's trip to the ERP (posted, waiting, or not
// posted with the reason; Retry), and each pull of items, prices, customers and stock (Pull now).

import { useCallback, useEffect, useState } from 'react';
import { App, Button, Select, Space, Table, Tabs, Tag, Tooltip, Typography } from 'antd';
import { CloudDownloadOutlined, CloudUploadOutlined, ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import useAuth from '../../hooks/useAuth';
import erpApi from '../../services/erp/erpApi';
import { formatDateTime } from '../../utils/formatDate';
import handleApiError from '../../utils/handleApiError';

const STATUS = { pending: 'blue', sending: 'processing', running: 'processing', posted: 'green', failed: 'red', ok: 'green' };
const tag = (s) => <Tag color={STATUS[s] ?? 'default'}>{s}</Tag>;

const usePaged = (fetcher, initial) => {
  const { message } = App.useApp();
  const [params, setParams] = useState({ page: 1, per_page: 20, ...initial });
  const [rows, setRows] = useState([]);
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(false);
  const load = useCallback(async () => {
    setLoading(true);
    try {
      const { data } = await fetcher(params);
      setRows(data.data);
      setTotal(data.meta.total);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setLoading(false);
    }
  }, [fetcher, params, message]);
  useEffect(() => {
    const run = async () => { await load(); };
    run();
  }, [load]);
  return { params, setParams, rows, total, loading, load };
};

const ErpSyncPage = () => {
  const { message } = App.useApp();
  const { can } = useAuth();
  const canRun = can('erp-sync-run');
  const uploads = usePaged(erpApi.uploads, {});
  const pulls = usePaged(erpApi.pulls, {});
  const [busy, setBusy] = useState(null);

  const act = async (key, call, reload) => {
    setBusy(key);
    try {
      const { data } = await call();
      message.success(data.message);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setBusy(null);
      reload();
    }
  };

  const uploadColumns = [
    { title: 'Shift', key: 's', render: (_, u) => (u.shift ? `${u.shift.location?.code ?? ''} ${u.shift.terminal} Z${u.shift.z_number}` : '—') },
    { title: 'Closed', key: 'c', width: 170, render: (_, u) => formatDateTime(u.shift?.closed_at) },
    { title: 'Status', dataIndex: 'status', width: 100, render: tag },
    { title: 'Tries', dataIndex: 'attempts', width: 70, align: 'right' },
    { title: 'Why not posted', dataIndex: 'message', ellipsis: { showTitle: false },
      render: (v) => (v ? <Tooltip title={v}><Typography.Text type="danger">{v}</Typography.Text></Tooltip> : '—') },
    { title: 'Next try', dataIndex: 'next_attempt_at', width: 170, render: (v, u) => (u.status === 'failed' ? formatDateTime(v) : '—') },
    { title: 'Posted', dataIndex: 'posted_at', width: 170, render: formatDateTime },
    ...(canRun ? [{ title: '', key: 'actions', width: 90, render: (_, u) => u.status !== 'posted' && (
      <Button size="small" icon={<ReloadOutlined />} loading={busy === `u${u.id}`} onClick={() => act(`u${u.id}`, () => erpApi.retry(u.id), uploads.load)}>Retry</Button>
    ) }] : []),
  ];

  const pullColumns = [
    { title: 'Started', dataIndex: 'started_at', width: 170, render: formatDateTime },
    { title: 'Status', dataIndex: 'status', width: 90, render: tag },
    { title: 'Products', key: 'p', width: 90, align: 'right', render: (_, r) => r.counts?.products ?? '—' },
    { title: 'Prices', key: 'pr', width: 80, align: 'right', render: (_, r) => r.counts?.prices ?? '—' },
    { title: 'Customers', key: 'c', width: 100, align: 'right', render: (_, r) => r.counts?.customers ?? '—' },
    { title: 'Stock adjusted', key: 's', width: 120, align: 'right', render: (_, r) => r.counts?.stock_adjusted ?? '—' },
    { title: 'Message', dataIndex: 'message', ellipsis: true, render: (v) => v ?? '—' },
    { title: 'By', key: 'u', width: 140, render: (_, r) => r.user?.name ?? 'Schedule' },
  ];

  return (
    <>
      <PageHeader title="ERP Sync" subtitle="Closed shifts on their way to the ERP, and what came down from it. A shift that isn't posted is retried automatically; fix the reason shown, then Retry." />
      <Tabs items={[
        { key: 'uploads', label: 'Shifts to the ERP', children: (
          <>
            <Space wrap style={{ marginBottom: 16 }}>
              <Select placeholder="Status" allowClear style={{ width: 150 }} value={uploads.params.status}
                onChange={(status) => uploads.setParams((p) => ({ ...p, page: 1, status }))}
                options={['pending', 'sending', 'posted', 'failed'].map((v) => ({ value: v, label: v }))} />
              {canRun && <Button icon={<CloudUploadOutlined />} loading={busy === 'send'} onClick={() => act('send', erpApi.sendAll, uploads.load)}>Send now</Button>}
            </Space>
            <Table rowKey="id" loading={uploads.loading} dataSource={uploads.rows} columns={uploadColumns} scroll={{ x: 1000 }}
              onChange={(p) => uploads.setParams((prev) => ({ ...prev, page: p.current, per_page: p.pageSize }))}
              pagination={{ current: uploads.params.page, pageSize: uploads.params.per_page, total: uploads.total }} />
          </>
        ) },
        { key: 'pulls', label: 'From the ERP', children: (
          <>
            {canRun && (
              <Button icon={<CloudDownloadOutlined />} style={{ marginBottom: 16 }} loading={busy === 'pull'} onClick={() => act('pull', erpApi.pull, pulls.load)}>Pull now</Button>
            )}
            <Table rowKey="id" loading={pulls.loading} dataSource={pulls.rows} columns={pullColumns} scroll={{ x: 1000 }}
              onChange={(p) => pulls.setParams((prev) => ({ ...prev, page: p.current, per_page: p.pageSize }))}
              pagination={{ current: pulls.params.page, pageSize: pulls.params.per_page, total: pulls.total }} />
          </>
        ) },
      ]} />
    </>
  );
};

export default ErpSyncPage;
