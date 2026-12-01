// src/pages/register/StatutoryModal.jsx — senior citizen / PWD discount on this sale (RA 9994 / RA 10754):
// the ID number and name are required and printed on the invoice. Only items marked eligible get it
// (VAT removed, then the statutory %); the rest of the sale is priced as usual.

import { Alert, Button, Form, Input, Modal, Segmented } from 'antd';

const StatutoryModal = ({ current, customer, eligibleCount, pct, onApply, onClose }) => {
  const [form] = Form.useForm();
  const fromCustomer = customer?.sc_pwd_type ? { type: customer.sc_pwd_type, id_no: customer.sc_pwd_id, name: customer.name } : null;

  const apply = async () => {
    const values = await form.validateFields();
    onApply({ type: values.type, id_no: values.id_no.trim(), name: values.name.trim() });
  };

  return (
    <Modal open centered width={460} keyboard={false} title="Senior / PWD discount" onCancel={onClose}
      footer={[
        current && <Button key="remove" danger onClick={() => onApply(null)}>Remove</Button>,
        <Button key="cancel" onClick={onClose}>Cancel</Button>,
        <Button key="apply" type="primary" disabled={!eligibleCount} onClick={apply}>Apply</Button>,
      ]}>
      {eligibleCount === 0
        ? <Alert type="warning" showIcon style={{ marginBottom: 12 }} title="No item on this sale qualifies." />
        : <Alert type="info" showIcon style={{ marginBottom: 12 }} title={`${eligibleCount} item${eligibleCount === 1 ? '' : 's'} qualify: VAT is removed, then ${pct}% off.`} />}
      <Form form={form} layout="vertical" initialValues={current ?? fromCustomer ?? { type: 'senior' }}>
        <Form.Item name="type" label="Type">
          <Segmented block size="large" options={[{ value: 'senior', label: 'Senior citizen' }, { value: 'pwd', label: 'PWD' }]} />
        </Form.Item>
        <Form.Item name="id_no" label="ID number" rules={[{ required: true, whitespace: true, message: 'Enter the ID number.' }]}>
          <Input size="large" autoFocus maxLength={50} />
        </Form.Item>
        <Form.Item name="name" label="Name on the ID" rules={[{ required: true, whitespace: true, message: 'Enter the name.' }]}>
          <Input size="large" maxLength={255} />
        </Form.Item>
      </Form>
    </Modal>
  );
};

export default StatutoryModal;
