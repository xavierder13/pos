// src/pages/suppliers/SupplierFormModal.jsx — add / edit a supplier. record: null = closed, {} = add, a record = edit.

import { useState } from 'react';
import { App, Col, Form, Input, InputNumber, Modal, Row, Switch } from 'antd';
import supplierApi from '../../services/suppliers/supplierApi';
import useModalForm from '../../hooks/useModalForm';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';

const SupplierFormModal = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const { form, modalProps, formProps } = useModalForm();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const { data } = isEdit ? await supplierApi.update(record.id, values) : await supplierApi.create(values);
      message.success(isEdit ? 'Supplier updated.' : 'Supplier added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open={!!record} title={isEdit ? 'Edit Supplier' : 'Add Supplier'} width={620} keyboard={false} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit
          ? { code: record.code, name: record.name, contact_person: record.contact_person, phone: record.phone, email: record.email,
            address: record.address, tin: record.tin, payment_terms: record.payment_terms, notes: record.notes, active: record.active }
          : { active: true, payment_terms: 0 }}>
        <Row gutter={12}>
          <Col span={16}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input autoFocus maxLength={255} />
            </Form.Item>
          </Col>
          <Col span={8}>
            <Form.Item name="code" label="Code" tooltip="Leave blank for the next SUP- number">
              <Input maxLength={20} style={{ textTransform: 'uppercase' }} />
            </Form.Item>
          </Col>
        </Row>
        <Row gutter={12}>
          <Col span={12}><Form.Item name="contact_person" label="Contact person"><Input maxLength={255} /></Form.Item></Col>
          <Col span={12}><Form.Item name="phone" label="Phone"><Input maxLength={30} /></Form.Item></Col>
        </Row>
        <Row gutter={12}>
          <Col span={12}><Form.Item name="email" label="Email" rules={[{ type: 'email', message: 'Not an email address.' }]}><Input maxLength={255} /></Form.Item></Col>
          <Col span={6}><Form.Item name="tin" label="TIN"><Input maxLength={30} /></Form.Item></Col>
          <Col span={6}>
            <Form.Item name="payment_terms" label="Terms (days)" tooltip="0 = cash / COD">
              <InputNumber min={0} max={365} precision={0} style={{ width: '100%' }} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="address" label="Address"><Input maxLength={500} /></Form.Item>
        <Form.Item name="notes" label="Notes"><Input.TextArea rows={2} maxLength={2000} /></Form.Item>
        <Form.Item name="active" label="Active" valuePropName="checked"><Switch /></Form.Item>
      </Form>
    </Modal>
  );
};

export default SupplierFormModal;
