// src/pages/erp/ErpConnectionPage.jsx — Administration → ERP Connection: the ERP's address and the API client this POS
// signs in with (made in the ERP: Administration → Integrations, role POS Sync, scope pos:sync), Test connection, and
// which location sells as which ERP store. While connected, purchasing and stock documents are done in the ERP.

import { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Alert, App, Button, Card, Col, Descriptions, Form, Input, Row, Spin, Switch, Table, Tag } from 'antd';
import { ApiOutlined, SaveOutlined, SyncOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import useAuth from '../../hooks/useAuth';
import erpApi from '../../services/erp/erpApi';
import applyFormErrors from '../../utils/formErrors';
import { formatDateTime } from '../../utils/formatDate';
import handleApiError from '../../utils/handleApiError';

const ErpConnectionPage = () => {
  const { message } = App.useApp();
  const { can } = useAuth();
  const [form] = Form.useForm();
  const [state, setState] = useState(null);
  const [saving, setSaving] = useState(false);
  const [testing, setTesting] = useState(false);
  const [test, setTest] = useState(null);
  const canEdit = can('erp-connection-edit');

  const load = useCallback(async () => {
    try {
      const { data } = await erpApi.getConnection();
      setState(data.data);   // the form takes its first values from it (initialValues): it isn't mounted before
    } catch (error) {
      handleApiError(error, message);
    }
  }, [message]);

  useEffect(() => {
    const run = async () => { await load(); };
    run();
  }, [load]);

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const { data } = await erpApi.saveConnection(values);
      message.success(data.message);
      setState(data.data);
      form.setFieldValue('client_secret', '');
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  const runTest = async () => {
    setTesting(true);
    setTest(null);
    try {
      const { data } = await erpApi.test();
      setTest(data.data);
      message.success(data.message);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setTesting(false);
    }
  };

  if (!state) return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;
  const storeOf = (id) => test?.stores.find((s) => s.location.id === id);

  return (
    <>
      <PageHeader title="ERP Connection"
        subtitle="Connect this POS to the company's ERP: items, prices, customers and stock come from the ERP; each closed shift is posted there." />
      {state.connected && (
        <Alert type="info" showIcon style={{ marginBottom: 16 }} title="Connected to the ERP"
          description="Purchasing, stock receipts, adjustments, transfers and counts are done in the ERP. Stock here is refreshed from it every 15 minutes." />
      )}
      <Row gutter={[16, 16]}>
        <Col xs={24} xl={12}>
          <Card title="Connection" size="small">
            <Form form={form} layout="vertical" disabled={!canEdit || saving}
              initialValues={{ enabled: state.enabled, base_url: state.base_url, client_id: state.client_id, client_secret: '' }}>
              <Form.Item name="enabled" label="Connected" valuePropName="checked">
                <Switch />
              </Form.Item>
              <Form.Item name="base_url" label="ERP address" tooltip="The ERP's web address, e.g. https://erp.example.com (its API is at /api/v1)."
                rules={[{ type: 'url', message: 'Enter a web address (https://…).' }]}>
                <Input placeholder="https://erp.example.com" maxLength={255} />
              </Form.Item>
              <Form.Item name="client_id" label="Client ID" tooltip="From the ERP: Administration → Integrations → the POS's API client.">
                <Input placeholder="erpc_…" maxLength={100} />
              </Form.Item>
              <Form.Item name="client_secret" label="Client secret" extra={state.has_secret ? 'A secret is saved. Leave empty to keep it (enter it again if the address or client ID changes).' : 'Shown once in the ERP when the client is made.'}>
                <Input.Password placeholder={state.has_secret ? '••••••••' : 'erps_…'} maxLength={255} autoComplete="new-password" />
              </Form.Item>
            </Form>
            {canEdit && (
              <Button type="primary" icon={<SaveOutlined />} loading={saving} onClick={save} style={{ marginRight: 8 }}>Save</Button>
            )}
            {canEdit && <Button icon={<ApiOutlined />} loading={testing} onClick={runTest} disabled={!state.has_secret}>Test connection</Button>}
          </Card>
        </Col>
        <Col xs={24} xl={12}>
          <Card title="Status" size="small" extra={can('erp-sync-list') && <Link to="/administration/erp-sync"><SyncOutlined /> ERP Sync</Link>}>
            <Descriptions size="small" column={1} items={[
              { key: 'pull', label: 'Last pull', children: state.last_pull
                ? <>{formatDateTime(state.last_pull.started_at)} <Tag color={state.last_pull.status === 'ok' ? 'green' : 'red'}>{state.last_pull.status}</Tag></>
                : 'Never' },
              { key: 'posted', label: 'Shifts posted', children: state.uploads.posted ?? 0 },
              { key: 'waiting', label: 'Shifts waiting', children: (state.uploads.pending ?? 0) + (state.uploads.sending ?? 0) },
              { key: 'failed', label: 'Shifts not posted', children: state.uploads.failed
                ? <Link to="/administration/erp-sync"><Tag color="red">{state.uploads.failed}</Tag></Link> : 0 },
            ]} />
          </Card>
        </Col>
        <Col xs={24}>
          <Card title="Locations" size="small" extra={can('location-edit') && <Link to="/locations">Edit the ERP store codes in Locations</Link>}>
            <Table rowKey="id" size="small" pagination={false} dataSource={state.locations} columns={[
              { title: 'Location', key: 'l', render: (_, l) => `${l.code} — ${l.name}` },
              { title: 'Type', dataIndex: 'type', width: 110 },
              { title: 'ERP store code', dataIndex: 'erp_store_code', width: 150, render: (v) => v ?? <Tag>Not sent</Tag> },
              { title: 'Test', key: 't', render: (_, l) => {
                const s = storeOf(l.id);
                if (!s) return '—';
                return s.ok
                  ? <Tag color="green">{`${s.store.name} · warehouse ${s.store.warehouse_code} · walk-in ${s.store.customer_code}`}</Tag>
                  : <Tag color="red">{s.message}</Tag>;
              } },
            ]} />
          </Card>
        </Col>
      </Row>
    </>
  );
};

export default ErpConnectionPage;
