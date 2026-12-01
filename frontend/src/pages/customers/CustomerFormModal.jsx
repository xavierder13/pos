// src/pages/customers/CustomerFormModal.jsx — add / edit a customer. record: null = closed, {} = add, a record = edit.
// Loyalty points are not editable: sales and returns change them. Also used by the register (onSaved gets the customer).

import { useState } from 'react';
import { App, Col, Form, Input, Modal, Row, Select, Switch } from 'antd';
import customerApi from '../../services/customers/customerApi';
import useModalForm from '../../hooks/useModalForm';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';

const CustomerFormModal = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const { form, modalProps, formProps } = useModalForm();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;
  const scType = Form.useWatch('sc_pwd_type', form);

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const payload = { ...values, sc_pwd_type: values.sc_pwd_type || null, sc_pwd_id: values.sc_pwd_type ? values.sc_pwd_id : null };
      const { data } = isEdit ? await customerApi.update(record.id, payload) : await customerApi.create(payload);
      message.success(isEdit ? 'Customer updated.' : 'Customer added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open={!!record} title={isEdit ? 'Edit Customer' : 'Add Customer'} width={620} keyboard={false} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit
          ? { code: record.code, name: record.name, phone: record.phone, email: record.email, address: record.address, tin: record.tin,
            sc_pwd_type: record.sc_pwd_type ?? '', sc_pwd_id: record.sc_pwd_id, notes: record.notes, active: record.active }
          : { active: true, sc_pwd_type: '', name: record?.name }}>
        <Row gutter={12}>
          <Col span={16}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input autoFocus maxLength={255} />
            </Form.Item>
          </Col>
          <Col span={8}>
            <Form.Item name="code" label="Code" tooltip="Leave blank for the next CUS- number">
              <Input maxLength={20} style={{ textTransform: 'uppercase' }} />
            </Form.Item>
          </Col>
        </Row>
        <Row gutter={12}>
          <Col span={12}><Form.Item name="phone" label="Mobile / phone"><Input maxLength={30} /></Form.Item></Col>
          <Col span={12}><Form.Item name="email" label="Email" rules={[{ type: 'email', message: 'Not an email address.' }]}><Input maxLength={255} /></Form.Item></Col>
        </Row>
        <Form.Item name="address" label="Address"><Input maxLength={500} /></Form.Item>
        <Row gutter={12}>
          <Col span={8}><Form.Item name="tin" label="TIN" tooltip="Printed on the invoice when the buyer asks"><Input maxLength={30} /></Form.Item></Col>
          <Col span={8}>
            <Form.Item name="sc_pwd_type" label="Senior / PWD">
              <Select options={[{ value: '', label: 'None' }, { value: 'senior', label: 'Senior citizen' }, { value: 'pwd', label: 'PWD' }]} />
            </Form.Item>
          </Col>
          <Col span={8}>
            <Form.Item name="sc_pwd_id" label="ID number" rules={[{ required: !!scType, message: 'Enter the ID number.' }]}>
              <Input maxLength={50} disabled={!scType} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="notes" label="Notes"><Input.TextArea rows={2} maxLength={2000} /></Form.Item>
        <Form.Item name="active" label="Active" valuePropName="checked"><Switch /></Form.Item>
      </Form>
    </Modal>
  );
};

export default CustomerFormModal;
