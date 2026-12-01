// src/pages/terminals/TerminalFormModal.jsx — add / edit a terminal (register). record: null = closed, {} = add, a record = edit.
// The invoice / return / Z sequences and the grand total are never edited here: only sales and shifts move them.

import { useState } from 'react';
import { App, Col, Form, Input, Modal, Row, Switch } from 'antd';
import terminalApi from '../../services/terminals/terminalApi';
import LocationSelect from '../../components/inputs/LocationSelect';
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
    <Modal open={!!record} title={isEdit ? 'Edit Terminal' : 'Add Terminal'} keyboard={false} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit
          ? { code: record.code, name: record.name, location_id: record.location_id, machine_id: record.machine_id, serial_no: record.serial_no, ptu_number: record.ptu_number, active: record.active }
          : { active: true }}>
        <Row gutter={12}>
          <Col span={9}>
            <Form.Item name="code" label="Code" tooltip="Starts every invoice number of this till, e.g. MAIN01-00000001"
              rules={[{ required: true, message: 'Enter a code.' }, { pattern: /^[A-Za-z0-9_-]+$/, message: 'Letters, digits, - and _ only.' }]}>
              <Input autoFocus maxLength={20} style={{ textTransform: 'uppercase' }} />
            </Form.Item>
          </Col>
          <Col span={15}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input placeholder="e.g. Front Counter" />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="location_id" label="Store" rules={[{ required: true, message: 'Choose the store it sells from.' }]}>
          <LocationSelect type="store" />
        </Form.Item>
        <Row gutter={12}>
          <Col span={8}><Form.Item name="machine_id" label="MIN" tooltip="BIR machine identification number"><Input maxLength={50} /></Form.Item></Col>
          <Col span={8}><Form.Item name="serial_no" label="Serial no."><Input maxLength={50} /></Form.Item></Col>
          <Col span={8}><Form.Item name="ptu_number" label="PTU no." tooltip="BIR Permit to Use"><Input maxLength={50} /></Form.Item></Col>
        </Row>
        <Form.Item name="active" label="Active" valuePropName="checked">
          <Switch />
        </Form.Item>
      </Form>
    </Modal>
  );
};

export default TerminalFormModal;
