// src/pages/sales/RefundModal.jsx — refund part or all of what is left of a sale: a quantity per line
// (up to what is left), the till that gives the money back, the reason, how the money goes back, and
// whether the goods return to stock. The estimate is proportional; the server computes the exact
// amounts (refunding everything left takes exactly what is left). Mounted only while open.

import { useEffect, useMemo, useState } from 'react';
import { App, AutoComplete, Button, Col, Form, Input, InputNumber, Modal, Row, Segmented, Select, Switch, Table } from 'antd';
import saleApi, { PAYMENT_METHODS } from '../../services/sales/saleApi';
import terminalApi from '../../services/terminals/terminalApi';
import handleApiError from '../../utils/handleApiError';
import applyFormErrors from '../../utils/formErrors';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';

const REASONS = ['Damaged / defective', 'Wrong item', 'Changed mind', 'Expired', 'Overcharged'];

const RefundModal = ({ sale, onClose, onRefunded }) => {
  const { message } = App.useApp();
  const [form] = Form.useForm();
  const [terminals, setTerminals] = useState([]);
  const [qty, setQty] = useState({});   // sale_line_id → quantity to refund
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    let alive = true;
    terminalApi.getAll({ per_page: 100, active: 1, location_id: sale.location.id }).then(({ data }) => alive && setTerminals(data.data)).catch(() => {});
    return () => { alive = false; };
  }, [sale.location.id]);

  const lines = useMemo(() => sale.lines
    .map((l) => ({ ...l, left: Math.round((l.quantity - (l.refunded_quantity ?? 0)) * 1000) / 1000 }))
    .filter((l) => l.left > 0), [sale.lines]);

  const estimate = lines.reduce((sum, l) => sum + Math.round((l.net_amount * (qty[l.id] ?? 0)) / l.quantity), 0);
  const chosen = lines.filter((l) => (qty[l.id] ?? 0) > 0);

  const submit = async () => {
    try {
      const values = await form.validateFields();
      if (!chosen.length) {
        message.warning('Enter a quantity to refund on at least one item.');
        return;
      }
      setSaving(true);
      const { data } = await saleApi.refund(sale.id, {
        ...values,
        lines: chosen.map((l) => ({ sale_line_id: l.id, quantity: qty[l.id] })),
      });
      message.success(`Refund ${data.data.display_number}: ${formatMoney(data.data.total)} back.`);
      onRefunded(data.data);
    } catch (error) {
      if (error?.errorFields) return;
      if (!applyFormErrors(form, error)) handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  const columns = [
    { title: 'Item', dataIndex: 'name', key: 'name', ellipsis: true },
    { title: 'Left', key: 'left', width: 90, align: 'right', render: (_, l) => <span className="money">{formatQty(l.left, l.unit)}</span> },
    {
      title: 'Refund', key: 'qty', width: 130,
      render: (_, l) => (
        <InputNumber min={0} max={l.left} step={1} value={qty[l.id] ?? 0} aria-label={`Refund quantity for ${l.name}`}
          onChange={(v) => setQty((q) => ({ ...q, [l.id]: Math.min(l.left, Math.max(0, v ?? 0)) }))} />
      ),
    },
  ];

  return (
    <Modal open centered width={640} keyboard={false} title={`Refund from ${sale.display_number}`} onCancel={onClose}
      okText="Refund" okButtonProps={{ danger: true, disabled: !chosen.length }} onOk={submit} confirmLoading={saving}>
      <div style={{ display: 'flex', justifyContent: 'flex-end', marginBottom: 8 }}>
        <Button size="small" onClick={() => setQty(Object.fromEntries(lines.map((l) => [l.id, l.left])))}>Refund everything left</Button>
      </div>
      <Table rowKey="id" size="small" className="refund-lines" columns={columns} dataSource={lines} pagination={false} />

      <Form form={form} layout="vertical" requiredMark={false} disabled={saving} style={{ marginTop: 16 }}
        initialValues={{ terminal_id: sale.terminal.id, method: 'cash', restock: true }}>
        <Row gutter={12}>
          <Col span={12}>
            <Form.Item name="terminal_id" label="Refund at" tooltip="A till of the store that sold it" rules={[{ required: true, message: 'Choose the till.' }]}>
              <Select options={(terminals.length ? terminals : [sale.terminal]).map((t) => ({ value: t.id, label: `${t.code} · ${t.name}` }))} />
            </Form.Item>
          </Col>
          <Col span={12}>
            <Form.Item name="reason" label="Reason" rules={[{ required: true, whitespace: true, message: 'Enter the reason.' }]}>
              <AutoComplete placeholder="Choose or type" maxLength={255} options={REASONS.map((r) => ({ value: r }))}
                filterOption={(input, option) => option.value.toLowerCase().includes(input.toLowerCase())} />
            </Form.Item>
          </Col>
        </Row>
        <Row gutter={12}>
          <Col span={12}>
            <Form.Item name="method" label="Money back by">
              <Segmented block options={Object.entries(PAYMENT_METHODS).map(([value, m]) => ({ value, label: m.label }))} />
            </Form.Item>
          </Col>
          <Col span={12}>
            <Form.Item name="reference" label="Reference (card / e-wallet)">
              <Input maxLength={100} />
            </Form.Item>
          </Col>
        </Row>
        <Form.Item name="restock" label="Put the goods back in stock" valuePropName="checked" style={{ marginBottom: 8 }}>
          <Switch />
        </Form.Item>
      </Form>

      <div className="refund-total">
        <span>Estimated refund</span>
        <span className="money">{formatMoney(estimate)}</span>
      </div>
    </Modal>
  );
};

export default RefundModal;
