# Decisions

Why things are the way they are. One short entry per real choice, newest last. Read before reversing one.

## D1 · Money as integer minor units (2026-11-19)
Floats lose cents; decimals in JS are floats. Amounts are integers in PHP, JS and the DB; formatting only
at the edge (`utils/money.js`). Weighed quantities may be decimal; money never is.

## D2 · Register outside the back-office shell (2026-11-19)
Cashiers need every pixel and no navigation to wander into. `layout: 'register'` on a route renders it in
`RegisterLayout` (slim bar, idle sign-out kept). It may later become its own offline app (PWA/Tauri).

## D4 · One repository for the whole POS (2026-11-19)
The user chose a single workspace repo (`xavierder13/pos`, `master`) over separate API / web repos: backend,
frontend, website and the Claude files ship together and one commit can change the API and its caller.
CI is one root workflow with a job per app (path-filtered). The old project that lived in that repo is kept
on the `legacy-master` branch.

## D3 · Claude files: small router + lazy skills + agents (2026-11-19)
Root `CLAUDE.md` is loaded every session, so it only routes (~4 KB). Procedures and domain rules are skills
(only their descriptions cost tokens until used); review/testing run in agents (own context). Modelled on
hris-workspace, minus its always-loaded 24 KB CLAUDE.md and the 110 KB roadmap.

## D5 · Voids only while the shift is open; afterwards a return (2026-12-01)
A void keeps the sale's amounts and number (status `voided`, reason, who) and puts stock back, but only before
the shift's Z reading: once a Z is printed its totals must not change. Later corrections are returns (new
numbered documents, `MAIN01-R…`), so the BIR journal never loses a document.

## D6 · The server prices every sale; the register previews with the same code (2026-12-01)
POST /sales carries product ids and quantities only. `SaleCalculator` (PHP) and `utils/saleMath.js` are line-for-
line twins (largest-remainder allocation, BigInt in JS) checked by `SaleCalculatorTest`. Senior/PWD amounts are
rounded once per group (VAT-removed vatable lines; other eligible lines) then spread over the lines, the same
"round once" rule as the % discount and VAT.

## D7 · Store timezone for reports (2026-12-01)
Timestamps stay UTC; reports, date filters and "today" use `config('app.store_timezone')` (Asia/Manila, no DST),
via `Services\Sales\LocalDay` (fixed-offset SQL for MySQL and SQLite).

## D8 · Manager override by POS PIN (2026-12-01)
A supervisor types their own PIN at the till; the server finds the user by PIN (hashed, unique per user,
set with the password on My Profile), checks they hold the permission, and records them in `approved_by`.
Wrong PINs are rate-limited per cashier. Chosen over a second sign-in: one field, no session switch.

## D9 · Offline sales go to an outbox, numbered when synced (2026-12-01)
Gap-free invoice numbers are allocated by the server, so an offline sale has no invoice until it is sent;
the cashier sees "saved offline" and reprints the invoice after sync. The outbox (IndexedDB, Dexie) resends
the exact payload with its ULID (idempotent); a refusal is kept for a supervisor, never silently dropped.
The server still prices the sale at sync time (D6): a price change while offline can make it refuse.

## D10 · Lots and serials are caches beside the ledger (2026-12-01)
`stock_movements` stays the truth: a tracked product's movement names its lot (`lot_id`) or `serials`, and
`stock_lots` / `stock_serials` are updated in the same transaction (like `stock_levels`). Sales take lots
first-expiry-first-out and may still sell beyond them (a piece without a lot, flagged), so the till never stops;
each sale line records what it took, and voids / returns put back exactly that.

## D11 · Printing through a local agent, not a browser extension (2026-12-01)
A web page can't reach a USB / network receipt printer or kick a drawer. A tiny dependency-free Node agent on the
till (127.0.0.1, origin allow-list) receives plain receipt text and sends ESC/POS. The register keeps the
browser print dialog as the default and as the fallback, so a till without the agent still prints.

## D12 · Built for many tills posting at once (2026-12-02)
A load test (300 cashiers + 40 back-office staff on the local stack) kept every number exact but showed queues
and failures: 5 PHP workers capped throughput at ~44 requests/s, stock documents locked rows in typed order
(and created missing rows mid-transaction), so they deadlocked with sales and failed with 500s, and every request
wrote twice (session activity in the MySQL cache, Sanctum's `last_used_at`). Now: one lock order for all stock
writes + `Tx::run()` retries; session activity written at most once a minute (an idle session may last up to a
minute longer, never shorter; with no record, as after a cache restart, a token older than the idle limit ends: fail
closed); `last_used_at` off (nothing read it); cache in Redis (`noeviction`: nothing of it is silently dropped); more PHP workers (16 dev,
32 static in production); MySQL lock waits 10 s (fail fast, retry) and a production buffer pool. Durability stays
(`innodb_flush_log_at_trx_commit = 1`): a completed sale must survive a crash.

## D13 · Password expiry is checked at sign-in, not mid-session (2026-12-03)

A user's password never expires or expires within N days (their own, else the Session Settings default).
An expired password is caught at **sign-in** (`AuthController::login` sets `must_change_password`), never on a
running session: the register keeps the ticket in memory only, so a 403 mid-sale would reload the page and lose
it. A session lasts at most the session duration (≤ 7 days), so the change still comes promptly. A forced or
expired change must pick a different password, by the profile and by the reset link alike. The POS PIN is a
separate credential and keeps working for manager overrides while the password is expired.

## D14 · The ERP owns the books, items and stock; the POS sends each Z through an outbox (2026-12-17)

Connected to the company ERP (`~/projects/erp`), the POS keeps only the till: items, prices, customers and stock
valuation come down from the ERP (`erp:pull`, every 15 minutes, `updated_since` cursors), and each closed shift goes up
once as one upload (`POST /api/v1/pos/shifts`), not sale by sale: the ERP books a shift as invoices, credit memos and a
settlement in one transaction, and its key (store + terminal + Z) makes a resend harmless. The upload waits in
`erp_shift_uploads`, written in the close's own transaction, so a shift is never lost to a network failure; it is sent
right after the close's response (never during it: the cashier doesn't wait on the ERP) and retried with a growing wait.
Stock here = the ERP's on hand less what this location sold in shifts the ERP hasn't posted, applied as one adjustment;
uploads and pulls share one lock so a shift can't post between the two reads. While connected the POS's purchasing,
receipts, adjustments, transfers and counts are refused (one place for purchasing and valuation), except lines of lot /
serial products: the ERP's stock list has no lots, so their stock stays here until it does.
