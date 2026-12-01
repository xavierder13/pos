// src/pages/register/OptionsModal.jsx — what the customer chose for a product before it goes on the sale:
// first the variant (when the product groups variants: Small / Medium / Large), then each modifier group
// of the chosen product (required ones must be picked; at most max_select, 0 = no limit). The running price
// shows the product price + the options; the server prices the line the same way.

import { useMemo, useState } from 'react';
import { Alert, Button, Modal, Tag } from 'antd';
import { formatMoney } from '../../utils/money';

const OptionsModal = ({ product, variants, groupsOf, onAdd, onClose }) => {
  const [chosen, setChosen] = useState(variants.length ? null : product);
  const [picked, setPicked] = useState({});   // group id → [modifier]
  const groups = useMemo(() => (chosen ? groupsOf(chosen) : []), [chosen, groupsOf]);
  const extras = Object.values(picked).flat();
  const missing = groups.filter((g) => (picked[g.id]?.length ?? 0) < g.min_select);

  const toggle = (g, m) => setPicked((p) => {
    const cur = p[g.id] ?? [];
    if (cur.some((x) => x.id === m.id)) return { ...p, [g.id]: cur.filter((x) => x.id !== m.id) };
    if (g.max_select === 1) return { ...p, [g.id]: [m] };
    if (g.max_select > 0 && cur.length >= g.max_select) return p;
    return { ...p, [g.id]: [...cur, m] };
  });

  const add = (target = chosen) => onAdd(target, extras.map((m) => ({ id: m.id, name: m.name, price: m.price, group: m.group })));

  const pickVariant = (v) => {
    if (!groupsOf(v).length) { add(v); return; }
    setChosen(v);
  };

  return (
    <Modal open centered width={620} keyboard={false} onCancel={onClose} title={chosen ? chosen.name : `${product.name}: which one?`}
      footer={chosen ? [
        variants.length > 0 && <Button key="back" onClick={() => { setChosen(null); setPicked({}); }}>Back</Button>,
        <Button key="add" type="primary" size="large" disabled={missing.length > 0} onClick={() => add()}>
          Add · {formatMoney(chosen.price + extras.reduce((s, m) => s + m.price, 0))}
        </Button>,
      ] : null}>
      {!chosen && (
        <div className="opt-grid">
          {variants.map((v) => (
            <button key={v.id} type="button" className="opt-tile" onClick={() => pickVariant(v)}>
              <strong>{v.variant_name ?? v.name}</strong><span className="money">{formatMoney(v.price)}</span>
            </button>
          ))}
        </div>
      )}
      {chosen && groups.map((g) => (
        <div key={g.id} className="opt-group">
          <div className="opt-group__head">
            <strong>{g.name}</strong>
            {g.min_select > 0 ? <Tag color="volcano">Required</Tag> : <Tag>Optional</Tag>}
            <span className="muted-sm">{g.max_select === 1 ? 'choose one' : g.max_select ? `up to ${g.max_select}` : 'any'}</span>
          </div>
          <div className="opt-grid">
            {g.modifiers.map((m) => {
              const on = (picked[g.id] ?? []).some((x) => x.id === m.id);
              return (
                <button key={m.id} type="button" className={`opt-tile${on ? ' is-on' : ''}`} onClick={() => toggle(g, { ...m, group: g.name })}>
                  <strong>{m.name}</strong><span className="money">{m.price ? `+${formatMoney(m.price)}` : 'free'}</span>
                </button>
              );
            })}
          </div>
        </div>
      ))}
      {chosen && missing.length > 0 && <Alert type="info" showIcon title={`Choose ${missing.map((g) => g.name).join(', ')}.`} />}
    </Modal>
  );
};

export default OptionsModal;
