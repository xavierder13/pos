# Store setup and access (administrator)

## First-time setup, in order

1. **Locations** (Settings → Locations): each store (type *store*) and warehouse (type *warehouse*), with a
   short code (MAIN, WH1) used on documents.
2. **Terminals** (Settings → Terminals): one per till. Code (on invoices, e.g. `T1`), name, the store it sells
   from, and the BIR **MIN**, **serial no.** and **PTU no.** when you have them.
   - Once a terminal has sales, its code, store, MIN, serial and PTU are locked (they belong to the invoices
     it issued). A new machine or a new permit = add a new terminal; deactivate the old one.
   - Its page shows the last invoice and refund numbers and the **accumulated sales / refunds** (a running
     total that never resets, as BIR requires).
3. **Categories**, then **Products**, then **opening stock** (Inventory → Receive, or ask for an import).
4. **Roles**, then **Users** (below).

## Users and roles

- **Users** (Settings → Administration → Users): name, email, roles, active. New users can be made to change
  their password at first sign-in. Deactivate people who leave (keeps their history).
- **Roles** hold **permissions**. A user can do something when any of their roles has its permission. The
  **Administrator** role can do everything.

Suggested roles (create them in Roles, then tick the permissions):

| Role | Permissions |
|---|---|
| Cashier | `register-use` |
| Supervisor | Cashier + `sale-list`, `sale-refund`, `sale-discount` |
| Store manager | Supervisor + `product-list`, `product-edit`, `category-list`, `inventory-list`, `inventory-receive`, `inventory-adjust`, `inventory-transfer`, `location-list`, `terminal-list` |
| Administrator | everything (built in) |

What each permission does:

| Permission | Allows |
|---|---|
| `register-use` | sell at the register (save sales, SC/PWD discount) |
| `sale-list` | see Sales and each sale's page |
| `sale-refund` | make refunds |
| `sale-discount` | give a manual % discount at the register |
| `product-*`, `category-*`, `location-*`, `terminal-*` | `-list` see · `-create` add · `-edit` change · `-delete` delete |
| `inventory-list` | see stock, documents, movements |
| `inventory-receive` / `-adjust` / `-transfer` | post that kind of stock document |
| `user-*`, `role-*`, `permission-list` | manage users and roles |
| `audit-trail-list` | see the Audit Trail and the history on record pages |
| `session-setting-edit` | change sign-out times |
| `approval-flow-edit`, `approval-list` | set up approval flows; see every approval request |

## Other settings

- **Session Settings**: sign out after N minutes idle, and after a maximum session length.
- **Approval Flows**: who must approve changes to a kind of record, in levels. Requests appear in
  **Back office → Approvals**; the bell shows new ones.
- **Audit Trail**: every change to users, roles, products, locations, terminals… and every refund: who,
  when, old and new values.

*Up to date with: Sales module, 2026-12-01.*
