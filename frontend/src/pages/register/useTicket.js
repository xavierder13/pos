// src/pages/register/useTicket.js
//
// The sale on the register screen: lines, a sale-level % discount, the customer, a senior / PWD
// discount (type + ID + name), and the totals. Amounts come from utils/saleMath.js → computeSale,
// the same algorithm the backend uses to price the sale for real (so the screen and the invoice can't
// disagree). Money is integer centavos; quantities may be decimals (weighed items).
// Held tickets live on the server (registerApi.hold) — this hook only swaps tickets in and out.
// A line is a product + its chosen modifiers (`key`); the same product with other options is another line,
// and the line price is the product price + the options' prices (the server prices it the same way). A selling unit
// (pack, box: `unitId`) is another line too, priced at the unit's price; `unit` is what the receipt says.

import { useMemo, useReducer } from 'react';
import { computeSale } from '../../utils/saleMath';

export const emptySale = () => ({ lines: [], discountPct: 0, overridePin: null, customer: null, statutory: null, note: '' });

const round3 = (n) => Math.round(n * 1000) / 1000;

export const lineKey = (productId, modifiers = [], unitId = null) => [unitId ? `${productId}u${unitId}` : productId, ...modifiers.map((m) => m.id).sort((a, b) => a - b)].join(':');

const reducer = (state, action) => {
  const { sale } = state;
  switch (action.type) {
    case 'serial': {   // a serial-numbered unit: its line's quantity is the number of serials
      const { product, serial } = action;
      const key = lineKey(product.id);
      const found = sale.lines.find((l) => l.key === key);
      const lines = found
        ? sale.lines.map((l) => (l.key === key ? { ...l, serials: [...l.serials, serial], qty: l.serials.length + 1 } : l))
        : [...sale.lines, {
          key, id: product.id, sku: product.sku, name: product.name, unit: product.unit, modifiers: [], serials: [serial], price: product.price,
          taxClass: product.tax_class ?? 'vatable', scPwdEligible: !!product.sc_pwd_eligible, qty: 1,
        }];
      return { ...state, sale: { ...sale, lines }, lastAddedId: key };
    }
    case 'add': {
      const { product, qty = 1, modifiers = [] } = action;
      const key = lineKey(product.id, modifiers, product.unit_id);
      const found = sale.lines.find((l) => l.key === key);
      const lines = found
        ? sale.lines.map((l) => (l.key === key ? { ...l, qty: round3(l.qty + qty) } : l))
        : [...sale.lines, {
          key, id: product.id, unitId: product.unit_id ?? null, sku: product.sku, name: product.name, unit: product.unit, modifiers,
          price: product.price + modifiers.reduce((s, m) => s + m.price, 0),
          taxClass: product.tax_class ?? 'vatable', scPwdEligible: !!product.sc_pwd_eligible, qty,
        }];
      return { ...state, sale: { ...sale, lines }, lastAddedId: key };
    }
    case 'qty': {
      const lines = sale.lines
        .map((l) => (l.key === action.key ? { ...l, qty: Math.max(0, round3(action.qty)) } : l))
        .filter((l) => l.qty > 0);
      return { ...state, sale: { ...sale, lines } };
    }
    case 'remove':
      return { ...state, sale: { ...sale, lines: sale.lines.filter((l) => l.key !== action.key) } };
    case 'discount':
      return { ...state, sale: { ...sale, discountPct: Math.min(100, Math.max(0, action.pct)), overridePin: action.pin ?? null } };
    case 'customer':
      return { ...state, sale: { ...sale, customer: action.customer } };
    case 'statutory':
      return { ...state, sale: { ...sale, statutory: action.statutory } };
    case 'load':
      return {
        ...state,
        sale: { ...emptySale(), ...action.sale, lines: (action.sale.lines ?? []).map((l) => ({ modifiers: [], ...l, key: l.key ?? lineKey(l.id, l.modifiers, l.unitId) })) },
        lastAddedId: null,
      };
    case 'clear':
      return { ...state, sale: emptySale(), lastAddedId: null };
    default:
      return state;
  }
};

const ZERO = { subtotal: 0, discount: 0, statutory: 0, vatExemption: 0, tax: 0, vatableSales: 0, exemptSales: 0, zeroRatedSales: 0, total: 0 };

export const ticketTotals = (sale, settings) => (settings
  ? computeSale(sale.lines, sale.discountPct, sale.statutory, settings).totals
  : ZERO);

const useTicket = (settings) => {
  const [state, dispatch] = useReducer(reducer, { sale: emptySale(), lastAddedId: null });
  const totals = useMemo(() => ({
    ...ticketTotals(state.sale, settings),
    items: state.sale.lines.reduce((sum, l) => sum + l.qty, 0),
  }), [state.sale, settings]);

  const actions = useMemo(() => ({
    add: (product, qty, modifiers) => dispatch({ type: 'add', product, qty, modifiers }),
    addSerial: (product, serial) => dispatch({ type: 'serial', product, serial }),
    setQty: (key, qty) => dispatch({ type: 'qty', key, qty }),
    remove: (key) => dispatch({ type: 'remove', key }),
    setDiscount: (pct, pin) => dispatch({ type: 'discount', pct, pin }),   // pin: a supervisor's, for a discount over the limit
    setCustomer: (customer) => dispatch({ type: 'customer', customer }),
    setStatutory: (statutory) => dispatch({ type: 'statutory', statutory }),
    load: (sale) => dispatch({ type: 'load', sale }),
    clear: () => dispatch({ type: 'clear' }),
  }), []);

  return { sale: state.sale, lastAddedId: state.lastAddedId, totals, ...actions };
};

export default useTicket;
