// src/pages/purchasing/PurchaseOrderFormModal.jsx — create / edit a purchase order draft: supplier, deliver-to
// location, expected date, lines (product, quantity, unit cost). Mounted only while open, with its own
// form (Form.List in a dialog: see frontend/CLAUDE.md). record: undefined = new, a PO = edit.

import { useState } from 'react';
import { App, Button, Col, DatePicker, Form, Input, InputNumber, Modal, Row } from 'antd';
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import purchaseOrderApi from '../../services/purchasing/purchaseOrderApi';
import LocationSelect from '../../components/inputs/LocationSelect';
import ProductPicker from '../../components/inputs/ProductPicker';
import MoneyInput from '../../components/inputs/MoneyInput';
import SupplierSelect from '../../components/inputs/SupplierSelect';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';
import { formatMoney } from '../../utils/money';

const PurchaseOrderFormModal = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const [form] = Form.useForm();
  const [saving, setSaving] = useState(false);
  const lines = Form.useWatch('lines', form) || [];
  const total = lines.reduce((s, l) => s + (l?.unit_cost && l?.quantity ? Math.round(l.unit_cost * l.quantity) : 0), 0);

  const save = async () => {
    try {
      const v = await form.validateFields();
      setSaving(true);
      const payload = { ...v, expected_date: v.expected_date ? v.expected_date.format('YYYY-MM-DD') : null };
      const { data } = record ? await purchaseOrderApi.update(record.id, payload) : await purchaseOrderApi.create(payload);
      message.success(data.message);
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open width={880} keyboard={false} title={record ? `Edit ${record.number}` : 'New purchase order'} onCancel={onClose} onOk={save}
      okText="Save draft" confirmLoading={saving}>
      <Form form={form} layout="vertical" disabled={saving} initialValues={record ? {
        supplier_id: record.supplier.id, location_id: record.location.id, note: record.note,
        expected_date: record.expected_date ? dayjs(record.expected_date) : null,
        lines: record.lines.map((l) => ({ product_id: l.product_id, quantity: l.quantity, unit_cost: l.unit_cost })),
      } : { lines: [{}] }}>
        <Row gutter={12}>
          <Col xs={24} sm={10}>
            <Form.Item name="supplier_id" label="Supplier" rules={[{ required: true, message: 'Choose a supplier.' }]}>
              <SupplierSelect initial={record?.supplier} />
            </Form.Item>
          </Col>
          <Col xs={24} sm={8}>
            <Form.Item name="location_id" label="Deliver to" rules={[{ required: true, message: 'Choose a location.' }]}><LocationSelect /></Form.Item>
          </Col>
          <Col xs={24} sm={6}>
            <Form.Item name="expected_date" label="Expected"><DatePicker style={{ width: '100%' }} /></Form.Item>
          </Col>
        </Row>
        <Form.List name="lines" rules={[{ validator: async (_, v) => { if (!v?.length) throw new Error('Add at least one product.'); } }]}>
          {(fields, { add, remove }, { errors }) => (
            <div className="doc-lines">
              {fields.map((field, i) => (
                <Row key={field.key} gutter={8} align="top">
                  <Col xs={24} sm={12}>
                    <Form.Item name={[field.name, 'product_id']} label={i === 0 ? 'Product' : null} rules={[{ required: true, message: 'Choose a product.' }]}>
                      <ProductPicker placeholder={record?.lines[i] ? `${record.lines[i].product.sku} · ${record.lines[i].product.name}` : undefined}
                        onPick={(p) => p?.cost && !form.getFieldValue(['lines', field.name, 'unit_cost']) && form.setFieldValue(['lines', field.name, 'unit_cost'], p.cost)} />
                    </Form.Item>
                  </Col>
                  <Col xs={10} sm={5}>
                    <Form.Item name={[field.name, 'quantity']} label={i === 0 ? 'Quantity' : null} rules={[{ required: true, message: 'Qty?' }]}>
                      <InputNumber min={0.001} precision={3} style={{ width: '100%' }} className="money" />
                    </Form.Item>
                  </Col>
                  <Col xs={10} sm={5}>
                    <Form.Item name={[field.name, 'unit_cost']} label={i === 0 ? 'Unit cost' : null} rules={[{ required: true, message: 'Cost?' }]}><MoneyInput /></Form.Item>
                  </Col>
                  <Col xs={4} sm={2}>
                    <Form.Item label={i === 0 ? ' ' : null}><Button type="text" danger icon={<DeleteOutlined />} onClick={() => remove(field.name)} aria-label="Remove line" /></Form.Item>
                  </Col>
                </Row>
              ))}
              <Form.ErrorList errors={errors} />
              <Button type="dashed" icon={<PlusOutlined />} onClick={() => add({})} block>Add product</Button>
            </div>
          )}
        </Form.List>
        {total > 0 && <div className="doc-total"><span>Order total</span><strong className="money">{formatMoney(total)}</strong></div>}
        <Form.Item name="note" label="Note" style={{ marginTop: 16 }}><Input.TextArea rows={2} maxLength={1000} /></Form.Item>
      </Form>
    </Modal>
  );
};

export default PurchaseOrderFormModal;
