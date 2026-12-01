// src/pages/register/PaymentModal.jsx
//
// Take payment and complete the sale on the server. Tenders: cash (may exceed the balance → change),
// card / e-wallet (capped at the balance, optional reference no.), loyalty points (whole points, capped by
// the customer's balance). "Complete sale" sends the ticket (POST /sales) with an id made once per
// dialog, so a retry after a dropped connection can't charge twice. On success it shows the change and
// the invoice number, with Print receipt / New sale. Without a connection the cashier can save the sale
// offline (onOffline → the outbox sends it later, same id); its invoice prints once it is sent.
// Mounted only while open.

import { useMemo, useRef, useState } from 'react';
import { Alert, App, Button, Input, InputNumber, Modal, Segmented } from 'antd';
import {
  CheckCircleFilled, CreditCardOutlined, DeleteOutlined, GiftOutlined, MobileOutlined, PrinterOutlined, WalletOutlined,
} from '@ant-design/icons';
import { CURRENCY_SYMBOL, MINOR_DIGITS, formatMoney, toMajor, toMinor } from '../../utils/money';
import { ulid } from '../../utils/ulid';
import saleApi, { EWALLET_PROVIDERS, METHOD_LABELS, paymentLabel } from '../../services/sales/saleApi';
import handleApiError from '../../utils/handleApiError';

const ICONS = { cash: <WalletOutlined />, card: <CreditCardOutlined />, ewallet: <MobileOutlined />, points: <GiftOutlined /> };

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

