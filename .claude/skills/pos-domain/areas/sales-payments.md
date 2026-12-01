# Sales & payments

**Current state** (2026-12-01; edit in place when it changes).

- **Terminals** (`terminals`, Settings → Terminals): a till at a store, BIR MIN / serial / PTU, and the
  counters `last_invoice_no`, `last_refund_no`, `accumulated_sales`, `accumulated_refunds` (centavos, never
  reset, not fillable: only `SaleService` moves them, terminal row locked). The register picks its terminal
  (remembered per browser).
- **Completing a sale**: `POST /sales` (`register-use`) → `SaleService::complete()`, ONE transaction: lock the
  terminal → recompute from current product prices (`SaleCalculator`) → refuse 422 if ≠ `expected_total` →
  payments (paid ≥ total; card/e-wallet ≤ total; change = paid − total) → number = terminal counter + 1 →
  `sales` + `sale_lines` (product snapshot, per-line shares) + `sale_payments` (method, amount, reference) →
  stock out via `InventoryService::postSale()` (type `sale`, never refused for negative stock).
  Idempotent on `client_id` (ULID made by the register; a new one whenever the sale on screen changes): the
  same sale twice → 200 with the stored one; the same ID with another cashier / terminal / total → 422.
  Stock rows are locked in product order (no deadlock between tills); the transaction retries 3 times.
- **Discounts**: manual % needs `sale-discount` (403 otherwise); SC/PWD (`config/pos.php` →
  `statutory_discounts`) needs the holder's name + ID and at least one eligible item; never both on one sale.
- **Refunds**: `POST /sales/{sale}/refunds` (`sale-refund`), at a terminal of the selling store → a `sales` row of type `refund`
  (`original_sale_id`, own number series per terminal `RF-…`, reason, money back in one method, `restock`
  default true → stock movements type `refund`). Per line ≤ quantity left; refunding all that is left takes
  exactly what is left (quantities summed with bcmath, never floats). Logged on the sale's audit trail (`refunded`).
- **Privacy / history**: the sales list masks the SC/PWD ID and TIN (`••••2345`), the view shows them; terminal
  counters are returned only to `terminal-list`; a terminal with sales can't change code, store, MIN, serial
  or PTU (they print on its invoices). Manual discount ≤ 99.99 % (a sale always has something to pay).
- **Pages**: Sell → Sales (list, filters), `/sales/:id` (invoice layout, payments, SC/PWD, refunds, Refund).
- Not yet: held sales on the server (still in the browser), void of a completed sale, printed receipt, shifts.

## Model notes

- Numbers print as `SI-000000124` / `RF-000000003` (`Sale::displayNumber()`); unique (terminal, type, number).
- A line's `invoice_class` is where it counts on the invoice: a vatable item sold with SC/PWD is VAT-exempt.
- `sales.id` is a bigint (activity log, routes); `client_id` is the register's ULID.

## Traps

- Paid ≥ total is the completion rule; only cash can overpay.
- Completing a sale = one DB transaction: sale + lines + payments + stock movements + receipt number.
- Receipt numbers must stay gap-free if a fiscal regime requires it: allocate at completion, not at open.
