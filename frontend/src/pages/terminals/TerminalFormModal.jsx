// src/pages/terminals/TerminalFormModal.jsx — add / edit a terminal (till). record: null = closed, {} = add, a record = edit.
// The invoice counters are not here: only sales move them.

import { useState } from 'react';
import { App, Col, Form, Input, Modal, Row, Switch } from 'antd';
import LocationSelect from '../../components/inputs/LocationSelect';
import terminalApi from '../../services/terminals/terminalApi';
import useModalForm from '../../hooks/useModalForm';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';

const TerminalFormModal = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const { form, modalProps, formProps } = useModalForm();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const { data } = isEdit ? await terminalApi.update(record.id, values) : await terminalApi.create(values);
      message.success(isEdit ? 'Terminal updated.' : 'Terminal added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open={!!record} width={560} title={isEdit ? 'Edit Terminal' : 'Add Terminal'} keyboard={false} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit ? {
          code: record.code, name: record.name, location_id: record.location_id, machine_id: record.machine_id,
          serial_no: record.serial_no, ptu_no: record.ptu_no, active: record.active,
        } : { active: true }}>
        <Row gutter={12}>
          <Col span={8}>
            <Form.Item name="code" label="Code" rules={[{ required: true, message: 'Enter a code.' }]} extra="On invoices, e.g. T1">
              <Input autoFocus maxLength={20} style={{ textTransform: 'uppercase' }} />
            </Form.Item>
          </Col>
          <Col span={16}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input maxLength={255} placeholder="Till 1" />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="location_id" label="Store" rules={[{ required: true, message: 'Choose the store.' }]}>
          <LocationSelect type="store" />
        </Form.Item>
        <Row gutter={12}>
          <Col span={8}><Form.Item name="machine_id" label="MIN" tooltip="BIR machine identification number"><Input maxLength={50} /></Form.Item></Col>
          <Col span={8}><Form.Item name="serial_no" label="Serial no."><Input maxLength={50} /></Form.Item></Col>
          <Col span={8}><Form.Item name="ptu_no" label="PTU no." tooltip="BIR Permit to Use"><Input maxLength={50} /></Form.Item></Col>
        </Row>
        <Form.Item name="active" label="Active" valuePropName="checked">
          <Switch />
        </Form.Item>
      </Form>
    </Modal>
  );
};

export default TerminalFormModal;
