# Money & tax

**Current state** (edit in place when it changes).

- Currency + locale: `VITE_CURRENCY` / `VITE_LOCALE` in `frontend/.env` (default PHP / en-PH).
- `utils/money.js`: `formatMoney(minor)`, `toMinor(major)` (rounds half away from zero), `toMajor`,
  `MINOR_DIGITS` (0 for JPY), `CURRENCY_SYMBOL`.
- Sale amounts: `App\Services\Sales\SaleCalculator` (authoritative) = `frontend/src/utils/saleMath.js` (register
  preview), twins (D6). Prices VAT-inclusive. Regular lines: % discount rounded once on their gross, spread;
  VAT = round(vatable net × rate / (1 + rate)), spread. Senior/PWD lines: VAT removed (vatable, VAT store), then
  the statutory % of the net, each rounded once per group and spread. Splits use `Money::allocate` (largest
  remainder, ties earliest). Money products use bcmath / BigInt (can pass 2^53).
- Rates live in `store_settings` (basis points): `vat_rate_bp`, `sc_pwd_discount_bp`, `max_discount_bp`;
  `vat_registered` false → no VAT, no exemption, no class buckets on the invoice.
- PH specifics (VAT classes, senior/PWD maths, invoice fields): `ph-compliance.md`.

## Rules for the real implementation

- Store prices as entered: either tax-inclusive or tax-exclusive per store setting; never both.
- Tax rates are records (name, rate in basis points: 1200 = 12 %, inclusive flag), assigned per product
  or category; a line stores the rate it was sold at (history must not change when rates do).
- Line-level discount and sale-level discount both exist in real stores; store each on the line it
  affects, allocated so lines sum exactly to the sale total (put the rounding remainder on the last line).
- Cash rounding (e.g. to 0.05) applies to the cash tender only, recorded as its own adjustment line.
- Fiscal rules: the target is the Philippines (BIR), see `ph-compliance.md`.
