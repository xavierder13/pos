# Products and stock

## Products (Catalog → Products)

| Field | What to enter |
|---|---|
| SKU | your own short code, unique (e.g. `DRK-001`) |
| Barcode | click the box and scan the item |
| Name, Category, Unit | as shown on the register; unit pc, kg, g, L, mL, m, box, pack |
| Selling price | the shelf price, **VAT included** for VATable items |
| Unit cost | updated automatically from the last receipt of stock |
| Tax class | **VATable** (most goods), **VAT-exempt** (e.g. fresh produce, some services), **zero-rated**; ask your accountant if unsure |
| Senior / PWD discount | on for items the law covers (food, medicine, restaurant meals…): they get VAT removed + 20 % on an SC/PWD sale |
| Track stock | off for services (delivery, gift wrapping) |
| Reorder level | the low-stock alert shows at or below this, per location |
| Active | off hides it from the register (keep it for history instead of deleting) |

A product that has been sold or has stock history can't be deleted: make it inactive. Price changes apply to
new sales only; past invoices keep the price they were sold at.

**Categories** (Catalog → Categories) group products on the register and in filters.

## Stock (Inventory)

- **Stock**: on hand per location (or all), with filters **Low**, **Out of stock**, **Negative**, and the
  stock value at cost. The location you pick is remembered.
- Every change is a **stock document** with lines; posted documents are final. Fix mistakes with an
  adjustment.

| Action | Use it for |
|---|---|
| **Receive** | a delivery: location, supplier, DR / invoice no., products, quantities, unit cost |
| **Adjust** | a correction with a reason (damaged, expired, lost, found, stock count, internal use). Quantity + to add, − to remove. Refused if it would go below zero |
| **Transfer** | stock from one location to another (e.g. warehouse → store). Refused if the source hasn't enough |

- **Sales** take stock out and **refunds** (when restocked) put it back automatically. They show as stock
  documents of type *Sale* / *Refund* with the invoice number as the reference.
- Sales are never blocked by stock: a till can sell an item the system thinks is out (the count was wrong).
  The stock goes **negative** and shows under that filter: count it and adjust.
- **Movements** is the full ledger: every in and out, the balance after it, the document and who posted it.

*Up to date with: Inventory + Sales modules, 2026-12-01.*
