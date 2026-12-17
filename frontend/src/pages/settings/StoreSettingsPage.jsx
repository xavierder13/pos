// src/pages/settings/StoreSettingsPage.jsx — /settings/store: the business printed on invoices (BIR header),
// VAT mode and rate, the senior / PWD discount, the cashier discount limit, loyalty points, and the
// receipt's header / footer. Percentages are shown as % and stored as basis points; money as centavos.

import { useEffect, useState } from 'react';
import { App, Button, Card, Col, Form, Input, InputNumber, Row, Spin, Switch, Typography, Upload } from 'antd';
import { DeleteOutlined, QrcodeOutlined, SaveOutlined } from '@ant-design/icons';
import PageHeader from '../../components/PageHeader';
import MoneyInput from '../../components/inputs/MoneyInput';
import storeSettingApi from '../../services/settings/storeSettingApi';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';
import { formatDateTime } from '../../utils/formatDate';

const PCT_FIELDS = ['vat_rate_bp', 'sc_pwd_discount_bp', 'max_discount_bp'];
const toForm = (s) => ({ ...s, ...Object.fromEntries(PCT_FIELDS.map((f) => [f, s[f] / 100])) });
const toApi = (v) => ({ ...v, ...Object.fromEntries(PCT_FIELDS.map((f) => [f, Math.round((v[f] ?? 0) * 100)])) });

