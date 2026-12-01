# Sales and refunds

**Sell → Sales** (permission *sale-list*) lists every sales invoice (SI-…) and refund (RF-…) from every till,
newest first.

## Finding a sale

- **Search** by invoice number (`SI-000000124` or just `124`) or the SC/PWD holder's name.
- Filter by **type** (sale / refund), **terminal**, **dates**, or **SC / PWD only** (for the statutory
  discount report). Click a column header to sort by number, date or total.
- In the list the SC/PWD **ID number is masked** (••••2345); open the sale to see it in full. Treat it as
  personal data (Data Privacy Act): don't copy it elsewhere.

## A sale's page

Laid out like the invoice: the items (with the tax class each counted as, and the amount taken off), the
**totals** with the VAT breakdown, the **payments** (method, reference, change), the **SC/PWD details**, the
**terminal** (MIN, serial, PTU), its **refunds**, and its **history** (who refunded what, when).

A saved sale can't be edited or deleted. Fix mistakes with a refund.

## Making a refund

Needs the *sale-refund* permission.

1. Open the sale → **Refund**.
2. For each item, enter how many come back (up to what hasn't been refunded yet), or **Refund everything
   left**.
3. **Refund at**: a till of the store that made the sale (refunds can't be done at another store).
4. **Reason**: pick one (Damaged / defective, Wrong item…) or type your own.
5. **Money back by**: cash, card or e-wallet (+ reference).
6. **Put the goods back in stock**: leave on for sellable returns; turn off for damaged or expired goods.
7. **Refund**. The refund gets its own number (RF-…) and page, linked to the sale. The amount shown before
   saving is an estimate; the refund page has the exact one.

Good to know:

- An SC/PWD sale refunds with its discount: the customer gets back what they actually paid for those items.
- Refunding a sale in several parts adds up exactly to what was paid.
- The button shows **Fully refunded** when nothing is left.

*Up to date with: Sales module, 2026-12-01.*
