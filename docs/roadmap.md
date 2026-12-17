# Roadmap

Status and the user's decisions. Read by heading (`grep -n '^#' docs/roadmap.md`); keep "Now" short and
move shipped items to "Done" as one line each.

## Now

- Paused after G2 (user, 2026-12-18). Next build when resumed: **2** more statutory discounts, then **G3** promotions,
  then the rest as listed under "Next". G1, item 1 and G2 are done (2026-12-18). The ERP connection is built (Done 2026-12-17); still open on it: lot / serial stock from the ERP, selling units
  with G2, and charge sales with G4.

## Next

Ordered by what a PH store needs on day one; items 1–3 need nothing from the client.

1. ✅ (2026-12-18, see Done) **Per-branch BIR details**: each location has its own BIR branch code and registered address (a branch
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
8. ✅ (2026-12-17, see Done) **Connect the POS to the ERP** (`~/projects/erp`, SAP Business One-style; user, 2026-12-02). Common split, as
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

### Gaps from real-world use (analysis 2026-12-17)

What PH minimarts, groceries, pharmacies and hardware stores use every day that this POS doesn't have yet (checked
against the code). Ordered by how often a store hits it; sizes S / M / L.

- ✅ (2026-12-18) **G1 Cash count by denomination at close (S).** Cashiers count the drawer by bill and coin (₱1000 … ₱0.25) on a
  cash-count sheet; the close asks only a total today. Count by denomination (kept on the Z), optional **blind close**
  (the cashier doesn't see the expected cash before counting), over / short on the reading.
- ✅ (2026-12-18) **G2 Selling units and several barcodes per product (M).** Sell per piece, pack and case (each its own barcode and
  price, stock in the base unit): minimarts, pharmacies (tablet / strip / box), hardware (piece / box). Today a product has
  one unit and one barcode. Pairs with ERP item units (ERP `item_units`).
- **G3 Promotions (M–L).** Dated price promotions (% or ₱ off an item / category), buy X get Y, bundles (3 for ₱100),
  member prices for loyalty customers; best one applied automatically, shown on the receipt; never stacked with
  senior / PWD (the law gives the better of the two). Today: only a manual sale discount.
- **G4 Charge sales and collections (M).** "Utang" / charge accounts for named customers (hardware, B2B, staff):
  a **Charge** tender with a credit limit, the customer's balance, and receiving their payments at the till. With the ERP
  connected the charge stays open on the customer's A/R (the ERP already keeps unpaid named-customer sales open).
- **G5 Weighed goods with scale barcodes (S).** Price- or weight-embedded EAN-13 (prefix 2x: item code + weight / price)
  from the deli / produce scale. Quantities are already decimals; the scan doesn't parse them.
- **G6 Exchanges in one transaction (M).** Return an item and take another, paying or refunding the difference, as one
  visit (today: a return, then a separate sale and two payments).
- **G7 Gift certificates (M).** Sell / redeem numbered gift certificates (common for malls and holidays): a liability
  until used, a tender at the till, a balance per certificate.
- **G8 Customer-facing display (S).** A second screen showing the lines, total and change (already in Next 3).

## Decisions

- Separate frontend (SPA + Laravel API), no Inertia. (user, 2026-11-19)
- Theme: light navy & coral (from the starter's coral copy), chosen for bright store lighting. (2026-11-19)
- Register is full screen, outside the back-office shell; route `/register`, permission `register-use`. (2026-11-19)
- Target country: **Philippines** (user, 2026-11-19). Defaults PHP / en-PH, VAT 12 % inclusive; BIR rules in
  `.claude/skills/pos-domain/areas/ph-compliance.md`.

- Multiple locations from the start (stores + warehouses). (user, 2026-11-19)
- **POS ↔ ERP** (user, 2026-12-17): the ERP owns items, prices, customers, stock valuation, **purchasing and stock
  receipts**, and the books; the POS owns the till. Sales post to the ERP **per Z reading** (one shift = one upload),
  over the network through the ERP's Integration API. While connected the POS's own purchasing and stock documents are
  off and its on-hand is refreshed from the ERP. The ERP is the books of record.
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

- POS ↔ ERP: settled 2026-12-17 (Decisions). Still for the accountant: BIR CAS registration of the ERP as the books.

- Product / brand name for the website (now the placeholder "Kahero POS")? Where should demo requests go
  (email, CRM, or an API endpoint in this backend)?

## Done

- 2026-12-18 **G2 Selling units**: a product sells by its base unit and by pack / box / case (`product_units`: name,
  factor, own barcode, own price or factor × price); the register asks which unit or takes it from the scanned barcode;
  a sale line keeps its unit and factor, stock / voids / returns / the ERP upload / the sales report count base units;
  ERP item units (now in `GET /api/v1/items`) come in as selling units. Lot / serial products sell in their base unit.

- 2026-12-18 **Per-branch BIR details**: a location's BIR branch code and address print on its tills' invoices, return
  slips and X / Z readings (the store-wide values where empty); each sale keeps the header it was issued under
  (`sales.issuer`), a Z keeps it in its summary, so reprints never change.

- 2026-12-18 **G1 Cash count by denomination and blind close**: the close counts the drawer by bill and coin (₱1000 …
  1¢, or the total), kept on the shift and printed on the Z; **Blind close** (Setup → Store) hides the expected cash and
  cash sales from the cashier until the count is in (supervisors with `shift-list` still see them).

- 2026-12-17 **Connected to the ERP** (D14): Administration → ERP Connection (address, API client ID and secret,
  encrypted; Test connection), Locations → ERP store code, items / prices (the ERP store's price list, VAT added to a net
  list) / customers / stock pulled every 15 minutes and on **Pull now**, each closed shift sent from an outbox right after
  the close and by `erp:sync` every 5 minutes (retried 5 min → 4 h), Administration → ERP Sync (shifts not posted with the
  reason, Retry, Send now, pulls). Purchasing and stock documents refused while connected (lot / serial lines excepted).
  A `scheduler` container (prod; dev profile `scheduler`). ERP side in `~/projects/erp` (POS Stores, shift upload, POS
  Shifts, POS Reconciliation). 162 backend tests.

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
