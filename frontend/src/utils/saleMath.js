// src/utils/saleMath.js
//
// The sale's amounts on the register: the SAME algorithm as the backend's
// App\Services\Sales\SaleCalculator (change both together; the backend test SaleCalculatorTest has the
// reference numbers). The server recomputes every sale, so this is a preview the cashier can trust
// because it can't disagree.
//
// Money is integer centavos. Products of two amounts can pass 2^53, so the arithmetic is BigInt.
// Prices are VAT-inclusive. Lines split into:
//  - statutory (senior / PWD on the sale AND the product qualifies): VAT removed (vatable lines, VAT
//    store), then the statutory % off the net; rounded once per group, spread over the lines.
//  - regular: the sale's % discount off their gross, then VAT = vatable × rate / (1 + rate).
// Every split is allocate() (largest remainder; ties: earliest), so the lines add up exactly.

const B = BigInt;

// round(a × b / c), half away from zero (a, b ≥ 0)
const mulDiv = (a, b, c) => {
  if (B(c) === 0n) return 0;
  const num = B(a) * B(b);
  return Number((num * 2n + B(c)) / (B(c) * 2n));
};

// "1.25" | 1.25 → 1250 (quantities have at most 3 decimals)
export const thousandths = (qty) => Math.round(Number(qty) * 1000);

export const lineGross = (price, qty) => mulDiv(price, thousandths(qty), 1000);

export const allocate = (total, weights) => {
  const sum = weights.reduce((s, w) => s + B(w), 0n);
  const parts = weights.map(() => 0);
  if (!total || sum === 0n) return parts;
  const rema = [];
  let given = 0;
  weights.forEach((w, i) => {
    const num = B(total) * B(w);
    parts[i] = Number(num / sum);
    rema[i] = num % sum;
    given += parts[i];
  });
  const order = weights.map((_, i) => i).sort((a, b) => (rema[b] > rema[a] ? 1 : rema[b] < rema[a] ? -1 : a - b));
  order.slice(0, total - given).forEach((i) => { parts[i] += 1; });
  return parts;
};

/**
 * lines: [{ price, qty, taxClass, scPwdEligible }]
 * settings: { vat_registered, vat_rate_bp, sc_pwd_discount_bp }
 * → { lines: [{ gross, discount, statutory, vatExemption, vat, net }], totals }
 */
export const computeSale = (lines, discountPct, statutory, settings) => {
  const vatOn = !!settings.vat_registered;
  const rate = settings.vat_rate_bp;
  const out = lines.map((l) => {
    const gross = lineGross(l.price, l.qty);
    return { gross, discount: 0, statutory: 0, vatExemption: 0, vat: 0, net: gross };
  });
  const isStat = (i) => !!statutory && !!lines[i].scPwdEligible;
  const idx = lines.map((_, i) => i);
  const regular = idx.filter((i) => !isStat(i));
  const stat = idx.filter(isStat);
  const spread = (total, keys, field, set) => allocate(total, keys.map((i) => out[i][field])).forEach((p, k) => set(keys[k], p));
  const sumOf = (keys, field) => keys.reduce((s, i) => s + out[i][field], 0);

  // regular: % discount, then VAT
  const pctHundredths = Math.round(Number(discountPct || 0) * 100);
  const discount = mulDiv(sumOf(regular, 'gross'), pctHundredths, 10000);
  spread(discount, regular, 'gross', (i, p) => { out[i].discount = p; out[i].net = out[i].gross - p; });
  if (vatOn) {
    const vatable = regular.filter((i) => lines[i].taxClass === 'vatable');
    const tax = mulDiv(sumOf(vatable, 'net'), rate, 10000 + rate);
    spread(tax, vatable, 'net', (i, p) => { out[i].vat = p; });
  }

  // statutory: VAT out, then senior / PWD %
  const scBp = settings.sc_pwd_discount_bp;
  const withVat = vatOn ? stat.filter((i) => lines[i].taxClass === 'vatable') : [];
  const withoutVat = stat.filter((i) => !withVat.includes(i));
  const g1 = sumOf(withVat, 'gross');
  const base = mulDiv(g1, 10000, 10000 + rate);
  spread(g1 - base, withVat, 'gross', (i, p) => { out[i].vatExemption = p; });
  spread(mulDiv(base, scBp, 10000), withVat, 'gross', (i, p) => { out[i].statutory = p; });
  spread(mulDiv(sumOf(withoutVat, 'gross'), scBp, 10000), withoutVat, 'gross', (i, p) => { out[i].statutory = p; });
  stat.forEach((i) => { out[i].net = out[i].gross - out[i].vatExemption - out[i].statutory; });

  return { lines: out, totals: totalsOf(out, idx.map((i) => ({ taxClass: lines[i].taxClass, statutory: isStat(i) })), vatOn) };
};

export const totalsOf = (amounts, kinds, vatOn) => {
  const t = { subtotal: 0, discount: 0, statutory: 0, vatExemption: 0, tax: 0, vatableSales: 0, exemptSales: 0, zeroRatedSales: 0, total: 0 };
  amounts.forEach((a, i) => {
    t.subtotal += a.gross;
    t.discount += a.discount;
    t.statutory += a.statutory;
    t.vatExemption += a.vatExemption;
    t.tax += a.vat;
    t.total += a.net;
    if (!vatOn) return;
    const k = kinds[i];
    if ((k.statutory && k.taxClass !== 'zero_rated') || k.taxClass === 'exempt') t.exemptSales += a.net;
    else if (k.taxClass === 'zero_rated') t.zeroRatedSales += a.net;
    else t.vatableSales += a.net - a.vat;
  });
  return t;
};