const StoreSettingsPage = () => {
  const { message } = App.useApp();
  const [form] = Form.useForm();
  const [loaded, setLoaded] = useState(null);
  const [saving, setSaving] = useState(false);
  const vat = Form.useWatch('vat_registered', form);
  const loyalty = Form.useWatch('loyalty_enabled', form);
  const qr = Form.useWatch('ewallet_qr', form);

  // the merchant QR is kept as a small data URL in the settings (≤ 500 KB)
  const readQr = (file) => {
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { message.error('Use a PNG, JPEG or WebP image.'); return Upload.LIST_IGNORE; }
    if (file.size > 500 * 1024) { message.error('Keep the QR image under 500 KB.'); return Upload.LIST_IGNORE; }
    const reader = new FileReader();
    reader.onload = () => form.setFieldValue('ewallet_qr', reader.result);
    reader.readAsDataURL(file);
    return false;
  };

  useEffect(() => {
    storeSettingApi.get().then(({ data }) => { setLoaded(data.data); form.setFieldsValue(toForm(data.data)); })
      .catch((error) => handleApiError(error, message));
  }, [form, message]);

  const save = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      const { data } = await storeSettingApi.update(toApi(values));
      message.success(data.message);
      setLoaded(data.data);
    } catch (error) {
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  if (!loaded) return <Spin size="large" style={{ display: 'block', margin: '80px auto' }} />;

  return (
    <>
      <PageHeader title="Store settings" subtitle={`Last saved ${formatDateTime(loaded.updated_at)}`}
        extra={<Button type="primary" icon={<SaveOutlined />} loading={saving} onClick={save}>Save</Button>} />
      <Form form={form} layout="vertical" disabled={saving}>
        <Row gutter={[16, 16]}>
          <Col xs={24} xl={12}>
            <Card title="Business on the invoice" size="small">
              <Form.Item name="business_name" label="Registered name" rules={[{ required: true, message: 'Enter the registered name.' }]}><Input maxLength={255} /></Form.Item>
              <Form.Item name="trade_name" label="Business style / trade name"><Input maxLength={255} /></Form.Item>
              <Form.Item name="address" label="Address" tooltip="The head office's registered address; a location with its own address (Setup → Locations) prints that one"><Input.TextArea rows={2} maxLength={500} /></Form.Item>
              <Row gutter={12}>
                <Col span={16}><Form.Item name="tin" label="TIN"><Input maxLength={30} placeholder="000-000-000" /></Form.Item></Col>
                <Col span={8}><Form.Item name="branch_code" label="Branch code" tooltip="Head office / default: 00000. Each store sets its own in Setup → Locations." rules={[{ required: true, message: 'Required.' }]}><Input maxLength={10} /></Form.Item></Col>
              </Row>
              <Form.Item name="receipt_header" label="Receipt header line"><Input maxLength={500} /></Form.Item>
              <Form.Item name="receipt_footer" label="Receipt footer"><Input.TextArea rows={2} maxLength={500} placeholder="e.g. Salamat po! Balik po kayo." /></Form.Item>
            </Card>
          </Col>
          <Col xs={24} xl={12}>
            <Card title="Tax and discounts" size="small">
              <Row gutter={12}>
                <Col span={12}>
                  <Form.Item name="vat_registered" label="VAT-registered" valuePropName="checked"
                    tooltip="Off for non-VAT sellers (percentage tax): invoices then show no VAT."><Switch /></Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="vat_rate_bp" label="VAT rate" rules={[{ required: true, message: 'Required.' }]}>
                    <InputNumber min={0} max={50} precision={2} suffix="%" style={{ width: '100%' }} disabled={!vat || saving} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="sc_pwd_discount_bp" label="Senior / PWD discount" rules={[{ required: true, message: 'Required.' }]}>
                    <InputNumber min={0} max={100} precision={2} suffix="%" style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="max_discount_bp" label="Cashier discount limit" tooltip="Above this, the sale-discount-override permission is needed"
                    rules={[{ required: true, message: 'Required.' }]}>
                    <InputNumber min={0} max={100} precision={2} suffix="%" style={{ width: '100%' }} />
                  </Form.Item>
                </Col>
              </Row>
              <Form.Item name="blind_close" label="Blind close" valuePropName="checked"
                tooltip="The cashier counts the drawer without seeing the expected cash; the Z reading shows over / short after the close. Managers (Shifts list) still see it.">
                <Switch />
              </Form.Item>
              <Typography.Paragraph type="secondary">Prices are VAT-inclusive. Changes apply to new sales; completed sales keep the amounts they were sold at.</Typography.Paragraph>
            </Card>
            <Card title="E-wallet QR (GCash · Maya · QR Ph)" size="small" style={{ marginTop: 16 }}>
              <Form.Item name="ewallet_qr" hidden><Input /></Form.Item>
              <div className="qr-setting">
                {qr ? <img src={qr} alt="Store QR" className="qr-setting__img" /> : <div className="qr-setting__empty"><QrcodeOutlined /></div>}
                <div style={{ flex: 1 }}>
                  <Typography.Paragraph type="secondary">Your merchant QR, shown on the payment screen when the customer pays by e-wallet. The cashier still enters the wallet's reference number.</Typography.Paragraph>
                  <Upload accept="image/png,image/jpeg,image/webp" showUploadList={false} beforeUpload={readQr}>
                    <Button icon={<QrcodeOutlined />}>{qr ? 'Replace image' : 'Upload QR image'}</Button>
                  </Upload>
                  {qr && <Button danger type="text" icon={<DeleteOutlined />} onClick={() => form.setFieldValue('ewallet_qr', null)}>Remove</Button>}
                  <Form.Item name="ewallet_qr_label" label="Caption" style={{ marginTop: 12, marginBottom: 0 }}>
                    <Input maxLength={100} placeholder="e.g. Scan with GCash, Maya or any QR Ph app" />
                  </Form.Item>
                </div>
              </div>
            </Card>
            <Card title="Loyalty points" size="small" style={{ marginTop: 16 }}>
              <Form.Item name="loyalty_enabled" label="Customers earn and spend points" valuePropName="checked"><Switch /></Form.Item>
              <Row gutter={12}>
                <Col span={12}>
                  <Form.Item name="points_earn_per" label="Spend per point earned" rules={[{ required: true, message: 'Required.' }]}>
                    <MoneyInput min={0.01} disabled={!loyalty || saving} />
                  </Form.Item>
                </Col>
                <Col span={12}>
                  <Form.Item name="point_value" label="One point is worth" rules={[{ required: true, message: 'Required.' }]}>
                    <MoneyInput min={0.01} disabled={!loyalty || saving} />
                  </Form.Item>
                </Col>
              </Row>
            </Card>
          </Col>
        </Row>
      </Form>
    </>
  );
};

export default StoreSettingsPage;
