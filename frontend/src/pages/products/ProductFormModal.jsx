// src/pages/products/ProductFormModal.jsx — add / edit a product. record: null = closed, {} = add, a record = edit.
// Price and cost are typed in pesos and sent as integer centavos (MoneyInput). "Options" sets the variant parent
// (one level) and the modifier groups offered at the till. "Selling units" adds pack / box / case with their own
// barcode and price (stock stays in the base unit); a record from the list has no units, so they are loaded first.

import { useEffect, useState } from 'react';
import { App, Col, Divider, Form, Input, InputNumber, Modal, Row, Select, Switch } from 'antd';
import { BarcodeOutlined } from '@ant-design/icons';
import productApi from '../../services/products/productApi';
import useModalForm from '../../hooks/useModalForm';
import useCategoryOptions from '../../hooks/useCategoryOptions';
import useModifierGroupOptions from '../../hooks/useModifierGroupOptions';
import ProductPicker from '../../components/inputs/ProductPicker';
import MoneyInput from '../../components/inputs/MoneyInput';
import UnitsEditor from '../../components/inputs/UnitsEditor';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';
import { TAX_CLASS_OPTIONS } from '../../utils/tax';
import { UNITS } from '../../utils/quantity';

const FIELDS = ['sku', 'barcode', 'name', 'description', 'category_id', 'parent_id', 'variant_name', 'modifier_group_ids', 'unit', 'price', 'cost', 'tax_class',
  'sc_pwd_eligible', 'track_stock', 'tracking', 'reorder_level', 'active'];

