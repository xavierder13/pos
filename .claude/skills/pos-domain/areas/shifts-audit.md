# Shifts, cash drawer & audit

**Current state** (built 2026-12-01): `shifts` (terminal, opened by, float, status, closed_by, expected /
counted / difference, `z_number`, frozen `summary`) and `cash_movements` (pay_in | pay_out + reason).
`ShiftService`: one open shift per terminal (terminal row locked), pay-outs can't exceed expected cash,
`report()` = X (live) or the frozen Z. Expected cash = float + cash applied on sales − cash refunds + pay-ins −
pay-outs (voided sales excluded). Z numbers per terminal (`next_z_no`). Grand totals: the terminal's
`grand_total` only grows (every completed sale, voids included, reported apart); a reading's beginning =
ending − its shift's sales. Permissions `shift-use` (till), `shift-list` (back office). Logged in the
activity log (Shifts).

Closing a shift while connected to the ERP queues it in `erp_shift_uploads` (same transaction) and `ShiftController`
sends it after the response; `erp:sync` (scheduler, every 5 min) retries. The payload is the shift's completed sales and
its returns as recorded (centavos, VAT included; `ErpSyncService::payload`): never rebuild it from current prices.

## Rules

- Void, refund, price override, big discount, no-sale: permission + audit entry (who, when, before/after).
  A manager override records the approving user, not just the cashier.
- Reports read completed documents only; never recompute history from current prices or rates.