const PaymentModal = ({ total, buildPayload, settings, customer, onClose, onCompleted, onOffline, onPrint, onNewSale }) => {
  const { message } = App.useApp();
  const saleId = useRef(ulid()).current;
  const [tenders, setTenders] = useState([]);
  const [method, setMethod] = useState('cash');
  const [amount, setAmount] = useState(() => toMajor(total));
  const [reference, setReference] = useState('');
  const [provider, setProvider] = useState('gcash');   // e-wallet: which wallet
  const [sending, setSending] = useState(false);
  const [error, setError] = useState(null);
  const [offline, setOffline] = useState(false);   // the last try never reached the server
  const [sale, setSale] = useState(null);
  const inputRef = useRef(null);

  const pointsOn = !!(settings?.loyalty_enabled && customer);
  const methods = ['cash', 'card', 'ewallet', ...(pointsOn ? ['points'] : [])];
  const paid = tenders.reduce((sum, t) => sum + t.amount, 0);
  const balance = Math.max(0, total - paid);
  const change = Math.max(0, paid - total);
  const quick = useMemo(() => quickCash(balance), [balance]);
  const pointsUsed = tenders.filter((t) => t.method === 'points').reduce((s, t) => s + t.amount / settings.point_value, 0);
  const pointsLeft = pointsOn ? customer.points - pointsUsed : 0;
  const maxPoints = pointsOn ? Math.min(pointsLeft, Math.floor(balance / settings.point_value)) : 0;

  const addTender = (minor, how = method) => {
    if (!minor || minor <= 0 || balance <= 0) return;
    let value = how === 'cash' ? minor : Math.min(minor, balance);
    if (how === 'points') value = Math.min(Math.floor(value / settings.point_value), maxPoints) * settings.point_value;
    if (!value) return;
    const next = paid + value;
    if (how === 'ewallet' && !reference.trim()) return;   // the wallet's reference number is required
    setTenders((list) => [...list, { key: `${Date.now()}-${list.length}`, method: how, provider: how === 'ewallet' ? provider : null, amount: value, reference: reference.trim() || null }]);
    setReference('');
    setAmount(toMajor(Math.max(0, total - next)));
    inputRef.current?.focus();
  };

  const removeTender = (key) => {
    const list = tenders.filter((t) => t.key !== key);
    setTenders(list);
    setAmount(toMajor(Math.max(0, total - list.reduce((s, t) => s + t.amount, 0))));
  };

  const payload = () => buildPayload({
    id: saleId,
    payments: tenders.map((t) => ({ method: t.method, provider: t.provider ?? undefined, amount: t.amount, reference: t.reference })),
  });

  const saveOffline = async () => {
    setSending(true);
    try {
      await onOffline(payload(), { total, change, items: tenders.length });
      setSale({ offline: true, change_amount: change, total });
      onCompleted(null);
    } catch (e) {
      setError(`Couldn't save on this device: ${e.message}`);
    } finally {
      setSending(false);
    }
  };

  const complete = async () => {
    setSending(true);
    setError(null);
    setOffline(false);
    try {
      const { data } = await saleApi.complete(payload());
      setSale(data.data);
      onCompleted(data.data);
    } catch (e) {
      if (!e.response) { setOffline(true); setError('No connection to the server. Try again, or save the sale on this device: it is sent by itself when the connection is back (never twice).'); }
      else if (e.response.status === 422 || e.response.status === 403) setError(e.response.data?.message ?? 'The sale was refused.');
      else handleApiError(e, message);
    } finally {
      setSending(false);
    }
  };

  const enterAmount = () => addTender(method === 'points' ? Math.round(amount || 0) * settings.point_value : toMinor(amount));

  if (sale?.offline) {
    return (
      <Modal open centered width={520} keyboard={false} footer={null} closable={false} className="pay-modal">
        <div className="pay-done">
          <CheckCircleFilled className="pay-done__icon" />
          <div className="pay-done__label">{sale.change_amount > 0 ? 'Change due' : 'Paid in full'} · saved offline</div>
          <div className="pay-done__amount money">{formatMoney(sale.change_amount)}</div>
          <div className="pay-done__meta">The sale is sent when the connection is back; its invoice can be printed then (⋮ → Reprint).</div>
          <Button type="primary" size="large" block autoFocus onClick={onNewSale}>New sale</Button>
        </div>
      </Modal>
    );
  }

  if (sale) {
    return (
      <Modal open centered width={520} keyboard={false} footer={null} closable={false} className="pay-modal">
        <div className="pay-done">
          <CheckCircleFilled className="pay-done__icon" />
          <div className="pay-done__label">{sale.change_amount > 0 ? 'Change due' : 'Paid in full'}</div>
          <div className="pay-done__amount money">{formatMoney(sale.change_amount)}</div>
          <div className="pay-done__meta">
            Invoice <strong>{sale.number}</strong> · {sale.payments.map((p) => `${paymentLabel(p)} ${formatMoney(p.method === 'cash' ? p.tendered : p.amount)}`).join(' · ')}
            {sale.points_earned > 0 && <> · +{sale.points_earned} points</>}
          </div>
          <div className="pay-done__actions">
            <Button size="large" icon={<PrinterOutlined />} onClick={() => onPrint(sale)}>Print receipt</Button>
            <Button type="primary" size="large" autoFocus onClick={onNewSale}>New sale</Button>
          </div>
        </div>
      </Modal>
    );
  }

  return (
    <Modal open centered width={580} keyboard={false} title="Take payment" onCancel={sending ? undefined : onClose} footer={null} className="pay-modal">
      <div className="pay-due">
        <div><span>Total</span><strong className="money">{formatMoney(total)}</strong></div>
        <div className={paid ? 'is-active' : ''}>
          <span>{change > 0 ? 'Change' : 'Balance due'}</span>
          <strong className="money">{formatMoney(change > 0 ? change : balance)}</strong>
        </div>
      </div>

      {balance > 0 && (
        <>
          <Segmented block size="large" value={method} onChange={(m) => { setMethod(m); setAmount(m === 'points' ? maxPoints : toMajor(balance)); }}
            className="pay-methods"
            options={methods.map((m) => ({ value: m, label: <span className="pay-method">{ICONS[m]}{METHOD_LABELS[m]}</span> }))} />

          {method === 'cash' && (
            <div className="pay-quick">
              {quick.map((value, i) => (
                <Button key={value} size="large" onClick={() => addTender(value, 'cash')}>{i === 0 ? 'Exact' : formatMoney(value)}</Button>
              ))}
            </div>
          )}
          {method === 'ewallet' && (
            <div className="pay-wallet">
              <Segmented block value={provider} onChange={setProvider} options={Object.entries(EWALLET_PROVIDERS).map(([value, label]) => ({ value, label }))} />
              {settings?.ewallet_qr && (
                <div className="pay-wallet__qr">
                  <img src={settings.ewallet_qr} alt="Scan to pay" />
                  <span>{settings.ewallet_qr_label || 'Scan to pay'}</span>
                </div>
              )}
            </div>
          )}
          {method === 'points' && (
            <Alert type="info" showIcon style={{ marginBottom: 12 }}
              title={`${customer.name} has ${pointsLeft} points · 1 point = ${formatMoney(settings.point_value)} · up to ${maxPoints} usable`} />
          )}

          <div className="pay-entry">
            {method === 'points' ? (
              <InputNumber ref={inputRef} size="large" autoFocus min={0} max={maxPoints} precision={0} suffix="points"
                value={amount} onChange={setAmount} style={{ flex: 1 }} onPressEnter={enterAmount} aria-label="Points to use" />
            ) : (
              <InputNumber ref={inputRef} size="large" autoFocus min={0} precision={MINOR_DIGITS} prefix={CURRENCY_SYMBOL}
                value={amount} onChange={setAmount} style={{ flex: 1 }} className="money" onPressEnter={enterAmount} aria-label="Amount tendered" />
            )}
            {(method === 'card' || method === 'ewallet') && (
              <Input size="large" placeholder={method === 'card' ? 'Approval code' : 'Reference no. (required)'} value={reference}
                status={method === 'ewallet' && !reference.trim() ? 'warning' : undefined}
                onChange={(e) => setReference(e.target.value)} maxLength={100} style={{ width: 170 }} onPressEnter={enterAmount} />
            )}
            <Button type="primary" size="large" onClick={enterAmount} disabled={!amount || (method === 'ewallet' && !reference.trim())}>
              Add {method === 'ewallet' ? EWALLET_PROVIDERS[provider] : METHOD_LABELS[method]}
            </Button>
          </div>
        </>
      )}

      {tenders.length > 0 && (
        <ul className="pay-tenders">
          {tenders.map((t) => (
            <li key={t.key}>
              <span>{paymentLabel(t)}{t.reference ? ` · ${t.reference}` : ''}{t.method === 'points' ? ` · ${t.amount / settings.point_value} pts` : ''}</span>
              <span className="money">{formatMoney(t.amount)}</span>
              <Button type="text" size="small" icon={<DeleteOutlined />} aria-label="Remove payment" disabled={sending} onClick={() => removeTender(t.key)} />
            </li>
          ))}
        </ul>
      )}

      {error && <Alert type="error" showIcon title={error} style={{ marginTop: 12 }} />}

      <Button type="primary" size="large" block className="pay-complete" disabled={balance > 0} loading={sending} onClick={complete}>
        {balance > 0 ? `Balance due ${formatMoney(balance)}` : offline ? 'Try again' : 'Complete sale'}
      </Button>
      {offline && onOffline && <Button size="large" block style={{ marginTop: 8 }} disabled={sending} onClick={saveOffline}>Save offline</Button>}
    </Modal>
  );
};

export default PaymentModal;