const ProductFormModal = ({ record, onClose, onSaved }) => {
  const { message } = App.useApp();
  const { form, modalProps, formProps } = useModalForm();
  const categories = useCategoryOptions();
  const modifierGroups = useModifierGroupOptions();
  const [saving, setSaving] = useState(false);
  const isEdit = !!record?.id;
  const tracked = Form.useWatch('track_stock', form);
  const parentId = Form.useWatch('parent_id', form);
  const tracking = Form.useWatch('tracking', form);
  const price = Form.useWatch('price', form);
  const unit = Form.useWatch('unit', form);
  const [unitsReady, setUnitsReady] = useState(!isEdit || Array.isArray(record?.units));

  // the list's records carry no units: load them before the form may send (and so replace) the list
  useEffect(() => {
    if (!isEdit || Array.isArray(record?.units)) return undefined;
    let alive = true;
    productApi.getById(record.id).then(({ data }) => {
      if (!alive) return;
      form.setFieldValue('units', data.data.units ?? []);
      setUnitsReady(true);
    }).catch((error) => handleApiError(error, message));
    return () => { alive = false; };
  }, [isEdit, record, form, message]);

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const payload = { ...values, parent_id: values.parent_id ?? null, variant_name: values.parent_id ? values.variant_name : null, modifier_group_ids: values.modifier_group_ids ?? [] };
      if (unitsReady) {
        payload.units = (values.units ?? []).map((u) => ({ id: u.id, name: u.name, factor: u.factor, barcode: u.barcode || null, price: u.price ?? null, active: u.active !== false }));
      } else {
        delete payload.units;   // not loaded yet: leave the product's units as they are
      }
      const { data } = isEdit ? await productApi.update(record.id, payload) : await productApi.create(payload);
      message.success(isEdit ? 'Product updated.' : 'Product added.');
      onSaved(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open={!!record} title={isEdit ? 'Edit Product' : 'Add Product'} keyboard={false} width={720} {...modalProps}
      okText={isEdit ? 'Save' : 'Add'} onOk={save} confirmLoading={saving} onCancel={onClose}>
      <Form {...formProps} layout="vertical" disabled={saving}
        initialValues={isEdit
          ? { ...Object.fromEntries(FIELDS.map((f) => [f, record[f]])), units: (record.units ?? []).map((u) => ({ ...u, factor: Number(u.factor) })) }
          : { unit: 'pc', tax_class: 'vatable', track_stock: true, tracking: 'none', sc_pwd_eligible: false, reorder_level: 0, active: true }}>
        <Row gutter={12}>
          <Col xs={24} sm={14}>
            <Form.Item name="name" label="Name" rules={[{ required: true, message: 'Enter the name.' }]}>
              <Input autoFocus placeholder="e.g. Jasmine Rice 2kg" />
            </Form.Item>
          </Col>
          <Col xs={24} sm={10}>
            <Form.Item name="category_id" label="Category">
              <Select allowClear options={categories} placeholder="None" showSearch={{ optionFilterProp: 'label' }} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={8}>
            <Form.Item name="sku" label="SKU" rules={[{ required: true, message: 'Enter the SKU.' }]}>
              <Input maxLength={64} style={{ textTransform: 'uppercase' }} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={10}>
            <Form.Item name="barcode" label="Barcode" tooltip="Scan it into this box">
              <Input maxLength={64} prefix={<BarcodeOutlined />} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={6}>
            <Form.Item name="unit" label="Unit">
              <Select options={UNITS.map((u) => ({ value: u, label: u }))} />
            </Form.Item>
          </Col>
        </Row>

        <Divider titlePlacement="start" plain>Price &amp; tax</Divider>
        <Row gutter={12}>
          <Col xs={12} sm={6}>
            <Form.Item name="price" label="Selling price" tooltip="VAT-inclusive for VATable items" rules={[{ required: true, message: 'Enter the price.' }]}>
              <MoneyInput />
            </Form.Item>
          </Col>
          <Col xs={12} sm={6}>
            <Form.Item name="cost" label="Unit cost" tooltip="Updated automatically from the last receipt">
              <MoneyInput />
            </Form.Item>
          </Col>
          <Col xs={12} sm={6}>
            <Form.Item name="tax_class" label="Tax class">
              <Select options={TAX_CLASS_OPTIONS} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={6}>
            <Form.Item name="sc_pwd_eligible" label="Senior / PWD discount" valuePropName="checked"
              tooltip="20% discount + VAT exemption applies (RA 9994 / RA 10754)">
              <Switch />
            </Form.Item>
          </Col>
        </Row>

        <Divider titlePlacement="start" plain>Options</Divider>
        <Row gutter={12}>
          <Col xs={24} sm={12}>
            <Form.Item name="parent_id" label="Variant of" tooltip="Sizes / colours: each variant is its own product (SKU, price, stock); the register shows the main product and asks which one">
              <ProductPicker trackedOnly={false} allowClear placeholder={record?.parent ? `${record.parent.sku} · ${record.parent.name}` : 'Not a variant'} />
            </Form.Item>
          </Col>
          <Col xs={24} sm={12}>
            <Form.Item name="variant_name" label="Variant name" rules={[{ required: !!parentId, message: 'e.g. Large or Red.' }]}>
              <Input maxLength={100} disabled={!parentId || saving} placeholder="e.g. Large" />
            </Form.Item>
          </Col>
          <Col xs={24}>
            <Form.Item name="modifier_group_ids" label="Modifier groups" tooltip="Options asked at the till, e.g. Size, Add-ons, Sugar level (Catalog → Modifiers)">
              <Select mode="multiple" allowClear options={modifierGroups} placeholder="None" optionFilterProp="label" />
            </Form.Item>
          </Col>
        </Row>

        <Divider titlePlacement="start" plain>Selling units</Divider>
        {tracking && tracking !== 'none' ? (
          <p className="muted-sm">Sold by lot or serial number: in its base unit only.</p>
        ) : (
          <Form.Item name="units" extra={`Sell by pack, box or case besides the ${unit || 'base unit'}: each its own barcode and price; stock is counted in ${unit || 'the base unit'}.`}
            rules={[{ validator: (_, v = []) => (v.every((u) => u.name?.trim() && u.factor > 0) ? Promise.resolve() : Promise.reject(new Error('Give each unit a name and how many it holds.'))) }]}>
            <UnitsEditor basePrice={price ?? 0} baseUnit={unit || 'pc'} disabled={saving || !unitsReady} />
          </Form.Item>
        )}

        <Divider titlePlacement="start" plain>Stock</Divider>
        <Row gutter={12}>
          <Col xs={12} sm={8}>
            <Form.Item name="track_stock" label="Track stock" valuePropName="checked" tooltip="Off for services (delivery, gift wrapping)">
              <Switch />
            </Form.Item>
          </Col>
          <Col xs={12} sm={8}>
            <Form.Item name="tracking" label="Lots / serials" tooltip="Batch & expiry: lot numbers, sold first-expiry-first-out. Serial numbers: one per unit, scanned at the till. Change only while the product has no stock.">
              <Select disabled={!tracked || saving} options={[{ value: 'none', label: 'Not tracked' }, { value: 'batch', label: 'Batch & expiry' }, { value: 'serial', label: 'Serial numbers' }]} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={8}>
            <Form.Item name="reorder_level" label="Reorder level" tooltip="Low-stock alert at or below this, per location">
              <InputNumber min={0} precision={3} style={{ width: '100%' }} disabled={!tracked} />
            </Form.Item>
          </Col>
          <Col xs={12} sm={8}>
            <Form.Item name="active" label="Active" valuePropName="checked" tooltip="Inactive products disappear from the register">
              <Switch />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="description" label="Description">
          <Input.TextArea rows={2} showCount maxLength={2000} />
        </Form.Item>
      </Form>
    </Modal>
  );
};

export default ProductFormModal;
