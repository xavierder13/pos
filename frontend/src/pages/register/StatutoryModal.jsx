// src/pages/register/StatutoryModal.jsx — a senior citizen / PWD discount on this sale: the type
// (from the catalog's statutory_discounts), the holder's name and ID number (required by law to be
// on the sale), TIN if given. Only eligible items get it; it replaces any manual discount.
// Mounted only while open, so the fields start from `current` each time.

import { Alert, Button, Form, Input, Modal, Segmented } from 'antd';
import { formatMoney } from '../../utils/money';

const StatutoryModal = ({ types, current, eligibleCount, preview, onApply, onRemove, onClose }) => {
  const [form] = Form.useForm();
  const type = Form.useWatch('type', form) ?? current?.type ?? types[0]?.type;

  const apply = async () => {
    const values = await form.validateFields();
    onApply({ type: values.type, name: values.name.trim(), id_no: values.id_no.trim(), tin: values.tin?.trim() || null });
  };

  return (
    <Modal open centered width={480} keyboard={false} title="Senior citizen / PWD discount" onCancel={onClose}
      footer={[
        current && <Button key="remove" danger onClick={onRemove}>Remove discount</Button>,
        <Button key="cancel" onClick={onClose}>Cancel</Button>,
        <Button key="apply" type="primary" disabled={!eligibleCount} onClick={apply}>Apply</Button>,
      ]}>
      {eligibleCount ? (
        <Alert type="info" showIcon style={{ marginBottom: 16 }}
          title={`Applies to ${eligibleCount} eligible item${eligibleCount === 1 ? '' : 's'}: VAT removed, then ${(types.find((t) => t.type === type)?.rate_bp ?? 0) / 100}% off.`}
          description={preview(type) != null ? `New total: ${formatMoney(preview(type))}` : null} />
      ) : (
        <Alert type="warning" showIcon style={{ marginBottom: 16 }} title="No item in this sale qualifies (see the product’s SC/PWD setting)." />
      )}
      <Form form={form} layout="vertical" requiredMark={false} onFinish={apply}
        initialValues={{ type: current?.type ?? types[0]?.type, name: current?.name, id_no: current?.id_no, tin: current?.tin }}>
        <Form.Item name="type">
          <Segmented block size="large" options={types.map((t) => ({ value: t.type, label: t.label }))} />
        </Form.Item>
        <Form.Item name="name" label="Name on the ID" rules={[{ required: true, whitespace: true, message: 'Enter the name.' }]}>
          <Input size="large" maxLength={120} autoFocus autoComplete="off" />
        </Form.Item>
        <Form.Item name="id_no" label="ID number" rules={[{ required: true, whitespace: true, message: 'Enter the ID number.' }]}>
          <Input size="large" maxLength={50} autoComplete="off" />
        </Form.Item>
        <Form.Item name="tin" label="TIN (optional)">
          <Input size="large" maxLength={30} autoComplete="off" />
        </Form.Item>
      </Form>
    </Modal>
  );
};

export default StatutoryModal;
