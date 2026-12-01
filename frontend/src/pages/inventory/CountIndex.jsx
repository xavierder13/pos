// src/pages/inventory/CountIndex.jsx — /inventory/counts: stock counts (count sheets) per location.
// "New count" makes a sheet of every stock-tracked product (optionally one category) with on-hand now.

import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { App, Button, Form, Input, Modal, Select, Space, Table, Tag, Tooltip } from 'antd';
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import LocationSelect from '../../components/inputs/LocationSelect';
import usePagedList from '../../hooks/usePagedList';
import useAuth from '../../hooks/useAuth';
import useCategoryOptions from '../../hooks/useCategoryOptions';
import inventoryApi, { COUNT_STATUS } from '../../services/inventory/inventoryApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';

const NewCountModal = ({ onClose, onCreated }) => {
  const { message } = App.useApp();
  const [form] = Form.useForm();
  const [saving, setSaving] = useState(false);
  const categories = useCategoryOptions();

  const create = async () => {
    try {
      const v = await form.validateFields();
      setSaving(true);
      const { data } = await inventoryApi.createCount(v);
      message.success(data.message);
      onCreated(data.data);
    } catch (error) {
      if (!error?.errorFields) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open keyboard={false} title="New stock count" onCancel={onClose} onOk={create} okText="Make count sheet" confirmLoading={saving}>
      <Form form={form} layout="vertical">
        <Form.Item name="location_id" label="Location" rules={[{ required: true, message: 'Choose a location.' }]}><LocationSelect /></Form.Item>
        <Form.Item name="category_id" label="Category" tooltip="Leave empty to count every stock-tracked product"><Select allowClear options={categories} placeholder="All categories" /></Form.Item>
        <Form.Item name="note" label="Note"><Input.TextArea rows={2} maxLength={1000} /></Form.Item>
      </Form>
    </Modal>
  );
};

const CountIndex = () => {
  const navigate = useNavigate();
  const { can } = useAuth();
  const list = usePagedList(inventoryApi.counts);
  const [creating, setCreating] = useState(false);

  const columns = [
    { title: 'Number', dataIndex: 'number', key: 'n', width: 140, render: (n, c) => <Link to={`/inventory/counts/${c.id}`}>{n}</Link> },
    { title: 'Status', dataIndex: 'status', key: 's', width: 130, render: (s) => <Tag color={COUNT_STATUS[s]?.color}>{COUNT_STATUS[s]?.label}</Tag> },
    { title: 'Location', key: 'l', width: 200, render: (_, c) => `${c.location?.code} · ${c.location?.name}` },
    { title: 'Counted', key: 'c', width: 130, align: 'right', render: (_, c) => `${c.counted_count} / ${c.lines_count}` },
    { title: 'Note', dataIndex: 'note', key: 'note', ellipsis: true, render: (v) => v || '—' },
    { title: 'By', key: 'u', width: 150, render: (_, c) => c.user?.name },
    { title: 'Started', dataIndex: 'created_at', key: 'd', width: 180, render: formatDateTime },
  ];

  return (
    <>
      <PageHeader title="Stock counts" subtitle="Count the shelves; posting adjusts stock to the count"
        extra={can('inventory-count') && <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>New count</Button>} />
      <Space wrap style={{ marginBottom: 16 }}>
        <Select placeholder="Status" allowClear style={{ width: 150 }} value={list.params.status} onChange={(status) => list.reload({ status })}
          options={Object.entries(COUNT_STATUS).map(([value, s]) => ({ value, label: s.label }))} />
        <LocationSelect allowAll value={list.params.location_id ?? null} onChange={(id) => list.reload({ location_id: id ?? undefined })} style={{ width: 220 }} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>
      <Table rowKey="id" columns={columns} dataSource={list.items} loading={list.loading} scroll={{ x: 900 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} count${n === 1 ? '' : 's'}` }} />
      {creating && <NewCountModal onClose={() => setCreating(false)} onCreated={(c) => navigate(`/inventory/counts/${c.id}`)} />}
    </>
  );
};

export default CountIndex;
