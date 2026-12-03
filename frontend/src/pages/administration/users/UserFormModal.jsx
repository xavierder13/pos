// src/pages/administration/users/UserFormModal.jsx
//
// Add / edit a user. record: null = closed, {} = add, a user = edit.
// Two columns: Account (name, email, roles, active) | Password (password, expiry, forced change).

import { useState } from 'react';
import { App, Checkbox, Col, Divider, Form, Input, InputNumber, Modal, Row, Select, Switch } from 'antd';
import userApi from '../../../services/administration/userApi';
import useUserStore from '../../../store/userStore';
import useModalForm from '../../../hooks/useModalForm';
import handleApiError from '../../../utils/handleApiError';
import applyFormErrors from '../../../utils/formErrors';

const UserFormModal = ({ record, roles, onClose, onSaved }) => {
  const { message } = App.useApp();
  const { form, modalProps, formProps } = useModalForm();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;
  const defaultDays = useUserStore((state) => state.passwordExpiryDefaultDays);
  const neverExpires = Form.useWatch('password_never_expires', form);

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const payload = { ...values, password_expiry_days: values.password_never_expires ? null : (values.password_expiry_days ?? null) };
      const { data } = isEdit ? await userApi.update(record.id, payload) : await userApi.create(payload);
      message.success(isEdit ? 'User updated.' : 'User added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open={!!record} title={isEdit ? 'Edit User' : 'Add User'} keyboard={false} width={760} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit
          ? { name: record.name, email: record.email, active: record.active, must_change_password: !!record.must_change_password,
            password_never_expires: !!record.password_never_expires, password_expiry_days: record.password_expiry_days ?? null,
            roles: record.roles?.map((r) => r.id) ?? [] }
          : { active: true, must_change_password: true, password_never_expires: false, password_expiry_days: null, roles: [] }}>
        <Row gutter={24}>
          <Col xs={24} md={12}>
            <Divider titlePlacement="start" plain style={{ marginTop: 0 }}>Account</Divider>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input autoFocus />
            </Form.Item>
            <Form.Item name="email" label="Email"
              rules={[{ required: true, message: 'Enter the email.' }, { type: 'email', message: 'Enter a valid email.' }]}>
              <Input autoComplete="off" />
            </Form.Item>
            <Form.Item name="roles" label="Roles">
              <Select mode="multiple" allowClear placeholder="No roles" optionFilterProp="label"
                options={roles.map((r) => ({ value: r.id, label: r.name }))} />
            </Form.Item>
            <Form.Item name="active" label="Active" valuePropName="checked" style={{ marginBottom: 0 }}>
              <Switch />
            </Form.Item>
          </Col>
          <Col xs={24} md={12}>
            <Divider titlePlacement="start" plain style={{ marginTop: 0 }}>Password</Divider>
            <Form.Item name="password" label="Password"
              rules={[{ required: !isEdit, message: 'Enter a password.' }, { min: 8, message: 'At least 8 characters.' }]}>
              <Input.Password autoComplete="new-password" placeholder={isEdit ? 'Leave blank to keep the current password' : undefined} />
            </Form.Item>
            <Form.Item name="password_confirmation" label="Confirm password" dependencies={['password']}
              rules={[({ getFieldValue }) => ({
                validator: (_, value) => (!getFieldValue('password') || value === getFieldValue('password')
                  ? Promise.resolve() : Promise.reject(new Error('The passwords don\'t match.'))),
              })]}>
              <Input.Password autoComplete="new-password" />
            </Form.Item>
            <Form.Item label="Expires within" style={{ marginBottom: 12 }}
              extra={neverExpires ? 'This password never has to be changed.' : `Blank = the default${defaultDays ? ` (${defaultDays} days)` : ''} from Session Settings.`}>
              <Row gutter={12} align="middle" wrap={false}>
                <Col span={12}>
                  <Form.Item name="password_expiry_days" noStyle>
                    <InputNumber min={1} max={365} precision={0} suffix="days" style={{ width: '100%' }} disabled={neverExpires || saving}
                      placeholder={neverExpires ? 'Never' : (defaultDays ? `${defaultDays} (default)` : 'Default')} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="password_never_expires" valuePropName="checked" noStyle>
                    <Checkbox>Never expires</Checkbox>
                  </Form.Item>
                </Col>
              </Row>
            </Form.Item>
            <Form.Item name="must_change_password" valuePropName="checked" style={{ marginBottom: 0 }}>
              <Checkbox>Require password change at next sign-in</Checkbox>
            </Form.Item>
          </Col>
        </Row>
      </Form>
    </Modal>
  );
};

export default UserFormModal;
