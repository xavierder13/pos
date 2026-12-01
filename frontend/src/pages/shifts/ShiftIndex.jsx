// src/pages/shifts/ShiftIndex.jsx — /shifts: cash drawer sessions per terminal, open and closed, with the
// counted cash and over / short. The row opens the X (open) or Z (closed) reading.

import { Link } from 'react-router-dom';
import { Button, DatePicker, Select, Space, Table, Tag, Tooltip } from 'antd';
import { ReloadOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import TerminalSelect from '../../components/inputs/TerminalSelect';
import usePagedList from '../../hooks/usePagedList';
import shiftApi from '../../services/shifts/shiftApi';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import OverShort from './OverShort';

const ShiftIndex = () => {
  const list = usePagedList(shiftApi.list);

  const columns = [
    { title: 'Shift', dataIndex: 'id', key: 'id', width: 90, render: (n) => <Link to={`/shifts/${n}`}>#{n}</Link> },
    { title: 'Terminal', key: 'terminal', width: 180, render: (_, s) => `${s.terminal?.code} · ${s.terminal?.name}` },
    { title: 'Status', dataIndex: 'status', key: 'status', width: 120, render: (st, s) => (st === 'open' ? <Tag color="green">Open</Tag> : <Tag>Z #{s.z_number}</Tag>) },
    { title: 'Opened', key: 'opened', width: 230, render: (_, s) => <>{formatDateTime(s.opened_at)}<div className="muted-sm">{s.user?.name}</div></> },
    { title: 'Closed', key: 'closed', width: 230, render: (_, s) => (s.closed_at ? <>{formatDateTime(s.closed_at)}<div className="muted-sm">{s.closer?.name}</div></> : '—') },
    { title: 'Float', dataIndex: 'opening_float', key: 'float', width: 120, align: 'right', render: (v) => <span className="money">{formatMoney(v)}</span> },
    { title: 'Counted', dataIndex: 'counted_cash', key: 'counted', width: 130, align: 'right', render: (v) => (v === null ? '—' : <span className="money">{formatMoney(v)}</span>) },
    { title: 'Over / short', dataIndex: 'cash_difference', key: 'diff', width: 150, align: 'right', render: (v) => <OverShort value={v} /> },
  ];

  return (
    <>
      <PageHeader title="Shifts" subtitle="Cash drawer sessions, X and Z readings" />
      <Space wrap style={{ marginBottom: 16 }}>
        <TerminalSelect allowAll value={list.params.terminal_id ?? null} onChange={(id) => list.reload({ terminal_id: id ?? undefined })} style={{ width: 220 }} />
        <Select placeholder="Status" allowClear style={{ width: 130 }} value={list.params.status} onChange={(status) => list.reload({ status })}
          options={[{ value: 'open', label: 'Open' }, { value: 'closed', label: 'Closed' }]} />
        <DatePicker.RangePicker allowEmpty={[true, true]}
          onChange={(r) => list.reload({ date_from: r?.[0]?.format('YYYY-MM-DD'), date_to: r?.[1]?.format('YYYY-MM-DD') })} />
        <Tooltip title="Reload"><Button icon={<ReloadOutlined />} onClick={() => list.reload({ page: list.params.page })} /></Tooltip>
      </Space>
      <Table rowKey="id" columns={columns} dataSource={list.items} loading={list.loading} scroll={{ x: 1100 }}
        onChange={(p) => list.reload({ page: p.current, per_page: p.pageSize })}
        pagination={{ current: list.params.page, pageSize: list.params.per_page, total: list.total, showTotal: (n) => `${n} shift${n === 1 ? '' : 's'}` }} />
    </>
  );
};

export default ShiftIndex;
