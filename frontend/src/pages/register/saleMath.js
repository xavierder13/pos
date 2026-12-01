// src/pages/register/saleMath.js
//
// The register's copy of the backend's SaleCalculator (backend/app/Services/Sales/SaleCalculator.php):
// the screen must show exactly what the invoice will say, and POST /sales refuses a sale whose total
// differs (422). Change both together; the backend's SaleCalculatorTest pins the same cases, and
// `node src/pages/register/saleMath.check.mjs` runs them here.
//
// Integer centavos throughout; prices are VAT-inclusive; rates in basis points (1200 = 12 %).
//  1. gross per line = round(price × qty)
//  2a. SC/PWD on eligible lines: vatable ones lose their VAT (→ VAT-exempt sales), then the statutory %
//      comes off. No manual discount on the same sale.
//  2b. Manual % off the subtotal.
//  3. VAT = round(vatable after discount × rate / (10000 + rate)).
// Each amount is rounded once, then spread over lines by the largest remainder.

/** round(num / den), half up, for num ≥ 0 */
export const rdiv = (num, den) => Math.floor((2 * num + den) / (2 * den));

/** round(price × qty), qty with up to 3 decimals */
export const grossOf = (price, qty) => rdiv(price * Math.round(qty * 1000), 1000);

/** split `amount` over `weights` in proportion; leftover centavos to the largest remainders (ties: earlier) */
export const allocate = (amount, weights) => {
  const total = weights.reduce((s, w) => s + w, 0);
  if (total <= 0 || amount === 0) return weights.map(() => 0);
  const a = BigInt(amount);
  const t = BigInt(total);
  const parts = weights.map((w, i) => {
    const p = a * BigInt(w);
    return { i, q: Number(p / t), r: p % t };
  });
  let left = amount - parts.reduce((s, p) => s + p.q, 0);
  [...parts]
    .sort((x, y) => (y.r > x.r ? 1 : y.r < x.r ? -1 : x.i - y.i))
    .forEach((p) => { if (left > 0) { p.q += 1; left -= 1; } });
  return parts.map((p) => p.q);
};

/**
 * @param lines [{ price, qty, taxClass, eligible }]
 * @param opts { vatRateBp, discountPct (e.g. 12.5), statutory: { rate_bp, vat_exempt } | null }
 */
export const computeSale = (lines, { vatRateBp, discountPct = 0, statutory = null }) => {
  const out = lines.map((l) => ({
    gross: grossOf(l.price, l.qty), discount: 0, vatExempt: 0, vat: 0, invoiceClass: l.taxClass, scPwd: false,
  }));
  const subtotal = out.reduce((s, l) => s + l.gross, 0);
  let manualDiscount = 0;
  let statutoryDiscount = 0;
  let vatExempt = 0;

  if (statutory) {
    const eligible = lines.map((l, i) => (l.eligible ? i : -1)).filter((i) => i >= 0);
    const vatableEligible = eligible.filter((i) => lines[i].taxClass === 'vatable');
    if (statutory.vat_exempt && vatableEligible.length) {
      const grossVatable = vatableEligible.reduce((s, i) => s + out[i].gross, 0);
      vatExempt = grossVatable - rdiv(grossVatable * 10000, 10000 + vatRateBp);
      allocate(vatExempt, vatableEligible.map((i) => out[i].gross)).forEach((share, k) => {
        out[vatableEligible[k]].vatExempt = share;
        out[vatableEligible[k]].invoiceClass = 'exempt';
      });
    }
    const weights = eligible.map((i) => out[i].gross - out[i].vatExempt);
    eligible.forEach((i) => { out[i].scPwd = true; });
    statutoryDiscount = rdiv(weights.reduce((s, w) => s + w, 0) * statutory.rate_bp, 10000);
    allocate(statutoryDiscount, weights).forEach((share, k) => { out[eligible[k]].discount = share; });
  } else if (discountPct > 0) {
    manualDiscount = rdiv(subtotal * Math.round(discountPct * 100), 10000);
    allocate(manualDiscount, out.map((l) => l.gross)).forEach((share, i) => { out[i].discount = share; });
  }

  const vatable = out.map((l, i) => (l.invoiceClass === 'vatable' ? i : -1)).filter((i) => i >= 0);
  const vatableAmount = vatable.reduce((s, i) => s + out[i].gross - out[i].discount, 0);
  const vat = rdiv(vatableAmount * vatRateBp, 10000 + vatRateBp);
  allocate(vat, vatable.map((i) => out[i].gross - out[i].discount)).forEach((share, k) => { out[vatable[k]].vat = share; });

  const byClass = { vatable: 0, exempt: 0, zero_rated: 0 };
  out.forEach((l) => {
    l.net = l.gross - l.discount - l.vatExempt;
    byClass[l.invoiceClass] += l.net;
  });

  return {
    lines: out,
    subtotal,
    discount: manualDiscount,
    scPwdDiscount: statutoryDiscount,
    vatExempt,
    total: byClass.vatable + byClass.exempt + byClass.zero_rated,
    vatableSales: vatableAmount - vat,
    tax: vat,
    exemptSales: byClass.exempt,
    zeroRatedSales: byClass.zero_rated,
  };
};
