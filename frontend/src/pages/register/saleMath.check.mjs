// The backend SaleCalculatorTest cases, run against the register's copy:
//   docker compose exec web-dev node src/pages/register/saleMath.check.mjs
import assert from 'node:assert/strict';
import { allocate, computeSale, grossOf, rdiv } from './saleMath.js';

const VAT = 1200;
const line = (price, qty, taxClass = 'vatable', eligible = false) => ({ price, qty, taxClass, eligible });

let t = computeSale([line(11200, 1), line(5000, 2, 'exempt')], { vatRateBp: VAT });
assert.deepEqual([t.subtotal, t.tax, t.vatableSales, t.exemptSales, t.total], [21200, 1200, 10000, 10000, 21200]);

t = computeSale([line(11200, 1, 'vatable', true), line(5600, 1)], { vatRateBp: VAT, statutory: { rate_bp: 2000, vat_exempt: true } });
assert.deepEqual([t.vatExempt, t.scPwdDiscount, t.exemptSales, t.tax, t.vatableSales, t.total], [1200, 2000, 8000, 600, 5000, 13600]);
assert.equal(t.lines[0].invoiceClass, 'exempt');
assert.equal(t.lines[0].net, 8000);

t = computeSale([line(10000, 1), line(5000, 1, 'exempt')], { vatRateBp: VAT, discountPct: 10 });
assert.deepEqual([t.discount, t.tax, t.vatableSales, t.exemptSales, t.total], [1500, 964, 8036, 4500, 13500]);
assert.deepEqual(t.lines.map((l) => l.discount), [1000, 500]);

t = computeSale([line(11200, 3, 'vatable', true)], { vatRateBp: VAT, statutory: { rate_bp: 2000, vat_exempt: true } });
assert.equal(t.total, 24000);

t = computeSale([line(11200, 1, 'vatable', true), line(5000, 1, 'exempt', true), line(3000, 1, 'zero_rated', true), line(5600, 1)],
  { vatRateBp: VAT, statutory: { rate_bp: 2000, vat_exempt: true } });
assert.deepEqual([t.vatExempt, t.scPwdDiscount, t.exemptSales, t.zeroRatedSales, t.tax, t.vatableSales, t.total],
  [1200, 3600, 12000, 2400, 600, 5000, 20000]);
assert.deepEqual(t.lines.map((l) => l.discount), [2000, 1000, 600, 0]);

assert.deepEqual(allocate(10, [1, 1, 1]), [4, 3, 3]);
assert.deepEqual(allocate(1, [1, 1, 0]), [1, 0, 0]);
assert.deepEqual(allocate(3, [5, 3]), [2, 1]);
assert.equal(grossOf(9999, 0.333), 3330);
assert.equal(rdiv(1, 2), 1);
assert.equal(rdiv(1, 3), 0);
console.log('saleMath: all cases match the backend');
