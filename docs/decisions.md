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

## D5 · Sales: terminals, one totals algorithm, refunds as documents (2026-12-01)
The user chose **invoice numbers per terminal** (BIR: a gap-free series and a non-resettable grand total per
machine), so a `terminals` record holds the counters and only `SaleService` moves them, under
`lockForUpdate()`, at completion. **SC/PWD and a manual % discount never combine** on one sale (no double
discount; simpler maths). Totals live in `SaleCalculator` (rounded once per sale, spread over lines by
largest remainder); the register mirrors it in `saleMath.js` and the server refuses a sale whose total
differs. Sales keep a bigint `id` (activity log, route binding) plus a client-made ULID `client_id` for
idempotent retries. **Refunds** are `sales` rows of type `refund` with their own per-terminal series;
refunding everything left takes exactly what is left, so a sale refunded in parts adds back to the centavo.
