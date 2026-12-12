# Roadmap

Status and the user's decisions. Read by heading (`grep -n '^#' docs/roadmap.md`); keep "Now" short and
move shipped items to "Done" as one line each.

## Now

- Next build: per-branch BIR details on invoices (Next 1).

## Next

Ordered by what a PH store needs on day one; items 1–3 need nothing from the client.

1. **Per-branch BIR details**: each location has its own BIR branch code and registered address (a branch
   is registered separately with the RDO); the invoice prints the till's location, not the store-wide value.
2. **More statutory discounts** on the existing `statutory_type`: solo parent (RA 11861: 10 % + VAT-exempt on
   baby items, child under 6), national athletes & coaches (RA 10699: 20 % + VAT-exempt), senior/PWD 5 % on
   basic necessities & prime commodities (DTI-DA joint order; weekly cap, not VAT-exempt). Rates, caps and
   eligible item flags as settings; figures to re-check against the current issuances when built.
3. Barcode labels and shelf-price printing; customer-facing display.
4. Try the print agent on the client's real receipt printer + drawer (tested against a simulated printer only).
5. Card-terminal integration (needs the client's bank / vendor and its SDK) behind a `PaymentProvider`;
   dynamic QR Ph per sale (needs a payment gateway account). Today: static merchant QR + reference no.
6. Quick-service F&B: dine-in / take-out, order number, kitchen ticket, optional service charge.
7. At BIR registration time (accountant / consultant): exact e-journal and e-sales file formats, invoice
   wording and the PTU / acknowledgement application. The POS already keeps what they ask for.
8. **Connect the POS to the ERP** (`~/projects/erp`, SAP Business One-style; user, 2026-12-02). Common split, as
   SAP B1 + a store POS do it: the ERP owns master data and the books, the POS owns the till.
   - ERP → POS: items and prices, customers (business partners), warehouses ↔ locations, tax codes.
   - POS → ERP: each closed shift / Z reading as a sales summary (A/R invoice or journal entry per till per day,
     payments by method as incoming payments), returns as credit memos, stock moved by sales.
   - Purchasing and stock receipts: in one system only (decide which), the other reads them.
   - How: an API client on each side with a service account and its own permission, idempotent pushes (the
     sale's ULID / the Z number as the key) so a retry never books twice, a sync log page with retry.
   Questions below must be answered before building.
9. **Role form as a page** (user, 2026-12-12): Add / Edit Role is a dialog of checkboxes by module. Replace it with
   two tables, Available → Assigned (Permission, Module; search, sorting, Assign all / Remove all), as in sap-b1-web and
   HRIS. Built in ChequeTrack and laravel-react-starter: copy `PermissionTransfer.jsx`, `permissionTransfer.css` and
   `RoleFormPage.jsx`, remove `RoleFormModal.jsx`, add the two routes. API unchanged. Small; needs nothing from the client.

## Decisions

- Separate frontend (SPA + Laravel API), no Inertia. (user, 2026-11-19)
- Theme: light navy & coral (from the starter's coral copy), chosen for bright store lighting. (2026-11-19)
- Register is full screen, outside the back-office shell; route `/register`, permission `register-use`. (2026-11-19)
- Target country: **Philippines** (user, 2026-11-19). Defaults PHP / en-PH, VAT 12 % inclusive; BIR rules in
  `.claude/skills/pos-domain/areas/ph-compliance.md`.

- Multiple locations from the start (stores + warehouses). (user, 2026-11-19)
- One GitHub repo for everything: `xavierder13/pos`, branch `master`; old project kept on `legacy-master`. (user, 2026-11-19)

Settled 2026-12-02 from common PH practice (the user has no BIR background and asked Claude to decide):

- **BIR-ready by design**: every till is treated as a registered machine (MIN, PTU, gap-free invoice numbers,
  grand total, X/Z, e-journal); stores that issue invoices from a POS must register it, so an accountant is
  needed only for the registration step (Next 7), not to keep building.
- **VAT and non-VAT both supported**, one setting per store; default VAT-registered (12 %). Below the ₱3M
  threshold a store is non-VAT (percentage tax): invoice shows NON-VAT REG TIN and no VAT lines.
- **Retail first** (minimart, pharmacy, hardware, general merchandise), then quick-service F&B (Next 6);
  full-service restaurants (tables, split bills) later.
- **One business, many branches per installation**; multi-tenant SaaS only if it is later sold to many
  businesses.
- **Voids stay as D5** (only before the Z reading, manager PIN and reason; later a return): how PH POS
  and BIR's "never lose a document" rule work.
- **Defaults kept**: senior/PWD 20 % (fixed by law), cashier discount limit 20 %, loyalty ₱100 = 1 point,
  1 point = ₱1.

## Open questions (for the user)

- POS ↔ ERP: which system owns items, prices, stock and purchasing? Post sales to the ERP per sale, per Z
  reading, or per day? Same server / database host, or over the network? Is the ERP the books of record
  (then it may need BIR CAS registration, not the POS)?

- Product / brand name for the website (now the placeholder "Kahero POS")? Where should demo requests go
  (email, CRM, or an API endpoint in this backend)?

## Done

- 2026-12-03 Password expiry: per user "Password never expires" or expire within N days (blank = the default
  in Session Settings, 90); an expired password allows only the Set a new password screen, a different one required.
- 2026-12-02 Concurrency: load test (300 cashiers + 40 back office, k6) → fixed stock-row deadlocks (one lock
  order, rows created up front, transactions retried), fewer writes per request, Redis cache, more PHP workers,
  MySQL tuning; production notes in `backend/README.md`. 148 backend tests.

- 2026-12-01 (3) Admin reset of a user's POS PIN (audited); lot / batch & expiry and serial-number tracking per
  product (receive, PO receiving, adjust, transfer, FEFO on sales, exact put-back on void / return, serial scan
  at the till, Inventory → Lots & serials with an expiry list; counts skip serial products); BIR CSV exports
  (e-journal of every document, daily sales per terminal with running grand totals); e-wallet providers
  (GCash / Maya / QR Ph) with required reference and the store's QR on the payment screen; local print agent
  (`agent/`, ESC/POS to network / USB printers, cash drawer kick, 58 / 80 mm text receipts) with browser
  fallback, and audited no-sale drawer openings. 134 backend tests + agent self-test.

- 2026-12-01 (later) Manager PIN override at the till (discount over the limit, returns; `sales.approved_by`,
  rate-limited); product variants (one level, parent groups them, parent not sellable) and modifier groups
  (Catalog → Modifiers; server prices + snapshots options on the line); search-as-you-type above
  `REGISTER_CATALOG_LIMIT` (2000); offline register (PWA app shell, cached catalog / shift, IndexedDB outbox
  synced automatically, shift close blocked while sales wait). Controllers' writes moved to Form Requests /
  Resources (starter architecture). 127 backend tests.

- 2026-12-01 Sales module: terminals (per-terminal gap-free invoice / return / Z numbers, non-resettable grand total),
  store settings (BIR header, VAT on/off, statutory %, discount limit, loyalty, receipt text), shifts (float,
  pay-in/out, X reading, close with count → frozen Z), sales completed server-side in one transaction (server
  prices with SaleCalculator = register's saleMath.js; senior/PWD VAT-exempt + 20 %; stock may go negative;
  idempotent ULID), held tickets on the server, voids (open shift only), returns as new documents (pro-rata
  refunds, restock choice), loyalty points, 80 mm receipts / readings, Sales + Shifts pages, sales report (day,
  payment, cashier, product, category, senior/PWD list), live dashboard. Customers, suppliers, purchase orders
  (draft → ordered → partial → received, receipts into the ledger), stock counts (variance vs on-hand at
  posting). 119 backend tests. Website: API / login links follow the page's host (LAN).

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
