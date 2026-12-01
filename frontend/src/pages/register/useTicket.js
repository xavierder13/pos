// src/pages/register/useTicket.js
//
// The sale on the register screen: lines, either a manual % discount or a statutory (senior citizen /
// PWD) discount with the holder's name and ID, held (parked) sales in memory, and the totals.
// Totals come from saleMath.js → computeSale, the register's copy of the backend SaleCalculator, so
// the screen shows exactly what the invoice will say (integer centavos, rounded once per sale).
// The breakdown matches a PH invoice: VATable sales (net of VAT), VAT, VAT-exempt and zero-rated sales.
//
// pricing = { vatRateBp, statutoryTypes: [{ type, label, rate_bp, vat_exempt }] } (from GET /register/catalog)

import { useCallback, useMemo, useReducer } from 'react';
import { computeSale } from './saleMath';

const emptySale = () => ({ lines: [], discountPct: 0, statutory: null, note: '' });

const initial = { sale: emptySale(), held: [] };

const reducer = (state, action) => {
  const { sale } = state;
  switch (action.type) {
    case 'add': {
      const { product, qty = 1 } = action;
      const found = sale.lines.find((l) => l.id === product.id);
      const lines = found
        ? sale.lines.map((l) => (l.id === product.id ? { ...l, qty: l.qty + qty } : l))
        : [...sale.lines, {
          id: product.id, sku: product.sku, name: product.name, price: product.price,
          taxClass: product.tax_class ?? 'vatable', eligible: !!product.sc_pwd_eligible, qty,
        }];
      return { ...state, sale: { ...sale, lines }, lastAddedId: product.id };
    }
    case 'qty': {
      const lines = sale.lines
        .map((l) => (l.id === action.id ? { ...l, qty: Math.max(0, action.qty) } : l))
        .filter((l) => l.qty > 0);
      return { ...state, sale: { ...sale, lines } };
    }
    case 'remove':
      return { ...state, sale: { ...sale, lines: sale.lines.filter((l) => l.id !== action.id) } };
    // a manual discount and a statutory one never apply together (no double discount)
    case 'discount':
      return { ...state, sale: { ...sale, discountPct: Math.min(99.99, Math.max(0, action.pct)), statutory: null } };
    case 'statutory':
      return { ...state, sale: { ...sale, statutory: action.statutory, discountPct: 0 } };
    case 'clear':
      return { ...state, sale: emptySale() };
    case 'hold':
      if (!sale.lines.length) return state;
      return {
        ...state,
        sale: emptySale(),
        held: [{ ...sale, key: Date.now(), heldAt: new Date().toISOString(), label: action.label }, ...state.held],
      };
    case 'resume': {
      const target = state.held.find((h) => h.key === action.key);
      if (!target) return state;
      // the sale on screen (if any) is parked in its place
      const rest = state.held.filter((h) => h.key !== action.key);
      const parked = sale.lines.length ? [{ ...sale, key: Date.now(), heldAt: new Date().toISOString() }] : [];
      const { lines, discountPct, statutory, note } = target;
      return { ...state, sale: { lines, discountPct, statutory, note }, held: [...parked, ...rest] };
    }
    // after a price change on the server: fresh prices / tax classes; products no longer sold drop off
    case 'reprice': {
      const byId = new Map(action.products.map((p) => [p.id, p]));
      const lines = sale.lines.filter((l) => byId.has(l.id)).map((l) => {
        const p = byId.get(l.id);
        return { ...l, name: p.name, price: p.price, taxClass: p.tax_class ?? 'vatable', eligible: !!p.sc_pwd_eligible };
      });
      return { ...state, sale: { ...sale, lines } };
    }
    case 'drop':
      return { ...state, held: state.held.filter((h) => h.key !== action.key) };
    default:
      return state;
  }
};

export const totalsOf = (sale, { vatRateBp, statutoryTypes = [] }) => {
  const rule = sale.statutory ? statutoryTypes.find((s) => s.type === sale.statutory.type) ?? null : null;
  const result = computeSale(sale.lines, { vatRateBp, discountPct: sale.discountPct, statutory: rule });
  return { ...result, items: sale.lines.reduce((sum, l) => sum + l.qty, 0) };
};

const useTicket = (pricing) => {
  const [state, dispatch] = useReducer(reducer, initial);
  const totals = useMemo(() => totalsOf(state.sale, pricing), [state.sale, pricing]);

  const actions = useMemo(() => ({
    add: (product, qty) => dispatch({ type: 'add', product, qty }),
    setQty: (id, qty) => dispatch({ type: 'qty', id, qty }),
    remove: (id) => dispatch({ type: 'remove', id }),
    setDiscount: (pct) => dispatch({ type: 'discount', pct }),
    setStatutory: (statutory) => dispatch({ type: 'statutory', statutory }),
    clear: () => dispatch({ type: 'clear' }),
    hold: (label) => dispatch({ type: 'hold', label }),
    resume: (key) => dispatch({ type: 'resume', key }),
    drop: (key) => dispatch({ type: 'drop', key }),
    reprice: (products) => dispatch({ type: 'reprice', products }),
  }), []);

  const heldTotal = useCallback((h) => totalsOf(h, pricing).total, [pricing]);

  return { sale: state.sale, held: state.held, lastAddedId: state.lastAddedId, totals, heldTotal, ...actions };
};

export default useTicket;
