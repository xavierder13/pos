// src/pages/purchasing/ReceiveModal.jsx — receive a delivery against a purchase order: how much of each open
// line arrived (prefilled with what's still open), the actual unit cost, and for tracked products the lot no. +
// expiry (batch) or the serial numbers (serial); posts a stock receipt.

import { useState } from 'react';
import { App, DatePicker, Input, InputNumber, Modal, Select, Space, Table } from 'antd';
import purchaseOrderApi from '../../services/purchasing/purchaseOrderApi';
import MoneyInput from '../../components/inputs/MoneyInput';
import handleApiError from '../../utils/handleApiError';
import { formatQty } from '../../utils/quantity';

const ReceiveModal = ({ order, onClose, onPosted }) => {
  const { message } = App.useApp();
  const open = order.lines.filter((l) => l.received_quantity < l.quantity);
  const [rows, setRows] = useState(() => Object.fromEntries(open.map((l) => [l.id, { quantity: Math.round((l.quantity - l.received_quantity) * 1000) / 1000, unit_cost: l.unit_cost }])));
  const [reference, setReference] = useState('');
  const [saving, setSaving] = useState(false);
  const set = (id, patch) => setRows((r) => ({ ...r, [id]: { ...r[id], ...patch } }));
  const lines = Object.entries(rows).filter(([, r]) => r.quantity > 0);

  const post = async () => {
    setSaving(true);
    try {
      const { data } = await purchaseOrderApi.receive(order.id, {
        reference: reference.trim() || null,
        lines: lines.map(([id, r]) => ({ line_id: Number(id), quantity: r.quantity, unit_cost: r.unit_cost,
          lot_no: r.lot_no || undefined, expiry_date: r.expiry_date ? r.expiry_date.format('YYYY-MM-DD') : undefined, serials: r.serials })),
      });
      message.success(data.message);
      onPosted(data.data);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Modal open width={1000} keyboard={false} title={`Receive ${order.number}`} onCancel={onClose} onOk={post}
      okText="Post receipt" confirmLoading={saving} okButtonProps={{ disabled: !lines.length }}>
      <Space orientation="vertical" size={12} style={{ width: '100%' }}>
        <Input placeholder="Delivery receipt / supplier invoice no." value={reference} onChange={(e) => setReference(e.target.value)} maxLength={100} />
        <Table rowKey="id" size="small" pagination={false} dataSource={open} columns={[
          { title: 'Product', key: 'p', render: (_, l) => `${l.product.sku} · ${l.product.name}` },
          { title: 'Still open', key: 'o', width: 110, align: 'right', render: (_, l) => formatQty(l.quantity - l.received_quantity, l.product.unit) },
          {
            title: 'Received now', key: 'q', width: 140,
            render: (_, l) => <InputNumber min={0} max={l.quantity - l.received_quantity} precision={3} style={{ width: '100%' }}
              value={rows[l.id]?.quantity} onChange={(q) => set(l.id, { quantity: q || 0 })} />,
          },
          { title: 'Unit cost', key: 'c', width: 150, render: (_, l) => <MoneyInput value={rows[l.id]?.unit_cost} onChange={(c) => set(l.id, { unit_cost: c ?? 0 })} /> },
          ...(open.some((l) => l.product.tracking && l.product.tracking !== 'none') ? [{
            title: 'Lot / serials', key: 't', width: 260,
            render: (_, l) => (l.product.tracking === 'batch' ? (
              <Space.Compact block>
                <Input placeholder="Lot no." maxLength={50} value={rows[l.id]?.lot_no} onChange={(e) => set(l.id, { lot_no: e.target.value })} />
                <DatePicker placeholder="Expiry" value={rows[l.id]?.expiry_date} onChange={(d) => set(l.id, { expiry_date: d })} />
              </Space.Compact>
            ) : l.product.tracking === 'serial' ? (
              <Select mode="tags" open={false} tokenSeparators={[',', ' ']} style={{ width: '100%' }} placeholder="Scan serials"
                value={rows[l.id]?.serials ?? []} onChange={(v) => set(l.id, { serials: v })} />
            ) : '—'),
          }] : []),
        ]} />
      </Space>
    </Modal>
  );
};

export default ReceiveModal;
