# Offline & devices

**Current state** (built 2026-12-01):

- Built app = PWA (`vite-plugin-pwa`, `vite.config.js`): app shell precached, `/api` never cached.
- `services/register/offlineStore.js` (Dexie DB `pos-register`): `cache` (last catalog, open shift per
  terminal) and `outbox` (sales completed without a connection: exact payload + ULID). `syncOutbox()` sends
  oldest first; 200/201 removes, 422/403 marks `failed` (kept for a supervisor), no connection, 401 or
  403 `password_change_required` stops (retried after sign-in / a new password: not a refusal of the sale).
- `pages/register/useOutbox.js` syncs on mount, on `online`, every 20 s while any wait; `OutboxDrawer`
  lists them; closing the shift is blocked while any wait (the server would refuse them after the Z).
- An offline sale has no invoice number until synced (D9). Held tickets, returns and shifts need the network.

## Direction (agreed: separate frontend, register may become its own app)

- Client ULIDs + idempotent `POST /sales` (same id = same sale); per-terminal receipt prefix.
- Conflict policy: the server accepts offline sales even if stock went negative, and flags them.
- Devices: barcode scanners are keyboards (done). Receipt printer + cash drawer: `agent/print-agent.mjs`
  (built 2026-12-01: 127.0.0.1:9120, ORIGINS allow-list, ESC/POS text, cut, drawer kick; `node test-agent.mjs`).
  The register's ⋮ → Printer setting (per browser, `utils/printer.js`) picks browser dialog or agent; text
  receipts come from `utils/receiptText.js` (same content as `components/print/Receipt.jsx`: change both).
  A no-sale drawer opening is a `no_sale` cash movement with a reason (shift-use), counted on X / Z.
  Card terminals still go behind a `PaymentProvider` interface per vendor (not built).
