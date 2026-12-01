// src/pages/register/PaymentModal.jsx
//
// Take payment for the sale: one or more tenders (split payments), quick cash buttons (exact, then
// the next round notes), a reference number for card / e-wallet (approval code, GCash / Maya ref).
// Only cash may go over what is owed (the excess is the change); card and e-wallet are capped at
// the balance. Once paid in full, `onSubmit(tenders)` saves the sale (POST /sales) and resolves with
// it: the done screen shows the invoice number and the change. If saving fails the tenders stay, the
// error shows, and "Try again" resends the same sale (its client_id is kept, so it is never stored
// twice). Mounted only while open, so every sale starts with no tenders.

import { useMemo, useRef, useState } from 'react';
import { Alert, Button, Input, InputNumber, Modal, Segmented, Spin } from 'antd';
import { CheckCircleFilled, CreditCardOutlined, DeleteOutlined, MobileOutlined, WalletOutlined } from '@ant-design/icons';
import { CURRENCY_SYMBOL, MINOR_DIGITS, formatMoney, toMajor, toMinor } from '../../utils/money';

const METHODS = [
  { value: 'cash', label: 'Cash', icon: <WalletOutlined /> },
  { value: 'card', label: 'Card', icon: <CreditCardOutlined /> },
  { value: 'ewallet', label: 'E-wallet', icon: <MobileOutlined /> },
];
const methodLabel = (value) => METHODS.find((m) => m.value === value)?.label ?? value;

// exact, then the next amounts a customer is likely to hand over (round notes)
const NOTE_STEPS = [1, 5, 10, 20, 50, 100, 200, 500, 1000];
const quickCash = (dueMinor) => {
  const due = toMajor(dueMinor);
  const out = [dueMinor];
  NOTE_STEPS.forEach((step) => {
    const next = toMinor(Math.ceil(due / step) * step);
    if (next > dueMinor && !out.includes(next)) out.push(next);
  });
  return out.slice(0, 5);
};

const PaymentModal = ({ total, onClose, onSubmit, onDone }) => {
  const [tenders, setTenders] = useState([]);
  const [method, setMethod] = useState('cash');
  const [amount, setAmount] = useState(() => toMajor(total));
  const [reference, setReference] = useState('');
  const [phase, setPhase] = useState('entry');   // entry | saving | failed | done
  const [error, setError] = useState(null);
  const [sale, setSale] = useState(null);
  const inputRef = useRef(null);

  const paid = tenders.reduce((sum, t) => sum + t.amount, 0);
  const balance = Math.max(0, total - paid);
  const change = Math.max(0, paid - total);
  const quick = useMemo(() => quickCash(balance), [balance]);

  const save = async (list) => {
    setPhase('saving');
    setError(null);
    try {
      setSale(await onSubmit(list));
      setPhase('done');
    } catch (err) {
      setError(err);
      setPhase('failed');
    }
  };

  const addTender = (minor, how = method) => {
    if (!minor || minor <= 0 || balance <= 0) return;
    const capped = how === 'cash' ? minor : Math.min(minor, balance);
    const list = [...tenders, { key: tenders.length + 1, method: how, amount: capped, reference: how === 'cash' ? null : reference.trim() || null }];
    const nextPaid = paid + capped;
    setTenders(list);
    setReference('');
    setAmount(toMajor(Math.max(0, total - nextPaid)));
    if (nextPaid >= total) save(list);
    else inputRef.current?.focus();
  };

  const removeTender = (key) => {
    const list = tenders.filter((t) => t.key !== key);
    setTenders(list);
    setPhase('entry');
    setAmount(toMajor(Math.max(0, total - list.reduce((s, t) => s + t.amount, 0))));
  };

  const errorText = error?.response?.data?.message
    ?? (error?.response ? 'The sale could not be saved.' : 'No connection to the server: the sale is not saved yet.');

  if (phase === 'done') {
    return (
      <Modal open centered width={560} keyboard={false} title={null} onCancel={onDone} footer={null} className="pay-modal">
        <div className="pay-done">
          <CheckCircleFilled className="pay-done__icon" />
          <div className="pay-done__label">{change > 0 ? 'Change due' : 'Paid in full'}</div>
          <div className="pay-done__amount money">{formatMoney(sale?.change_amount ?? change)}</div>
          <div className="pay-done__invoice">Sales invoice <strong className="money">{sale?.display_number}</strong></div>
          <div className="pay-done__meta">
            {tenders.map((t) => `${methodLabel(t.method)} ${formatMoney(t.amount)}`).join(' · ')}
          </div>
          <Button type="primary" size="large" block autoFocus onClick={onDone} className="pay-done__next">
            New sale
          </Button>
        </div>
      </Modal>
    );
  }

  const busy = phase === 'saving';

  return (
    <Modal open centered width={560} keyboard={false} title="Take payment" closable={!busy}
      onCancel={busy ? undefined : onClose} footer={null} className="pay-modal">
      <Spin spinning={busy} description="Saving the sale…">
        <div className="pay-due">
          <div>
            <span>Total</span>
            <strong className="money">{formatMoney(total)}</strong>
          </div>
          <div className={paid ? 'is-active' : ''}>
            <span>Balance due</span>
            <strong className="money">{formatMoney(balance)}</strong>
          </div>
        </div>

        {phase === 'failed' && (
          <Alert type="error" showIcon className="pay-error" title={errorText}
            action={<Button size="small" type="primary" onClick={() => save(tenders)}>Try again</Button>} />
        )}

        {balance > 0 && (
          <>
            <Segmented block size="large" value={method} onChange={setMethod} className="pay-methods"
              options={METHODS.map((m) => ({ value: m.value, label: <span className="pay-method">{m.icon}{m.label}</span> }))} />

            {method === 'cash' ? (
              <div className="pay-quick">
                {quick.map((value, i) => (
                  <Button key={value} size="large" onClick={() => addTender(value, 'cash')}>
                    {i === 0 ? 'Exact' : formatMoney(value)}
                  </Button>
                ))}
              </div>
            ) : (
              <Input size="large" className="pay-reference" value={reference} onChange={(e) => setReference(e.target.value)} maxLength={100}
                placeholder={method === 'card' ? 'Approval code (optional)' : 'Reference no. (optional)'} aria-label="Reference number" />
            )}

            <div className="pay-entry">
              <InputNumber ref={inputRef} size="large" autoFocus min={0} precision={MINOR_DIGITS} prefix={CURRENCY_SYMBOL}
                value={amount} onChange={setAmount} style={{ flex: 1 }} className="money"
                onPressEnter={() => addTender(toMinor(amount))} aria-label="Amount tendered" />
              <Button type="primary" size="large" onClick={() => addTender(toMinor(amount))} disabled={!amount}>
                Add {methodLabel(method)}
              </Button>
            </div>
          </>
        )}

        {tenders.length > 0 && (
          <ul className="pay-tenders">
            {tenders.map((t) => (
              <li key={t.key}>
                <span>{methodLabel(t.method)}{t.reference ? <small> · {t.reference}</small> : null}</span>
                <span className="money">{formatMoney(t.amount)}</span>
                <Button type="text" size="small" icon={<DeleteOutlined />} aria-label="Remove payment" disabled={busy}
                  onClick={() => removeTender(t.key)} />
              </li>
            ))}
          </ul>
        )}
      </Spin>
    </Modal>
  );
};

export default PaymentModal;
