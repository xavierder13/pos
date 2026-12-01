// src/pages/register/DiscountModal.jsx — a % discount on the whole sale. Above the store's limit
// (Settings → Store: max_discount_bp) a user with sale-discount-override applies it, or a supervisor types
// their POS PIN (kept with the ticket and checked by the server when the sale completes: ManagerOverride).

import { useState } from 'react';
import { Alert, Button, Input, InputNumber, Modal } from 'antd';

const PRESETS = [5, 10, 15, 20, 25, 50];

const DiscountModal = ({ current, maxPct, canOverride, statutory, onApply, onClose }) => {
  const [pct, setPct] = useState(current || null);
  const [pin, setPin] = useState('');
  const needsPin = pct > maxPct && !canOverride;
  const over = needsPin && !/^\d{4,8}$/.test(pin);
  const apply = (value) => onApply(value, needsPin ? pin : null);

  return (
    <Modal open centered width={420} keyboard={false} title="Discount on this sale" onCancel={onClose}
      footer={[
        current > 0 && <Button key="remove" danger onClick={() => onApply(0, null)}>Remove discount</Button>,
        <Button key="cancel" onClick={onClose}>Cancel</Button>,
        <Button key="apply" type="primary" disabled={!pct || over} onClick={() => apply(pct)}>Apply</Button>,
      ]}>
      {statutory && <Alert type="info" showIcon style={{ marginBottom: 12 }} title="Senior / PWD items get their statutory discount instead: this % applies to the other items." />}
      <div className="disc-presets">
        {PRESETS.map((p) => (
          <Button key={p} size="large" type={pct === p ? 'primary' : 'default'} onClick={() => setPct(p)}>{p}%</Button>
        ))}
      </div>
      <InputNumber size="large" min={0} max={100} precision={2} suffix="%" value={pct} onChange={setPct} 
        placeholder="Other %" style={{ width: '100%' }} onPressEnter={() => pct && !over && apply(pct)} aria-label="Discount percent" />
      {needsPin && (
        <>
          <Alert type="warning" showIcon style={{ marginTop: 12 }} title={`Above ${maxPct}% needs a supervisor: their POS PIN.`} />
          <Input.Password size="large" style={{ marginTop: 8 }} placeholder="Supervisor PIN" inputMode="numeric" maxLength={8} autoComplete="off"
            value={pin} onChange={(e) => setPin(e.target.value.replace(/\D/g, ''))} onPressEnter={() => pct && !over && apply(pct)} />
        </>
      )}
    </Modal>
  );
};

export default DiscountModal;
