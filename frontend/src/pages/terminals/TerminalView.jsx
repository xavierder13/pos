// src/pages/terminals/TerminalView.jsx — /terminals/:id, one till: details, BIR machine fields, its counters
// (invoice / refund numbers, accumulated grand totals: moved only by sales) and its history.

import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { App, Button, Col, Popconfirm, Row, Spin, Tag } from 'antd';
import { DeleteOutlined, EditOutlined } from '@ant-design/icons';
import ViewHeader from '../../components/ViewHeader';
import ViewSection from '../../components/ViewSection';
import AuditHistory from '../../components/AuditHistory';
import Attachments from '../../components/Attachments';
import RecordNotFound from '../../components/RecordNotFound';
import useAuth from '../../hooks/useAuth';
import terminalApi from '../../services/terminals/terminalApi';
import handleApiError from '../../utils/handleApiError';
import { formatDateTime } from '../../utils/formatDate';
import { formatMoney } from '../../utils/money';
import TerminalFormModal from './TerminalFormModal';

const LIST_PATH = '/terminals';

const TerminalView = () => {
  const { id } = useParams();
  const navigate = useNavigate();
  const { message } = App.useApp();
  const { can } = useAuth();
  const [record, setRecord] = useState(null);
  const [state, setState] = useState('loading');   // loading | ready | missing
  const [editing, setEditing] = useState(false);

  const load = useCallback(async () => {
    try {
      const { data } = await terminalApi.getById(id);
      setRecord(data.data);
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

  const remove = async () => {
    try {
      const { data } = await terminalApi.remove(record.id);
      message.success(data.message);
      navigate(LIST_PATH);
    } catch (error) {
      handleApiError(error, message);
    }
  };

  if (state === 'loading') return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  if (state === 'missing') return <RecordNotFound title="Terminal not found" backTo={LIST_PATH} />;

  return (
    <>
      <ViewHeader
        backTo={LIST_PATH}
        title={`${record.code} · ${record.name}`}
        tags={<Tag color={record.active ? 'green' : 'default'}>{record.active ? 'Active' : 'Inactive'}</Tag>}
        subtitle={`Terminal #${record.id}`}
        extra={<>
          {can('terminal-edit') && <Button type="primary" icon={<EditOutlined />} onClick={() => setEditing(true)}>Edit</Button>}
          {can('terminal-delete') && (
            <Popconfirm title="Delete this terminal?" description={`${record.code} · ${record.name}`} okText="Delete" okButtonProps={{ danger: true }} onConfirm={remove}>
              <Button danger icon={<DeleteOutlined />}>Delete</Button>
            </Popconfirm>
          )}
        </>}
      />

      <Row gutter={[16, 16]}>
        <Col xs={24} xl={12}>
          <ViewSection title="Details" items={[
            ['Code', record.code],
            ['Name', record.name],
            ['Store', record.location ? `${record.location.code} · ${record.location.name}` : '—'],
            ['MIN', record.machine_id],
            ['Serial no.', record.serial_no],
            ['PTU no.', record.ptu_no],
            ['Status', <Tag key="s" color={record.active ? 'green' : 'default'}>{record.active ? 'Active' : 'Inactive'}</Tag>],
          ]} />
        </Col>
        <Col xs={24} xl={12}>
          <ViewSection title="Counters" items={[
            ['Last sales invoice', record.last_invoice_no ? `SI-${String(record.last_invoice_no).padStart(9, '0')}` : 'None yet'],
            ['Last refund', record.last_refund_no ? `RF-${String(record.last_refund_no).padStart(9, '0')}` : 'None yet'],
            ['Accumulated sales', <span key="as" className="money">{formatMoney(record.accumulated_sales)}</span>],
            ['Accumulated refunds', <span key="ar" className="money">{formatMoney(record.accumulated_refunds)}</span>],
            ['Created', formatDateTime(record.created_at)],
            ['Last updated', formatDateTime(record.updated_at)],
          ]} />
        </Col>
        <Col xs={24} xl={12}>
          <Attachments type="terminal" recordId={record.id} />
        </Col>
        <Col xs={24}>
          <AuditHistory record="Terminal" recordId={record.id} />
        </Col>
      </Row>

      <TerminalFormModal record={editing ? record : null} onClose={() => setEditing(false)}
        onSaved={() => { setEditing(false); load(); }} />
    </>
  );
};

export default TerminalView;
