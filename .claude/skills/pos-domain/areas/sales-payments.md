# Sales & payments

**Current state** (built 2026-12-01):

- `sales` (ULID id from the register, `number` per terminal: `MAIN01-00000001`, returns `MAIN01-R00000001`),
  `type sale|return` (+ `original_sale_id`), `status completed|voided`, terminal, location, shift, cashier,
  customer, senior/PWD type + ID + name, every amount as integer centavos (positive for returns too).
  `sale_lines` snapshot sku/name/unit/tax class/eligibility/price and carry their share of every amount
  (lines sum exactly to the sale); `returned_quantity` grows with returns. `sale_payments`: method
  cash|card|ewallet|points, `amount` applied (cash: tendered − change), `tendered`, `reference`.
- `App\Services\Sales\SaleService::complete()` is the one write path: terminal row locked (number + grand total),
  open shift required, server prices from the catalog (`SaleCalculator`), payments checked, stock `sale`
  document (may go negative), points, held ticket removed — one transaction. Same id twice → the same sale (200).
- Void: `sale-void`, reason required, only while the sale's shift is open and before any return; VOD stock
  document puts goods back, points undone, number and amounts kept (D5). Audit: activity log "Voided sale …".
- Return: `sale-return`, open shift on the refunding terminal; per line ≤ quantity left; amounts pro rata,
  the last slice takes the remainder (never refunds more than paid); restock per line (RTN document);
  points earned are taken back (capped at the balance, stored in the return's `points_redeemed`).
- Held tickets: `held_sales` (payload = the register's ticket), shared by the store's terminals; resuming
  deletes it first so two tills can't both resume it.
- Discount above `store_settings.max_discount_bp` needs `sale-discount-override`, or a supervisor's POS PIN
  (`override_pin` → `Services\Sales\ManagerOverride`, recorded in `approved_by`; same for returns by a
  cashier without `sale-return`). Wrong PINs: 403, then 429 after 5 a minute.
- E-wallet payments need `provider` (gcash | maya | qrph | other) and `reference`; the store's merchant QR
  (`store_settings.ewallet_qr`, a data URL) is shown on the payment screen. Serial products need
  `lines.*.serials` (one per unit); returns of them name the serials coming back.
- Modifiers: `lines.*.modifier_ids`; the server checks each group's min / max, line price = product + options,
  snapshot in `sale_lines.modifiers`. A product with active variants can't be sold (choose a variant).

## Traps

- Paid ≥ total is the completion rule; only cash can overpay.
- Completing a sale = one DB transaction: sale + lines + payments + stock movements + receipt number.
- Receipt numbers must stay gap-free if a fiscal regime requires it: allocate at completion, not at open.
