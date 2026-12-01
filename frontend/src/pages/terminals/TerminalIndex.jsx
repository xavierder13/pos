// src/pages/terminals/TerminalIndex.jsx — the tills: code, store, BIR machine details, last invoice number.

import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { App, Button, Input, Popconfirm, Select, Space, Table, Tag, Tooltip } from 'antd';
import { PlusOutlined, ReloadOutlined } from '@ant-design/icons';
import ActionButton from '../../components/ActionButton';
import PageHeader from '../../components/PageHeader';
import useAuth from '../../hooks/useAuth';
import useTerminals from '../../hooks/useTerminals';
import terminalApi from '../../services/terminals/terminalApi';
import handleApiError from '../../utils/handleApiError';
import TerminalFormModal from './TerminalFormModal';

const SORT_ORDER = { asc: 'ascend', desc: 'descend' };

const TerminalIndex = () => {
  const { message } = App.useApp();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canCreate = can('terminal-create');
  const canEdit = can('terminal-edit');
  const canDelete = can('terminal-delete');
  const { items, total, params, isLoading, fetchItems } = useTerminals();
  const [editing, setEditing] = useState(null);   // null = closed, {} = add, a record = edit

  const remove = async (record) => {
    try {
      const { data } = await terminalApi.remove(record.id);
      message.success(data.message);
      fetchItems(items.length === 1 && params.page > 1 ? { page: params.page - 1 } : {});
    } catch (error) {
      handleApiError(error, message);
    }
  };

  const sortOrder = (key) => (params.sort === key ? SORT_ORDER[params.order] : null);

  const columns = [
    {
      title: 'Code', dataIndex: 'code', key: 'code', width: 110, sorter: true, sortOrder: sortOrder('code'),
      render: (code, record) => <Link to={`/terminals/${record.id}`}>{code}</Link>,
    },
    { title: 'Name', dataIndex: 'name', key: 'name', sorter: true, sortOrder: sortOrder('name') },
    { title: 'Store', key: 'location', render: (_, r) => (r.location ? `${r.location.code} · ${r.location.name}` : '—') },
    { title: 'MIN', dataIndex: 'machine_id', key: 'machine_id', render: (v) => v || '—' },
    { title: 'Last invoice', dataIndex: 'last_invoice_no', key: 'last_invoice_no', width: 130, align: 'right', render: (n) => <span className="money">{n || '—'}</span> },
    {
      title: 'Status', dataIndex: 'active', key: 'active', width: 110, sorter: true, sortOrder: sortOrder('active'),
      render: (active) => <Tag color={active ? 'green' : 'default'}>{active ? 'Active' : 'Inactive'}</Tag>,
    },
    {
      title: 'Actions', key: 'actions', width: 130,
      render: (_, record) => (
        <Space size={6}>
          <ActionButton kind="view" onClick={() => navigate(`/terminals/${record.id}`)} />
          {canEdit && <ActionButton kind="edit" onClick={() => setEditing(record)} />}
          {canDelete && (
            <Popconfirm title="Delete this terminal?" description={`${record.code} · ${record.name}`} okText="Delete" okButtonProps={{ danger: true }} onConfirm={() => remove(record)}>
              <ActionButton kind="delete" />
            </Popconfirm>
          )}
        </Space>
      ),
    },
  ];

  const onTableChange = (pagination, _filters, sorter) => {
    const order = sorter?.order ? (sorter.order === 'ascend' ? 'asc' : 'desc') : undefined;
    fetchItems({ page: pagination.current, per_page: pagination.pageSize, sort: order ? sorter.columnKey : undefined, order });
  };

  return (
    <>
      <PageHeader title="Terminals" extra={canCreate && (
        <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>Add Terminal</Button>
      )} />

      <Space wrap style={{ marginBottom: 16 }}>
        <Input.Search placeholder="Search terminals" allowClear style={{ width: 260 }}
          defaultValue={params.search} onSearch={(search) => fetchItems({ search, page: 1 })} />
        <Select placeholder="Status" allowClear style={{ width: 140 }} value={params.active}
          options={[{ value: 1, label: 'Active' }, { value: 0, label: 'Inactive' }]}
          onChange={(active) => fetchItems({ active, page: 1 })} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => fetchItems()} /></Tooltip>
      </Space>

      <Table rowKey="id" columns={columns} dataSource={items} loading={isLoading} onChange={onTableChange} scroll={{ x: 800 }}
        pagination={{ current: params.page, pageSize: params.per_page, total, showTotal: (n) => `${n} terminal${n === 1 ? '' : 's'}` }} />

      <TerminalFormModal record={editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); fetchItems(); }} />
    </>
  );
};

export default TerminalIndex;
