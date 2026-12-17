# Catalog & inventory

**Current state** (built 2026-11-19, multi-location from the start):

- `locations` (code, name, type `store|warehouse`, address, active). Registers sell from `store` locations.
- `categories`, `products` (sku, barcode, unit, price/cost in centavos, `tax_class`, `sc_pwd_eligible`,
  `track_stock` false for services, `reorder_level`, active). No variants or modifiers yet.
- Ledger: `stock_documents` (RCV / ADJ / TRF / OPN numbers, reason, supplier, reference, user) →
  `stock_movements` (signed decimal(12,3) qty, `balance_after`, unit_cost) → `stock_levels` cache per
  product × location. All writes go through `App\Services\Inventory\InventoryService::move()`
  (level row `lockForUpdate`, one transaction per document, bcmath for decimals).
- **Lock order (many tills at once)**: every document locks all the levels it will touch FIRST, sorted by
  (product, location), via `lockLevels()` (`inLockOrder()` for typed documents, `postLines()` for sales /
  returns / voids / counts); missing level rows are created there with `insertOrIgnore`, never `firstOrCreate`
  mid-document. Sales lock terminal → customer → levels; voids customer → levels. The writing services run in
  `App\Support\Tx::run()`, which retries a deadlock / lock-wait victim (3 tries). A new stock-writing path
  keeps this order or two documents deadlock under load (seen in the 2026-12-02 load test: 500s).
- Rules in code: adjustments and transfers refuse going below zero; receipts update the product's cost;
  a product or location with movements can't be deleted (deactivate); low stock is per location
  (`/inventory/low-stock`), never summed.
- Permissions: `location-*`, `category-*`, `product-*`, `inventory-list|receive|adjust|transfer`.
- Frontend: `pages/inventory/` (Stock, Stock documents + view, Movements), `StockDocumentModal`
  (receive / adjust / transfer with product lines), inputs in `components/inputs/` (MoneyInput,
  LocationSelect, ProductPicker). Demo data: `make seed-demo`.

- Since 2026-12-01: sales post `sale` (SAL), returns `return` (RTN, restocked lines only), voids `void` (VOD) via
  `InventoryService::postSystem()` (negative allowed, untracked products skipped, product ids locked in order).
- Suppliers (`supplier-*`); purchase orders (`purchase-order-list|create|edit|receive`): draft (editable) →
  ordered → partial → received, or cancelled before receiving; each delivery is a stock receipt linked by
  `purchase_order_id` / `supplier_id` (unit cost → product cost).
- Stock counts (`inventory-count`): a sheet per location (expected = on hand when made); posting adjusts each
  counted line to the count against on hand AT POSTING (one ADJ, reason `count`); blank lines untouched.

- Variants: `products.parent_id` + `variant_name`, one level; each variant its own SKU / price / stock; the
  parent groups them on the register and is not sold while it has active variants.
- Modifier groups (`modifier-group-*`, Catalog → Modifiers): options with a price delta, min / max picks,
  attached to products (`modifier_group_product`); options don't touch stock.
- Register catalog over `app.register_catalog_limit` (env `REGISTER_CATALOG_LIMIT`, 2000): not loaded;
  `GET /register/products` searches (exact barcode / SKU first).

- Lots & serials (`products.tracking` none | batch | serial; change only with no stock): batch lines carry
  `lot_no` (+ `expiry_date` in); out without a lot = FEFO; serial lines carry one serial per unit. Caches
  `stock_lots` / `stock_serials` beside the ledger (D10), written by `TrackingService` from
  `InventoryService::moveLine()`. Sales record `sale_lines.lots` / `serials`; voids and returns put back
  exactly those. Counts skip serial products; a batch surplus goes to lot `COUNT`, a shortfall FEFO.

- Since 2026-12-17 (D14): **connected to the ERP**, products and customers with `erp_synced` come from it (`ErpSyncService::pull`)
  and stock is refreshed from it (one ADJ, reason `erp-sync`); `ErpSetting::guardLocalStock()` refuses receipts, openings,
  adjustments, transfers, counts and purchase orders unless every line is a lot / serial product. A new stock-writing path
  calls it too.

- Selling units (G2, 2026-12-18): `product_units` (factor, own barcode / price). A sale line's `quantity` is in its unit and
  `unit_factor` converts to base units: anything that moves or counts stock from sale lines multiplies by it (SaleService
  void / return, ErpSyncService payload and unposted(), ReportService by product). Barcodes are unique across products and units.

## Still to build

- Barcode / shelf label printing.

## Traps

- Barcode lookup must be indexed and exact; scanners send the code + Enter.
- Sales will be allowed to go negative (allow-and-flag) so tills never stop; manual documents may not.
- Quantities are decimals: compare with bccomp in PHP, never `==` on floats.
