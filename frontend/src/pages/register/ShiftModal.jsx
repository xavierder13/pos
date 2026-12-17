// src/pages/register/ShiftModal.jsx — the open shift at the till: the X reading (live), pay-in / pay-out,
// print the reading, and close the shift: count the cash by bill and coin (or the total), see over / short, get the Z
// reading. Blind close (store setting): the cashier sees no expected cash until the count is in (report.blind).

import { useState } from 'react';
import { Alert, App, Button, Descriptions, Form, Input, Modal, Segmented, Space, Tag } from 'antd';
import { PrinterOutlined } from '@ant-design/icons';
import dayjs from 'dayjs';
import MoneyInput from '../../components/inputs/MoneyInput';
import CashCountGrid from '../../components/inputs/CashCountGrid';
import { countTotal, toRows } from '../../utils/denominations';
import shiftApi from '../../services/shifts/shiftApi';
import handleApiError from '../../utils/handleApiError';
import { formatMoney } from '../../utils/money';
import { METHOD_LABELS } from '../../services/sales/saleApi';
import { COLORS } from '../../utils/theme';

const ShiftModal = ({ shift, pendingOffline = 0, onChange, onClosed, onPrint, onClose }) => {
  const { message } = App.useApp();
  const [mode, setMode] = useState('reading');   // reading | cash | close
  const [form] = Form.useForm();
  const [saving, setSaving] = useState(false);
  const r = shift.report;
  const [byCount, setByCount] = useState(true);   // count by bill and coin (default) or enter the total
  const countedTotal = Form.useWatch('counted_cash', form);
  const count = Form.useWatch('cash_count', form);
  const counted = byCount ? (count ? countTotal(toRows(count)) : undefined) : countedTotal;
  const blind = !!r.blind;

  const submit = async () => {
    try {
      const values = await form.validateFields();
      setSaving(true);
      if (mode === 'cash') {
        const { data } = await shiftApi.cash(shift.id, values);
        message.success(data.message);
        form.resetFields();
        setMode('reading');
        onChange(data.data);
      } else {
        const payload = byCount
          ? { cash_count: toRows(values.cash_count), counted_cash: countTotal(toRows(values.cash_count)) }
          : { counted_cash: values.counted_cash ?? 0 };
        const { data } = await shiftApi.close(shift.id, { ...payload, notes: values.notes });
        message.success(data.message);
        onClosed(data.data);
      }
    } catch (error) {
      if (error?.errorFields) return;
      handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  const reading = (
    <Descriptions size="small" bordered column={1} styles={{ label: { width: 200 } }} items={[
      { key: 'o', label: 'Opened', children: `${dayjs(shift.opened_at).format('MMM D, h:mm A')} by ${shift.user?.name}` },
      { key: 's', label: `Sales (${r.sales_count})`, children: <span className="money">{formatMoney(r.gross_sales)}</span> },
      { key: 'd', label: 'Discounts · SC/PWD', children: <span className="money">−{formatMoney(r.discounts + r.statutory_discounts + r.vat_exemptions)}</span> },
      { key: 'r', label: `Returns (${r.returns_count})`, children: <span className="money">−{formatMoney(r.returns_total)}</span> },
      { key: 'n', label: 'Net sales', children: <strong className="money">{formatMoney(r.net_sales)}</strong> },
      { key: 'v', label: `Voids (${r.voids_count})`, children: <span className="money">{formatMoney(r.voids_total)}</span> },
      ...(blind ? [{ key: 'blind', label: 'Cash', children: <Tag>Hidden until the count (blind close)</Tag> }] : []),
      ...Object.entries(r.payments).map(([m, p]) => ({ key: `p${m}`, label: `${METHOD_LABELS[m]} (${p.count})`, children: <span className="money">{formatMoney(p.amount)}</span> })),
      { key: 'f', label: 'Opening float', children: <span className="money">{formatMoney(r.cash.opening_float)}</span> },
      { key: 'pi', label: 'Pay-ins · pay-outs', children: <span className="money">{formatMoney(r.cash.pay_in)} · −{formatMoney(r.cash.pay_out)}</span> },
      ...(blind ? [] : [{ key: 'e', label: 'Expected cash in drawer', children: <strong className="money">{formatMoney(r.cash.expected)}</strong> }]),
    ]} />
  );

  const diff = (counted ?? 0) - (r.cash.expected ?? 0);

  return (
    <Modal open centered width={mode === 'close' && byCount ? 680 : 560} keyboard={false} onCancel={onClose}
      title={<Space>Shift #{shift.id} <Tag color="green">Open</Tag></Space>}
      footer={mode === 'reading' ? [
        <Button key="print" icon={<PrinterOutlined />} onClick={() => onPrint(r)}>Print X reading</Button>,
        <Button key="cash" onClick={() => setMode('cash')}>Pay in / out</Button>,
        <Button key="close" danger type="primary" disabled={pendingOffline > 0} title={pendingOffline ? 'Offline sales are still waiting to be sent' : undefined}
          onClick={() => setMode('close')}>Close shift</Button>,
      ] : [
        <Button key="back" onClick={() => { setMode('reading'); form.resetFields(); }}>Back</Button>,
        <Button key="ok" type="primary" danger={mode === 'close'} loading={saving} onClick={submit}>{mode === 'cash' ? 'Record' : 'Close shift & print Z'}</Button>,
      ]}>
      {mode === 'reading' && pendingOffline > 0 && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={`${pendingOffline} offline sale(s) not sent yet: the shift can be closed once they are.`} />}
      {mode === 'reading' && reading}
      {mode !== 'reading' && (
        <Form form={form} layout="vertical" initialValues={{ type: 'pay_out' }}>
          {mode === 'cash' && (
            <>
              <Form.Item name="type"><Segmented block size="large" options={[{ value: 'pay_out', label: 'Pay out (cash taken)' }, { value: 'pay_in', label: 'Pay in (cash added)' }]} /></Form.Item>
              <Form.Item name="amount" label="Amount" rules={[{ required: true, message: 'Enter the amount.' }]}><MoneyInput size="large" autoFocus min={0.01} /></Form.Item>
              <Form.Item name="reason" label="Reason" rules={[{ required: true, whitespace: true, message: 'Say why.' }]}><Input size="large" maxLength={255} placeholder="e.g. Ice delivery, change fund" /></Form.Item>
            </>
          )}
          {mode === 'close' && (
            <>
              <Segmented block value={byCount ? 'count' : 'total'} onChange={(v) => setByCount(v === 'count')} style={{ marginBottom: 12 }}
                options={[{ value: 'count', label: 'Count by bill and coin' }, { value: 'total', label: 'Enter the total' }]} />
              <p>{blind ? 'Count every peso in the drawer. The expected amount shows on the Z reading after you close.'
                : <>Count every peso in the drawer. Expected: <strong className="money">{formatMoney(r.cash.expected)}</strong></>}</p>
              {byCount ? (
                <Form.Item name="cash_count" rules={[{ validator: (_, v) => (v && toRows(v).length ? Promise.resolve() : Promise.reject(new Error('Count the drawer (enter the pieces of each bill and coin).'))) }]}>
                  <CashCountGrid />
                </Form.Item>
              ) : (
                <Form.Item name="counted_cash" label="Counted cash" rules={[{ required: true, message: 'Enter the count.' }]}><MoneyInput size="large" autoFocus /></Form.Item>
              )}
              {!blind && counted !== undefined && counted !== null && (
                <p style={{ color: diff === 0 ? COLORS.success : COLORS.error, fontWeight: 700 }}>
                  {diff === 0 ? 'Balanced' : diff < 0 ? `Short ${formatMoney(-diff)}` : `Over ${formatMoney(diff)}`}
                </p>
              )}
              <Form.Item name="notes" label="Notes"><Input.TextArea rows={2} maxLength={1000} /></Form.Item>
            </>
          )}
        </Form>
      )}
    </Modal>
  );
};

export default ShiftModal;
