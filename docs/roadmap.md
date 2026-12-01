# Roadmap

Status and the user's decisions. Read by heading (`grep -n '^#' docs/roadmap.md`); keep "Now" short and
move shipped items to "Done" as one line each.

## Now

- **Shifts & cash-up** (next): open/close shift on a terminal, float, pay-in/out, X/Z readings (from the
  terminal's accumulated totals), link sales to the shift.

## Next

1. Shifts & cash-up: open/close shift, float, pay-in/out, X/Z reports.
2. Sales, phase 2: printable receipt / invoice (needs the store's TIN, registered name, address: store
   settings), held sales on the server (another till picks them up), void of a completed sale with reason
   (same day, permissioned), sales report / CSV export, SC/PWD sales report.
3. Inventory, phase 2: suppliers + purchase orders, stock counts, variants / modifiers.
4. Customers & loyalty; store settings (currency, tax mode, receipt header).
5. Offline register (PWA + IndexedDB queue), then printers/drawer (Tauri or local agent).

## Decisions

- Separate frontend (SPA + Laravel API), no Inertia. (user, 2026-11-19)
- Theme: light navy & coral (from the starter's coral copy), chosen for bright store lighting. (2026-11-19)
- Register is full screen, outside the back-office shell; route `/register`, permission `register-use`. (2026-11-19)
- Target country: **Philippines** (user, 2026-11-19). Defaults PHP / en-PH, VAT 12 % inclusive; BIR rules in
  `.claude/skills/pos-domain/areas/ph-compliance.md`.

- Multiple locations from the start (stores + warehouses). (user, 2026-11-19)
- One GitHub repo for everything: `xavierder13/pos`, branch `master`; old project kept on `legacy-master`. (user, 2026-11-19)
- The roadmap and every feature follow **real-world store processes**, modelled on the leading POS products
  and their recommended flows (research them before planning a module; note deviations). (user, 2026-12-01)
- Invoice numbers per terminal; SC/PWD and a manual discount never on the same sale; refunds in the first
  Sales build (user, 2026-12-01). Why: `docs/decisions.md` D5.

## Open questions (for the user)

- Product / brand name for the website (now the placeholder "Kahero POS")? Where should demo requests go
  (email, CRM, or an API endpoint in this backend)?

- BIR: will the client get the POS accredited / a Permit to Use per machine (shapes invoice numbering,
  X/Z readings, e-journal)? Who confirms the compliance details (accountant / consultant)?
- Are the first clients VAT-registered or non-VAT (percentage tax)?
- Refund document: BIR may require a specific form (credit memo / return slip) and wording; confirm with the
  accountant. Who may refund (cashier or supervisor only)?
- First business types to support (retail + F&B suggested)?
- Single store or multi-store / multi-tenant SaaS?

## Done

- 2026-11-19 Project created from laravel-react-starter (coral theme); POS back-office shell (sections,
  Open Register, online pill, clock), store dashboard, full-screen register with demo catalog,
  split payments, hold/resume, discount; `register-use` permission + test.
- 2026-11-19 Locations, categories, products (PH tax class, SC/PWD flag, centavo prices); inventory ledger
  (receive / adjust / transfer, stock per location, documents, movements, low stock per location);
  register on the real catalog with per-class VAT; `make seed-demo`. 72 backend tests.
- 2026-11-19 Marketing website (`website/`, "Kahero POS" placeholder brand, real app screenshots, PH pricing,
  demo form without a backend yet).
- 2026-11-19 Website v2: the sample store's own site (Suki Corner Café & Grocery) at /v2/, menu, prices and
  availability live from the new public `GET /api/storefront` (customer fields only, throttled), snapshot fallback.
- 2026-12-01 Sales module: terminals (tills, BIR MIN/serial/PTU, per-terminal invoice + refund series and
  accumulated totals), `POST /sales` from the register (one transaction, server recompute, idempotent ULID),
  SC/PWD (VAT removed + 20 %, holder's name + ID) or a permissioned manual discount, card/e-wallet references,
  Sales list + invoice-style view, refunds as documents (restock option, audited). Login page redesigned
  around the POS (till + invoice scene, online pill + clock).
- Note: the register loads the whole active catalog in one call; a very large catalog will need
  search-as-you-type.
