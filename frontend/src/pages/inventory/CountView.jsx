// src/pages/inventory/CountView.jsx — /inventory/counts/:id: the count sheet. While counting: type what's on
// the shelf (scan a barcode in the find box to jump to its line), Save as you go, then Post: each counted
// line is adjusted to the count against on-hand at that moment (one ADJ document, reason "count").
// Blank lines are left alone. After posting, the variance per line is shown.

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { App, Button, Card, Input, InputNumber, Popconfirm, Space, Spin, Switch, Table, Tag } from 'antd';
import { CheckOutlined, SaveOutlined, StopOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import RecordNotFound from '../../components/RecordNotFound';
import useAuth from '../../hooks/useAuth';
import inventoryApi, { COUNT_STATUS } from '../../services/inventory/inventoryApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatQty } from '../../utils/quantity';
import { COLORS } from '../../utils/theme';

const CountView = () => {
  const { id } = useParams();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [count, setCount] = useState(null);
  const [state, setState] = useState('loading');
  const [edits, setEdits] = useState({});   // line id → counted (null = blank)
  const [filter, setFilter] = useState('');
  const [onlyOpen, setOnlyOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const inputs = useRef(new Map());

  const load = useCallback(async () => {
    try {
      const { data } = await inventoryApi.count(id);
      setCount(data.data);
      setEdits({});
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

  const valueOf = (l) => (l.id in edits ? edits[l.id] : l.counted_quantity);
  const lines = useMemo(() => {
    if (!count) return [];
    const words = filter.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return count.lines.filter((l) => words.every((w) => `${l.product.name} ${l.product.sku} ${l.product.barcode ?? ''}`.toLowerCase().includes(w))
      && (!onlyOpen || (l.id in edits ? edits[l.id] : l.counted_quantity) === null));
  }, [count, filter, onlyOpen, edits]);

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Count not found" backTo="/inventory/counts" />;

  const draft = count.status === 'draft' && can('inventory-count');
  const dirty = Object.keys(edits).length > 0;

  const save = async (quiet = false) => {
    setBusy(true);
    try {
      const { data } = await inventoryApi.saveCount(count.id, { lines: Object.entries(edits).map(([lineId, q]) => ({ line_id: Number(lineId), counted_quantity: q })) });
      if (!quiet) message.success(data.message);
      setCount(data.data);
      setEdits({});
      return true;
    } catch (error) {
      handleApiError(error, message);
      return false;
    } finally {
      setBusy(false);
    }
  };

  const act = async (call) => {
    if (dirty && !(await save(true))) return;
    setBusy(true);
    try {
      const { data } = await call(count.id);
      message.success(data.message);
      setCount(data.data);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setBusy(false);
    }
  };

  // a scanned barcode / exact SKU jumps to its line
  const onFind = () => {
    const code = filter.trim().toLowerCase();
    const hit = count.lines.find((l) => l.product.barcode?.toLowerCase() === code || l.product.sku.toLowerCase() === code);
    if (hit) { setFilter(''); setTimeout(() => inputs.current.get(hit.id)?.focus(), 0); }
  };

  const counted = count.lines.filter((l) => valueOf(l) !== null).length;
  const columns = [
    { title: 'Product', key: 'p', render: (_, l) => <><Link to={`/products/${l.product.id}`}>{l.product.name}</Link><div className="muted-sm">{l.product.sku}{l.product.barcode ? ` · ${l.product.barcode}` : ''}</div></> },
    { title: 'On hand at start', key: 'e', width: 150, align: 'right', render: (_, l) => formatQty(l.expected_quantity, l.product.unit) },
    {
      title: 'Counted', key: 'c', width: 160,
      render: (_, l) => (draft ? (
        <InputNumber ref={(el) => inputs.current.set(l.id, el)} min={0} precision={3} style={{ width: '100%' }} className="money"
          value={valueOf(l)} placeholder="—" onChange={(v) => setEdits((e) => ({ ...e, [l.id]: v ?? null }))} />
      ) : (l.counted_quantity === null ? '—' : formatQty(l.counted_quantity, l.product.unit))),
    },
    ...(count.status === 'posted' ? [{
      title: 'Variance', dataIndex: 'variance', key: 'v', width: 120, align: 'right',
      render: (v, l) => (v === null ? '—' : <strong className="money" style={{ color: v === 0 ? COLORS.success : COLORS.error }}>{v > 0 ? '+' : ''}{formatQty(v, l.product.unit)}</strong>),
    }] : []),
  ];

  return (
    <>
      <ViewHeader backTo="/inventory/counts" title={count.number} tags={<Tag color={COUNT_STATUS[count.status]?.color}>{COUNT_STATUS[count.status]?.label}</Tag>}
        subtitle={`${count.location.code} · ${count.location.name} · started ${formatDateTime(count.created_at)} by ${count.user?.name}${count.posted_at ? ` · posted ${formatDateTime(count.posted_at)} by ${count.poster?.name}` : ''}`}
        extra={draft && <>
          <Button icon={<SaveOutlined />} disabled={!dirty} loading={busy} onClick={() => save()}>Save</Button>
          <Popconfirm title="Post this count?" description={`${counted} counted line(s) are adjusted to the count. Blank lines are left alone.`} okText="Post"
            onConfirm={() => act(inventoryApi.postCount)} disabled={!counted}>
            <Button type="primary" icon={<CheckOutlined />} disabled={!counted} loading={busy}>Post count</Button>
          </Popconfirm>
          <Popconfirm title="Cancel this count?" okText="Cancel count" okButtonProps={{ danger: true }} onConfirm={() => act(inventoryApi.cancelCount)}>
            <Button danger icon={<StopOutlined />}>Cancel</Button>
          </Popconfirm>
        </>} />
      <Card size="small" title={`Lines · ${counted} of ${count.lines.length} counted`}
        extra={count.stock_document_id && <Link to={`/inventory/documents/${count.stock_document_id}`}>Adjustment posted</Link>}>
        <Space wrap style={{ marginBottom: 12 }}>
          <Input.Search allowClear placeholder="Find or scan a product" style={{ width: 280 }} value={filter}
            onChange={(e) => setFilter(e.target.value)} onSearch={onFind} />
          {draft && <span><Switch size="small" checked={onlyOpen} onChange={setOnlyOpen} /> Not counted yet</span>}
        </Space>
        <Table rowKey="id" size="middle" columns={columns} dataSource={lines} pagination={{ pageSize: 50, hideOnSinglePage: true }} scroll={{ x: 640 }} />
      </Card>
    </>
  );
};

export default CountView;
