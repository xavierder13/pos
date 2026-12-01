// src/pages/modifier_groups/ModifierGroupFormModal.jsx — add / edit a modifier group and its options.
// record: null = closed, {} = add, a group = edit. Form.List in a dialog: its own form, mounted only while
// open (frontend/CLAUDE.md), so it is a separate inner component.

import { useState } from 'react';
import { App, Button, Col, Form, Input, InputNumber, Modal, Row, Switch } from 'antd';
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons';
import modifierGroupApi from '../../services/modifier_groups/modifierGroupApi';
import MoneyInput from '../../components/inputs/MoneyInput';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';

const GroupForm = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const [form] = Form.useForm();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const { data } = isEdit ? await modifierGroupApi.update(record.id, values) : await modifierGroupApi.create(values);
      message.success(isEdit ? 'Modifier group updated.' : 'Modifier group added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open title={isEdit ? 'Edit Modifier Group' : 'Add Modifier Group'} width={640} keyboard={false}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form form={form} layout="vertical" disabled={saving} initialValues={isEdit
        ? { name: record.name, min_select: record.min_select, max_select: record.max_select, active: record.active, modifiers: record.modifiers }
        : { min_select: 0, max_select: 1, active: true, modifiers: [{ price: 0, active: true }] }}>
        <Row gutter={12}>
          <Col span={12}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}><Input autoFocus maxLength={255} placeholder="e.g. Size, Add-ons" /></Form.Item>
          </Col>
          <Col span={4}>
            <Form.Item name="min_select" label="At least" tooltip="1 = the cashier must choose"><InputNumber min={0} max={50} precision={0} style={{ width: '100%' }} /></Form.Item>
          </Col>
          <Col span={4}>
            <Form.Item name="max_select" label="At most" tooltip="0 = no limit"><InputNumber min={0} max={50} precision={0} style={{ width: '100%' }} /></Form.Item>
          </Col>
          <Col span={4}>
            <Form.Item name="active" label="Active" valuePropName="checked"><Switch /></Form.Item>
          </Col>
        </Row>
        <Form.List name="modifiers" rules={[{ validator: async (_, v) => { if (!v?.length) throw new Error('Add at least one option.'); } }]}>
          {(fields, { add, remove }, { errors }) => (
            <div className="doc-lines">
              {fields.map((field, i) => (
                <Row key={field.key} gutter={8} align="top">
                  <Form.Item name={[field.name, 'id']} hidden><Input /></Form.Item>
                  <Col span={12}>
                    <Form.Item name={[field.name, 'name']} label={i === 0 ? 'Option' : null} rules={[{ required: true, message: 'Name it.' }]}><Input maxLength={255} /></Form.Item>
                  </Col>
                  <Col span={7}>
                    <Form.Item name={[field.name, 'price']} label={i === 0 ? 'Adds' : null} rules={[{ required: true, message: 'Price?' }]}><MoneyInput /></Form.Item>
                  </Col>
                  <Col span={3}>
                    <Form.Item name={[field.name, 'active']} label={i === 0 ? 'On' : null} valuePropName="checked"><Switch size="small" /></Form.Item>
                  </Col>
                  <Col span={2}>
                    <Form.Item label={i === 0 ? ' ' : null}><Button type="text" danger icon={<DeleteOutlined />} onClick={() => remove(field.name)} aria-label="Remove option" /></Form.Item>
                  </Col>
                </Row>
              ))}
              <Form.ErrorList errors={errors} />
              <Button type="dashed" icon={<PlusOutlined />} onClick={() => add({ price: 0, active: true })} block>Add option</Button>
            </div>
          )}
        </Form.List>
      </Form>
    </Modal>
  );
};

const ModifierGroupFormModal = ({ record, onClose, onSaved }) => (record ? <GroupForm record={record} onClose={onClose} onSaved={onSaved} /> : null);

export default ModifierGroupFormModal;
