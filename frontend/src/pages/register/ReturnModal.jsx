// src/pages/register/ReturnModal.jsx — a return against a past sale (sale-return): find the invoice by
// number (or scan it), choose what comes back and how many, whether it goes back on the shelf, and how
// the money is refunded. The server refunds each line's share of what was paid (never more) and prints
// as a return slip. Needs an open shift (the refund leaves the drawer). A cashier without sale-return
// asks a supervisor to type their POS PIN (checked by the server: ManagerOverride).

import { useRef, useState } from 'react';
import { Alert, App, Button, Checkbox, Input, InputNumber, Modal, Segmented, Select, Table, Tag } from 'antd';
import { SearchOutlined } from '@ant-design/icons';
import saleApi, { METHOD_LABELS } from '../../services/sales/saleApi';
import handleApiError from '../../utils/handleApiError';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import { ulid } from '../../utils/ulid';

const ReturnModal = ({ terminalId, needsPin, onDone, onClose }) => {
  const { message } = App.useApp();
  const returnId = useRef(ulid()).current;
  const [number, setNumber] = useState('');
  const [sale, setSale] = useState(null);
  const [picked, setPicked] = useState({});   // line id → { qty, restock }
  const [method, setMethod] = useState('cash');
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [pin, setPin] = useState('');

  const find = async () => {
    if (!number.trim()) return;
    setBusy(true);
    try {
      const { data } = await saleApi.lookup(number.trim());
      setSale(data.data);
      setPicked({});
    } catch (error) {
      if (error.response?.status === 404) message.warning('No sale with that number.');
      else handleApiError(error, message);
    } finally {
      setBusy(false);
    }
  };

  const left = (l) => Math.round((l.quantity - l.returned_quantity) * 1000) / 1000;
  const estimate = sale ? sale.lines.reduce((s, l) => (picked[l.id]?.qty ? s + Math.round((l.net_total * picked[l.id].qty) / l.quantity) : s), 0) : 0;
  const lines = Object.entries(picked).filter(([, p]) => p.qty > 0);
  const refusal = !sale ? null
    : sale.type === 'return' ? 'That is a return slip, not a sale.'
      : sale.status === 'voided' ? 'That sale was voided.'
        : sale.lines.every((l) => left(l) <= 0) ? 'Everything on that sale was already returned.' : null;

  const submit = async () => {
    setBusy(true);
    try {
      const { data } = await saleApi.createReturn(sale.id, {
        id: returnId, terminal_id: terminalId, reason: reason.trim(), refund_method: method, override_pin: needsPin ? pin : undefined,
        lines: lines.map(([id, p]) => ({ sale_line_id: Number(id), quantity: p.qty, restock: p.restock, serials: p.serials })),
      });
      message.success(data.message);
      onDone(data.data);
    } catch (error) {
      handleApiError(error, message);
    } finally {
      setBusy(false);
    }
  };

  const columns = [
    { title: 'Item', key: 'name', render: (_, l) => <>{l.name}<div className="muted-sm">{formatMoney(l.net_total)} for {formatQty(l.quantity, l.unit)}</div></> },
    { title: 'Can return', key: 'left', width: 100, align: 'right', render: (_, l) => formatQty(left(l), l.unit) },
    {
      title: 'Return', key: 'qty', width: 180,
      render: (_, l) => (l.serials?.length ? (
        <Select mode="multiple" style={{ width: '100%' }} placeholder="Which units" disabled={left(l) <= 0}
          options={l.serials.map((s) => ({ value: s, label: s }))} value={picked[l.id]?.serials ?? []}
          onChange={(v) => setPicked((p) => ({ ...p, [l.id]: { restock: p[l.id]?.restock ?? true, serials: v, qty: v.length } }))} />
      ) : (
        <InputNumber min={0} max={left(l)} precision={l.unit === 'pc' ? 0 : 3} disabled={left(l) <= 0} style={{ width: '100%' }}
          value={picked[l.id]?.qty} onChange={(q) => setPicked((p) => ({ ...p, [l.id]: { restock: p[l.id]?.restock ?? true, qty: q || 0 } }))} />
      )),
    },
    {
      title: 'Restock', key: 'restock', width: 80, align: 'center',
      render: (_, l) => <Checkbox disabled={!picked[l.id]?.qty} checked={picked[l.id]?.restock ?? true}
        onChange={(e) => setPicked((p) => ({ ...p, [l.id]: { ...p[l.id], restock: e.target.checked } }))} />,
    },
  ];

  return (
    <Modal open centered width={720} keyboard={false} title="Return / refund" onCancel={busy ? undefined : onClose}
      footer={sale && !refusal ? [
        <Button key="c" onClick={onClose}>Cancel</Button>,
        <Button key="ok" type="primary" danger loading={busy} disabled={!lines.length || !reason.trim() || (needsPin && !/^\d{4,8}$/.test(pin))} onClick={submit}>
          Refund ≈ {formatMoney(estimate)}
        </Button>,
      ] : [<Button key="c" onClick={onClose}>Close</Button>]}>
      <Input.Search size="large" autoFocus enterButton={<><SearchOutlined /> Find</>} loading={busy && !sale}
        placeholder="Invoice number, e.g. MAIN01-00000012" value={number} onChange={(e) => setNumber(e.target.value)} onSearch={find} />
      {sale && (
        <div style={{ marginTop: 16 }}>
          <p>
            <strong>{sale.number}</strong> · {new Date(sale.completed_at).toLocaleString()} · <span className="money">{formatMoney(sale.total)}</span>
            {sale.statutory_type && <Tag color="purple" style={{ marginLeft: 8 }}>{sale.statutory_type === 'senior' ? 'Senior' : 'PWD'}</Tag>}
            {sale.customer && <> · {sale.customer.name}</>}
            {' · paid '}{sale.payments.map((p) => METHOD_LABELS[p.method]).join(' + ')}
          </p>
          {refusal ? <Alert type="warning" showIcon title={refusal} /> : (
            <>
              <Table rowKey="id" size="small" columns={columns} dataSource={sale.lines} pagination={false} />
              <div className="ret-foot">
                <Segmented value={method} onChange={setMethod} options={['cash', 'card', 'ewallet'].map((m) => ({ value: m, label: `Refund ${METHOD_LABELS[m]}` }))} />
                <Input placeholder="Reason (required)" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} />
              </div>
              {needsPin && (
                <Input.Password style={{ marginTop: 10 }} placeholder="Supervisor PIN (returns need approval)" inputMode="numeric" maxLength={8}
                  autoComplete="off" value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} />
              )}
            </>
          )}
        </div>
      )}
    </Modal>
  );
};

export default ReturnModal;
