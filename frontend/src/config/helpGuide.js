// src/config/helpGuide.js
//
// The Help Center's user guide (same concept as the ERP's): one article per feature, grouped like the menu, plus
// an end-to-end walkthrough split into phases. Shown by pages/help (the Help Center) and components/HelpAssistant
// (the "?" drawer in the header, which offers the articles of the page you are on).
//
// Article = { id, category, title, summary,
//   path         the feature's page ("Open the page" button) — omit for general articles
//   routes       path prefixes this article helps with (the assistant matches the current URL); defaults to [path]
//   permissions  any one of them shows the article ([] / omitted = everyone; the Administrator sees all) — the same
//                names as config/menu.jsx, so nobody reads about a page they cannot open
//   keywords     extra words the search matches
//   intro        a sentence or two: what it is for
//   steps        what to do, in order · expected: what you should see · tips: rules, shortcuts, pitfalls
//   related      ids of other articles
//   stepsTitle   the steps card's title · parent: the article Back returns to · sections: a detailed guide's blocks
//                [{ title, intro, steps, expected, negative, tips }] }
// A step is text, or { title, text, to } — a row that opens article `to` (the walkthrough's phases).
// Text may use **bold**. Keep the wording in step with the screens (button and field names as they appear).

export const HELP_CATEGORIES = [
  { key: 'start', title: 'Getting started', description: 'How the POS works, finding your way and this help.' },
  { key: 'walkthrough', title: 'End-to-end walkthrough', description: 'One full store day, phase by phase, from setup to the Z reading and the reports.' },
  { key: 'register', title: 'Selling (Register)', description: 'Shifts, scanning, payments, senior/PWD, discounts, held and offline sales.' },
  { key: 'corrections', title: 'Returns, voids and shifts', description: 'Refunds, voids, cash in and out, X and Z readings.' },
  { key: 'inventory', title: 'Inventory', description: 'Stock on hand, receiving, adjustments, transfers, counts, lots and serials.' },
  { key: 'purchasing', title: 'Purchasing', description: 'Suppliers and purchase orders, from draft to received.' },
  { key: 'catalog', title: 'Catalog', description: 'Products, categories, modifiers and tax classes.' },
  { key: 'reports', title: 'Reports', description: 'The sales report, BIR exports and the dashboard.' },
  { key: 'setup', title: 'Store setup', description: 'Store details for invoices, terminals (tills) and locations.' },
  { key: 'admin', title: 'Administration', description: 'Users, roles, POS PINs, approvals, sessions and the audit trail.' },
  { key: 'faq', title: 'Troubleshooting', description: 'Messages you may see and what to do about them.' },
];

const ARTICLES = [
  // ── Getting started ──
  {
    id: 'how-it-works', category: 'start', title: 'How the POS works',
    summary: 'A store day in one picture: open a shift, sell, correct, close with a Z reading; the back office keeps stock and reports.',
    keywords: ['overview', 'introduction', 'concepts', 'bir', 'flow', 'day'],
    intro: 'The POS follows a real store day and the BIR rules for a registered machine: every sale is a numbered **Sales Invoice** from a till, and nothing is ever deleted.',
    steps: [
      '**Open a shift** on a till (terminal) with the opening cash float.',
      '**Sell** on the Register: scan or search items, apply senior/PWD or discounts, take cash, card, e-wallet or points.',
      '**Correct** with a **return** (a new numbered slip) or, while the shift is still open, a **void**.',
      '**Close the shift**: count the cash, see over/short, print the **Z reading**.',
      'The **back office** keeps stock (every sale moves it), purchasing, the catalog, reports and settings.',
    ],
    expected: [
      'Invoice numbers per till are gap-free and never reused, even for voided sales.',
      'Each till keeps a grand total that only goes up; each Z reading prints its beginning and ending value.',
      'Stock on hand changes with every sale, return, void, receipt, adjustment and count.',
    ],
    tips: ['Money is shown in pesos but stored to the centavo, so totals never drift.'],
    related: ['navigation', 'walkthrough', 'register-sell'],
  },
  {
    id: 'navigation', category: 'start', title: 'Finding your way around',
    routes: ['/', '/profile', '/notifications'],
    summary: 'The menu, page search (Ctrl+K), breadcrumbs, notifications and this help (F1).',
    keywords: ['menu', 'search', 'ctrl+k', 'shortcut', 'breadcrumb', 'profile', 'password', 'notifications', 'help', 'f1', 'dashboard'],
    intro: 'Everything you may use is in the left menu, one group per module: **Sales**, **Inventory**, **Purchasing**, **Catalog**, **Reports**, **Setup** and **Administration**. Only the group of the page you are on is open; click another to open it. Pages you have no permission for are hidden.',
    steps: [
      'Use the **left menu**: click a group to open it, then a page. **Open Register** at the top takes you to the full-screen sell screen.',
      'Press **Ctrl+K** and type part of a page name, for example "stock", to jump straight to it.',
      'The **breadcrumb** at the top shows where you are; click a part of it to go back up.',
      'The **bell** shows notifications such as approvals waiting for you.',
      'Your name at the top right opens **My Profile** (password and POS PIN) and **Sign out**.',
      'Click **?** in the header (or press **F1**) for help about the page you are on.',
    ],
    tips: ['You are signed out automatically after a period without activity; the administrator sets how long.'],
    related: ['how-it-works', 'pos-pin'],
  },

  // ── End-to-end walkthrough ──
  {
    id: 'walkthrough', category: 'walkthrough', title: 'End-to-end test: from setup to end-of-day close',
    summary: 'A test script for the whole POS: set up, open the day, sell, correct, close with a Z reading, check the back office and the speed.',
    keywords: ['test', 'testing', 'uat', 'script', 'phases', 'day', 'training', 'e2e', 'end to end'],
    intro: 'Follow the phases in order, as one store would on one day. **Click a phase** for its detailed guide: the steps, what you should see and what must be refused. Run **make seed-demo** first: the demo store is "Main Store" with till **MAIN01**.',
    stepsTitle: 'Phases',
    steps: [
      { title: 'Phase 1 – Setup', text: 'Store BIR details, the till\'s MIN / PTU, your supervisor PIN and a cashier account (as the admin).', to: 'e2e-setup' },
      { title: 'Phase 2 – Products and opening stock', text: 'Check the demo catalog and stock, add a product, receive stock.', to: 'e2e-catalog' },
      { title: 'Phase 3 – Open the day', text: 'Open the Register on MAIN01 with a ₱2,000.00 float (as the cashier).', to: 'e2e-open' },
      { title: 'Phase 4 – Selling', text: 'Cash, split card + GCash, VAT-exempt, senior/PWD, points, discounts, hold, pay out, offline.', to: 'e2e-selling' },
      { title: 'Phase 5 – Returns, voids and the X reading', text: 'Refund an item, void a sale, print a mid-shift reading.', to: 'e2e-corrections' },
      { title: 'Phase 6 – Close the shift (Z reading)', text: 'Count the cash ₱10.00 short on purpose and print the Z reading.', to: 'e2e-close' },
      { title: 'Phase 7 – Back office', text: 'Sales report vs the Z, BIR exports, stock, a purchase order, a stock count, the audit trail.', to: 'e2e-back-office' },
      { title: 'Phase 8 – Speed check', text: 'Time the everyday actions against their targets.', to: 'e2e-speed' },
    ],
    expected: [
      'The Z reading, the Sales report for the day and the e-journal export agree to the centavo.',
      'Stock on hand = opening stock − sold + returned + received ± counted.',
      'Every sale, return and void is in the journal; no invoice number is missing or used twice.',
    ],
    tips: ['Write down anything that does not match as you go: the phase, the step, what happened and what you expected.'],
    related: ['how-it-works', 'store-settings', 'register-sell', 'shift-close'],
  },
  {
    id: 'e2e-setup', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 1 – Setup',
    path: '/settings/store', permissions: ['store-setting-edit'],
    summary: 'Store BIR details, the till\'s machine details, your supervisor PIN and a cashier account.',
    keywords: ['setup', 'tin', 'branch', 'min', 'ptu', 'cashier', 'role', 'pin'],
    intro: 'Sign in as the **admin**. These details print on every invoice and reading; the cashier account lets you test what a cashier can and cannot do.',
    sections: [
      {
        title: '1.1 Store details',
        steps: [
          '**Setup → Store**: Registered name, Business style / trade name, Address, TIN (e.g. 123-456-789), Branch code (00000 for the head office).',
          'Leave VAT-registered on, VAT 12 %, Senior / PWD discount 20 %, Cashier discount limit 20 %. **Save**.',
        ],
        expected: ['A success message; reload the page and the values are still there.'],
        negative: ['Clear Registered name and save: it is refused with the field marked.'],
      },
      {
        title: '1.2 Locations and the till',
        steps: [
          '**Setup → Locations**: **MAIN** (store) and **WH1** (warehouse).',
          '**Setup → Terminals → MAIN01**: Machine ID (MIN), Serial no., PTU number with test values. **Save**.',
        ],
        expected: ['The terminal page shows the next invoice number and Next Z reading = 1.'],
      },
      {
        title: '1.3 Your supervisor PIN',
        steps: ['Your name (top right) → **My Profile** → POS PIN: a 4–8 digit PIN, twice, and your current password.'],
        expected: ['The POS PIN tag changes from Not set to **Set**.'],
        negative: ['Two PINs that don\'t match, or a wrong current password: refused.'],
      },
      {
        title: '1.4 A cashier account',
        steps: [
          '**Administration → Roles**: a role **Cashier** with only register-use, shift-use, shift-list, sale-list, sale-return, customer-list, customer-create.',
          '**Users → Add User**: cashier@pos.com, role Cashier.',
          'Sign out, sign in as the cashier, then back as the admin.',
        ],
        expected: ['As the cashier the menu shows only the **Sales** group (Register, Sales, Shifts, Customers).'],
        negative: ['As the cashier, type /settings/store in the address bar: a "no permission" page, not the settings.'],
        tips: ['Cashiers do not get sale-void or sale-discount-override: those stay with the supervisor, as in most stores.'],
      },
    ],
    related: ['store-settings', 'terminals', 'pos-pin', 'users-roles'],
  },
  {
    id: 'e2e-catalog', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 2 – Products and opening stock',
    path: '/products', permissions: ['product-list'],
    summary: 'Check the demo products and their stock, add one product and receive stock for it.',
    keywords: ['products', 'stock', 'receive', 'barcode', 'opening'],
    intro: 'Still as the **admin**. The demo has 17 products with opening stock at Main Store.',
    sections: [
      {
        title: '2.1 The demo catalog and stock',
        steps: [
          '**Catalog → Products**: Americano ₱120.00, Eggs (1 dozen) ₱135.00 (VAT-exempt) and the others.',
          '**Inventory → Stock**, location Main Store. Write down **Ensaymada** and **Eggs (1 dozen)**: you check them in phase 7.',
        ],
        expected: ['The stocked products (10 of the 17) show quantities at Main Store. Drinks, cooked dishes and services are made to order and don\'t track stock, so they are not listed.'],
      },
      {
        title: '2.2 A new product with stock',
        steps: [
          '**Catalog → Products → Add Product**: Test Biscuit, barcode **4800000009999**, price ₱25.00, VATable, category Grocery.',
          '**Inventory → Stock** → **Receive**: 20 × Test Biscuit into Main Store.',
        ],
        expected: ['Test Biscuit shows 20 on hand; **Inventory → Movements** shows the receipt with its document.'],
        negative: ['Add a second product with the same barcode: refused.'],
      },
    ],
    related: ['products', 'stock', 'stock-documents'],
  },
  {
    id: 'e2e-open', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 3 – Open the day',
    path: '/register', permissions: ['register-use'],
    summary: 'Open the Register on till MAIN01 with a ₱2,000.00 float.',
    keywords: ['open shift', 'float', 'register', 'terminal'],
    intro: 'Sign in as the **cashier** from here to the end of phase 6; use the admin only where a step says supervisor.',
    sections: [
      {
        title: '3.1 Open the register and a shift',
        steps: [
          '**Sales → Register**: the register opens full screen.',
          'First time on this computer: pick the Terminal **MAIN01** at the top.',
          '**Open shift** with an Opening float of ₱2,000.00.',
        ],
        expected: [
          'The product grid and an empty Current sale ("No items yet").',
          'The top bar shows **Shift #…**: it holds pay in / out, the X reading and closing. **More** holds Return / refund, Reprint and the printer.',
        ],
        tips: ['Shortcuts: **F2** search / scan · **F4** customer · **F8** hold · **F9** pay.'],
      },
    ],
    related: ['register-shift', 'register-sell'],
  },
  {
    id: 'e2e-selling', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 4 – Selling',
    path: '/register', permissions: ['register-use'],
    summary: 'Cash, split card + e-wallet, VAT-exempt, senior/PWD, loyalty, discounts, hold, pay out and an offline sale.',
    keywords: ['sell', 'cash', 'card', 'gcash', 'senior', 'pwd', 'discount', 'hold', 'offline', 'points'],
    intro: 'Type a barcode in Scan a barcode or search products and press Enter (a USB scanner does the same), or type part of a name.',
    sections: [
      {
        title: '4.1 A plain cash sale',
        steps: [
          'Scan Americano (**4800000000011**) twice and Ensaymada (**4800000000059**) once.',
          '**F9** → Amount tendered ₱500.00 → complete.',
        ],
        expected: [
          'Total **₱325.00**, change **₱175.00**.',
          'A **SALES INVOICE** numbered **MAIN01-00000001** (or the next number) with VATable sales ₱290.18 and VAT ₱34.82, and the MIN / S/N / PTU from phase 1.',
        ],
        tips: ['Note how long **Pay → receipt** takes: it should be under a second.'],
      },
      {
        title: '4.2 Split payment: card and e-wallet',
        steps: [
          'Chicken Adobo Rice (₱285.00) + Iced Tea (₱95.00) = ₱380.00.',
          'Pay ₱200.00 by **card** with a reference number, then ₱180.00 by **e-wallet** (GCash) with a reference.',
        ],
        expected: ['The invoice lists both payments with their references; no change due.'],
        negative: ['Try to complete with less than the total paid: the sale cannot be completed.'],
      },
      {
        title: '4.3 A VAT-exempt item',
        steps: ['Sell Eggs (1 dozen) ₱135.00 and Whole Milk 1L ₱115.00.'],
        expected: ['Eggs shows **(VE)**; VAT-exempt sales ₱135.00, VATable sales ₱102.68, VAT ₱12.32.'],
      },
      {
        title: '4.4 Senior citizen / PWD',
        steps: [
          'Add Americano and Eggs, then **SC/PWD**: Senior, ID **SC-12345**, name **Juan Dela Cruz**. **Apply**.',
          'Pay cash.',
        ],
        expected: [
          'Americano ₱120.00 → ₱107.14 without VAT → **₱85.71** after 20 %. Eggs (already VAT-exempt) → **₱108.00**. Total about **₱193.71**.',
          'The invoice shows the ID number, the name and a signature line.',
        ],
        negative: ['Apply SC/PWD without an ID number or name: refused.'],
      },
      {
        title: '4.5 Customer and loyalty points',
        steps: [
          '**F4** → **New customer**: a name and mobile number. Sell ₱300.00 of items, pay cash.',
          'Next sale for the same customer: pay part with Points.',
        ],
        expected: ['The customer earns 3 points (₱100 = 1 point); spending them lowers the balance (1 point = ₱1).'],
        negative: ['Use more points than the customer has: refused ("… has N points").'],
      },
      {
        title: '4.6 Discounts and supervisor approval',
        steps: [
          '**Discount** → 10 %.',
          'Change it to 30 %: a Supervisor PIN box appears. Type the admin\'s PIN and pay.',
        ],
        expected: ['10 % applies at once; at 30 % the sale completes with the PIN, and the sale record names the approver.'],
        negative: ['30 % with a wrong PIN: the sale is refused with a clear message.'],
      },
      {
        title: '4.7 Hold and resume',
        steps: ['Add two items, **F8**. Sell something else and complete it. **Held → Resume**, then pay.'],
        expected: ['After F8 the sale is empty and Held shows 1; resuming brings the two items back.'],
      },
      {
        title: '4.8 Pay out',
        steps: ['**Shift #…** → **Pay in / out**: out ₱150.00, reason "Ice delivery".'],
        expected: ['Recorded; it shows on the X and Z readings as cash out.'],
        negative: ['A pay out without a reason: refused.'],
      },
      {
        title: '4.9 Offline sale (optional)',
        steps: [
          'Stop the API: docker stop pos_api_nginx. Sell Bottled Water, pay cash → **Save offline**.',
          'Start it again: docker start pos_api_nginx. **Offline sales → Send now**.',
        ],
        expected: ['Offline sales shows 1 waiting; once sent the sale gets its invoice number and the outbox is empty.'],
      },
    ],
    related: ['register-sell', 'register-payments', 'register-senior-pwd', 'register-discount', 'register-hold', 'register-offline', 'pay-in-out'],
  },
  {
    id: 'e2e-corrections', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 5 – Returns, voids and the X reading',
    path: '/sales', permissions: ['sale-list', 'sale-return'],
    summary: 'Refund one item, void a sale as the supervisor, and print a mid-shift X reading.',
    keywords: ['return', 'refund', 'void', 'x reading'],
    sections: [
      {
        title: '5.1 Return / refund',
        steps: [
          'Register → **More → Return / refund** → the invoice number of sale 4.1 → **Check**.',
          'Return **1 Ensaymada**, reason "Wrong order", supervisor PIN.',
        ],
        expected: ['A **RETURN / REFUND SLIP** numbered **MAIN01-R…**, ₱85.00 refunded, "For invoice" = the original number; the Ensaymada goes back into stock.'],
        negative: ['Return the same invoice\'s Ensaymada again (only 1 was sold): refused ("Only 0 of Ensaymada can be returned.").'],
      },
      {
        title: '5.2 Void',
        steps: ['As the **admin**: **Sales → Sales**, open sale 4.2 → **Void**, reason "Test void" → **Void sale**.'],
        expected: [
          'The sale shows Voided, by whom and when; a reprint shows **VOIDED**.',
          'Its number is not reused: the next sale takes the next number.',
        ],
        negative: [
          'As the cashier there is no Void action (no sale-void permission).',
          'Void sale 4.1, which had a return in 5.1: refused ("Items of this sale were returned").',
        ],
      },
      {
        title: '5.3 X reading',
        steps: ['Register → **Shift #…** → **Print X reading**.'],
        expected: ['Gross sales, discounts (senior/PWD apart), returns, voids, payments by method, cash expected = float + cash sales − refunds − pay outs. The shift stays open.'],
      },
    ],
    related: ['returns', 'voids', 'x-reading'],
  },
  {
    id: 'e2e-close', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 6 – Close the shift (Z reading)',
    path: '/shifts', permissions: ['shift-list'],
    summary: 'Count the cash ₱10.00 short on purpose, close the shift and check the Z reading.',
    keywords: ['z reading', 'close shift', 'cash count', 'over', 'short', 'end of day'],
    sections: [
      {
        title: '6.1 Count and close',
        steps: [
          'Register → **Shift #…** → **Close shift**. Counted cash: **₱10.00 less** than expected.',
          '**Close shift & print Z**.',
        ],
        expected: [
          '"Short ₱10.00" shows before you confirm.',
          'Z reading no. 1: beginning and ending grand totals, the invoice range, voids and returns apart, the ₱10.00 short.',
        ],
        negative: ['Try to sell after closing: the register asks you to open a new shift first.'],
      },
      {
        title: '6.2 Check the Z (as the admin)',
        steps: [
          '**Sales → Shifts**: open the closed shift.',
          '**Setup → Terminals → MAIN01**.',
          'Try to void a sale of the closed shift.',
        ],
        expected: [
          'The shift shows counted cash and the short; its Z reading opens again.',
          'Next Z reading = 2; the grand total went up by the day\'s net sales.',
        ],
        negative: ['The void is refused: after the Z reading, corrections are returns.'],
      },
    ],
    related: ['shift-close', 'voids'],
  },
  {
    id: 'e2e-back-office', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 7 – Back office',
    path: '/reports/sales', permissions: ['report-view'],
    summary: 'The sales report against the Z, BIR exports, stock, a purchase order, a stock count and the audit trail.',
    keywords: ['report', 'export', 'e-journal', 'stock', 'purchase order', 'count', 'audit'],
    intro: 'As the **admin**.',
    sections: [
      {
        title: '7.1 Sales report and exports',
        steps: [
          '**Reports → Sales report**, Today.',
          'Open the Products, Categories, Days and Senior / PWD tabs.',
          'Export the **e-journal** and **daily sales** CSVs.',
        ],
        expected: [
          'Net sales, VAT and discounts equal the Z reading; Senior / PWD (1) lists the sale from 4.4 with its ID.',
          'The e-journal has every sale, return and void with MIN, cashier and approver.',
        ],
      },
      {
        title: '7.2 Stock',
        steps: ['**Inventory → Stock** (Main Store), then **Inventory → Movements**.'],
        expected: [
          'Ensaymada = the number from phase 2 − 1 sold + 1 returned. Eggs = the number from phase 2 − 2 sold (4.3, 4.4; count any others you sold), then + 24 after 7.3.',
          'One movement per sale, return and void, each pointing to its document.',
        ],
      },
      {
        title: '7.3 Purchase order',
        steps: [
          '**Purchasing → Purchase orders → New order**: a supplier, 24 × Eggs → **Save draft** → **Mark as ordered**.',
          '**Receive** → **Post receipt**.',
        ],
        expected: ['Eggs +24 at Main Store; the order shows it as received.'],
        negative: ['Receive more than is still due on the order: refused ("Only … is still to receive").'],
      },
      {
        title: '7.4 Stock count',
        steps: [
          '**Inventory → Stock counts → New count** for Main Store → **Make count sheet**.',
          'Count Test Biscuit as 18 (the system says 20) → **Post count**.',
        ],
        expected: ['A −2 adjustment in Movements; Test Biscuit = 18.'],
      },
      {
        title: '7.5 Audit trail',
        steps: ['**Administration → Audit Trail**.'],
        expected: ['Your settings changes, the void and the PIN override, each with who and when.'],
      },
    ],
    related: ['sales-report', 'stock', 'purchase-orders', 'stock-counts', 'audit-trail'],
  },
  {
    id: 'e2e-speed', category: 'walkthrough', parent: 'walkthrough', title: 'Phase 8 – Speed check',
    summary: 'Time the everyday actions against their targets and note anything slow.',
    keywords: ['speed', 'performance', 'slow', 'response', 'timing', 'load'],
    intro: 'Open the browser\'s Network tab (F12 → Network) for exact numbers, or use a stopwatch. Repeat each action three times and note the slowest. Time the **second** visit: the first load after a restart is slower while the dev server builds the pages.',
    sections: [
      {
        title: '8.1 Targets',
        steps: [
          'Sign in → the dashboard shows: **under 2 s**.',
          'Open the Register (already signed in): **under 2 s**.',
          'Scan an item → the line appears: **under 0.3 s**.',
          'Search "ad" → results: **under 0.5 s**.',
          'Pay (cash) → receipt: **under 1 s**.',
          '10 items scanned quickly in a row: **none lost**, under 3 s.',
          'Sales list → open a sale: **under 1 s**.',
          'Sales report, Today: **under 1.5 s**.',
          'Close shift → Z reading: **under 2 s**.',
          'Products list, search a name: **under 1 s**.',
        ],
        expected: ['Measured on 2026-12-02 on the development machine: sign-in 0.46 s (password checking is slow on purpose), every other server call 0.05–0.08 s.'],
        tips: [
          'If something is slow, note the action, the time and (from the Network tab) which request was slow.',
          'The production build is faster than the dev server for page loads; server times are the same.',
        ],
      },
    ],
    related: ['walkthrough', 'errors'],
  },

  // ── Selling (Register) ──
  {
    id: 'register-shift', category: 'register', title: 'Open the register and a shift',
    path: '/register', permissions: ['register-use'],
    summary: 'Pick the till, count the opening float and open a shift before the first sale.',
    keywords: ['open shift', 'float', 'terminal', 'till', 'start'],
    intro: 'A shift is one cashier\'s session on one till: it holds the cash, the sales and the readings.',
    steps: [
      '**Open Register** (top of the menu) or **Sales → Register**.',
      'Pick the Terminal (till) at the top. The browser remembers it.',
      'Count the cash in the drawer and enter it as the Opening float. **Open shift**.',
    ],
    expected: ['The product grid and an empty sale. The top bar shows **Shift #…**.'],
    tips: ['One open shift per till. Finish or hold the current sale before switching tills.'],
    related: ['register-sell', 'shift-close'],
  },
  {
    id: 'register-sell', category: 'register', title: 'Ring up a sale',
    path: '/register', permissions: ['register-use'],
    summary: 'Scan or search items, change quantities, then pay.',
    keywords: ['scan', 'barcode', 'search', 'quantity', 'item', 'checkout', 'shortcut', 'f2', 'f9'],
    steps: [
      'Scan a barcode, or type part of a name or SKU in Scan a barcode or search products (**F2**) and press Enter.',
      'Or tap a product in the grid; filter it by category.',
      'Change a line\'s quantity or **Remove** it in Current sale.',
      'Press **Pay** (**F9**) to take payment.',
    ],
    expected: ['Subtotal, Total and the VAT breakdown update with every line.'],
    tips: [
      'Shortcuts: **F2** search · **F4** customer · **F8** hold · **F9** pay.',
      'Products with options (size, add-ons) ask for them; products tracked by serial number ask for the serial.',
    ],
    related: ['register-payments', 'register-hold', 'register-discount'],
  },
  {
    id: 'register-payments', category: 'register', title: 'Take payment: cash, card, e-wallet, points',
    path: '/register', permissions: ['register-use'],
    summary: 'One or several payments per sale; the receipt prints when the sale completes.',
    keywords: ['payment', 'cash', 'card', 'gcash', 'maya', 'qr', 'ewallet', 'split', 'change', 'tender', 'reference', 'receipt'],
    steps: [
      '**Pay** (**F9**) opens Take payment.',
      'Choose the method and enter the Amount tendered. For card and e-wallet, enter the **reference number** from the terminal or the customer\'s app.',
      'To split, enter part with one method, then the rest with another.',
      'With a customer on the sale, Points can pay part (1 point = ₱1 by default).',
      'Complete the sale: the invoice prints and the next sale starts.',
    ],
    expected: ['Change due for cash; the invoice lists every payment with its reference.'],
    tips: ['**More → Reprint** prints the last receipt again, marked **REPRINT**.'],
    related: ['register-sell', 'register-customers', 'register-printer'],
  },
  {
    id: 'register-senior-pwd', category: 'register', title: 'Senior citizen and PWD discount',
    path: '/register', permissions: ['register-use'],
    summary: 'The 20 % statutory discount with VAT exemption, on qualifying items, with the ID recorded.',
    keywords: ['senior', 'pwd', 'sc', 'statutory', 'discount', 'vat exempt', 'ra 9994', 'ra 10754', 'id'],
    intro: 'By law (RA 9994, RA 10754) a senior citizen or PWD gets 20 % off qualifying goods **and** pays no VAT on them.',
    steps: [
      'Add the items, then **SC/PWD**.',
      'Choose Senior or PWD, enter the ID number and the Name on the ID. **Apply**.',
      'Pay as usual. Ask the customer to sign the invoice.',
    ],
    expected: [
      'Each qualifying line: VAT removed first (price ÷ 1.12), then 20 % off. ₱120.00 → ₱107.14 → ₱85.71.',
      'The invoice shows the ID number, the name and a signature line; the sale appears on the Sales report\'s Senior / PWD tab.',
    ],
    tips: ['Only products marked **SC/PWD** in the catalog qualify. If none do, the register says so.'],
    related: ['products', 'sales-report', 'store-settings'],
  },
  {
    id: 'register-discount', category: 'register', title: 'Discounts and supervisor approval',
    path: '/register', permissions: ['register-use'],
    summary: 'A % discount on the whole sale; above the cashier limit a supervisor enters their POS PIN.',
    keywords: ['discount', 'override', 'supervisor', 'pin', 'manager', 'approval', 'limit'],
    steps: [
      '**Discount** → pick a percentage or type Other %.',
      'Above the store\'s Cashier discount limit (20 % by default) a Supervisor PIN box appears: a supervisor types their POS PIN.',
      '**Remove discount** takes it off.',
    ],
    expected: ['The sale records who approved the discount; it shows in the e-journal and the audit trail.'],
    tips: ['The PIN is checked when the sale completes; a wrong PIN refuses the sale with a message.'],
    related: ['pos-pin', 'store-settings'],
  },
  {
    id: 'register-customers', category: 'register', title: 'Customers and loyalty points',
    path: '/register', routes: ['/register', '/customers'], permissions: ['register-use', 'customer-list'],
    summary: 'Attach a customer to a sale to earn and spend points, or to print their TIN.',
    keywords: ['customer', 'loyalty', 'points', 'tin', 'walk-in', 'f4'],
    steps: [
      '**F4** (or Walk-in) → search by name, mobile number or code, or **New customer**.',
      'Complete the sale: points are earned (₱100 = 1 point by default).',
      'To spend points, choose Points in Take payment.',
      '**Sales → Customers** lists them; open one for its details and points.',
    ],
    tips: ['Customer details fall under the Data Privacy Act: collect only what you need.'],
    related: ['register-payments', 'store-settings'],
  },
  {
    id: 'register-hold', category: 'register', title: 'Hold and resume a sale',
    path: '/register', permissions: ['register-use'],
    summary: 'Park a sale (F8) while you serve the next customer, then resume it.',
    keywords: ['hold', 'park', 'resume', 'held', 'f8', 'ticket'],
    steps: [
      '**F8** or **Hold**: the sale is parked and the screen is cleared.',
      '**Held** lists the parked sales: **Resume** one, or **Discard** it.',
    ],
    tips: ['Held sales are kept on the server, so they survive a page reload.'],
    related: ['register-sell'],
  },
  {
    id: 'register-offline', category: 'register', title: 'Selling while offline',
    path: '/register', permissions: ['register-use'],
    summary: 'If the connection drops, sales are saved on this computer and sent when it comes back.',
    keywords: ['offline', 'internet', 'outbox', 'sync', 'connection', 'save offline', 'send now'],
    steps: [
      'When the server cannot be reached, Take payment offers **Save offline**.',
      '**Offline sales** lists what is waiting; **Send now** sends them (it also retries by itself).',
      'A sale the server refuses (for example a wrong PIN) shows as Refused: fix it and **Try again**, or **Discard**.',
    ],
    expected: ['An offline sale gets its invoice number when it is sent, so numbers stay gap-free.'],
    tips: ['Don\'t clear the browser data while sales are waiting in the outbox.'],
    related: ['register-payments', 'errors'],
  },
  {
    id: 'register-printer', category: 'register', title: 'Receipt printer and cash drawer',
    path: '/register', permissions: ['register-use'],
    summary: 'Connect the till\'s receipt printer and drawer through the local print agent.',
    keywords: ['printer', 'receipt', 'drawer', 'esc/pos', 'agent', '80mm', 'print'],
    steps: [
      'Install and start the print agent on the till (see agent/README.md).',
      'Register → **More → Printer & cash drawer**: enter the agent address (e.g. http://127.0.0.1:9120), **Test**, **Save**.',
      '**Open drawer** opens the drawer without a sale (it is logged).',
    ],
    tips: ['Without the agent, receipts print through the browser\'s print dialog.'],
    related: ['register-payments'],
  },

  // ── Returns, voids and shifts ──
  {
    id: 'returns', category: 'corrections', title: 'Return and refund',
    path: '/register', routes: ['/register', '/sales'], permissions: ['sale-return'],
    summary: 'Refund some or all items of an invoice: a new numbered return slip, approved by a supervisor.',
    keywords: ['return', 'refund', 'exchange', 'credit', 'slip'],
    steps: [
      'Register → **More → Return / refund**.',
      'Type the invoice number (e.g. MAIN01-00000012) and **Check**.',
      'Choose the items and quantities, a Reason, and the Supervisor PIN.',
      'Refund the customer.',
    ],
    expected: ['A **RETURN / REFUND SLIP** numbered **MAIN01-R…** linked to the invoice; the items go back into stock.'],
    tips: ['Returns are the only correction after a shift\'s Z reading: the original invoice is never changed.'],
    related: ['voids', 'sales-list'],
  },
  {
    id: 'voids', category: 'corrections', title: 'Void a sale',
    path: '/sales', permissions: ['sale-void'],
    summary: 'Cancel a sale made in error, only while its shift is still open.',
    keywords: ['void', 'cancel', 'mistake', 'error'],
    steps: [
      '**Sales → Sales**, open the sale.',
      '**Void**, type the Reason, **Void sale**.',
    ],
    expected: [
      'The sale shows Voided, by whom and when; reprints show **VOIDED**; its items go back into stock.',
      'Its number is kept (BIR journal), never reused.',
    ],
    tips: ['After the shift\'s Z reading a void is refused: make a return instead.'],
    related: ['returns', 'shift-close'],
  },
  {
    id: 'pay-in-out', category: 'corrections', title: 'Cash in and out of the drawer',
    path: '/register', permissions: ['shift-use'],
    summary: 'Record cash added (change fund) or taken out (small purchases) during a shift.',
    keywords: ['pay in', 'pay out', 'cash out', 'petty cash', 'change fund', 'drawer'],
    steps: ['Register → **Shift #…** → **Pay in / out**: the type, the amount and a reason. **Record**.'],
    expected: ['It counts in the cash expected and shows on the X and Z readings.'],
    related: ['x-reading', 'shift-close'],
  },
  {
    id: 'x-reading', category: 'corrections', title: 'X reading (mid-shift)',
    path: '/register', routes: ['/register', '/shifts'], permissions: ['shift-use', 'shift-list'],
    summary: 'A snapshot of the shift so far, without closing it.',
    keywords: ['x reading', 'mid shift', 'snapshot', 'reading'],
    steps: ['Register → **Shift #…** → **Print X reading**.'],
    expected: ['Gross sales, discounts (senior/PWD apart), returns, voids, payments by method and the cash expected.'],
    related: ['shift-close'],
  },
  {
    id: 'shift-close', category: 'corrections', title: 'Close the shift and the Z reading',
    path: '/shifts', routes: ['/shifts', '/register'], permissions: ['shift-use', 'shift-list'],
    summary: 'Count the cash, see over or short, and print the Z reading that ends the shift.',
    keywords: ['z reading', 'close', 'end of day', 'cash count', 'over', 'short', 'cash up', 'grand total', 'denomination', 'bills', 'coins', 'blind'],
    steps: [
      'Register → **Shift #…** → **Close shift**.',
      '**Count by bill and coin**: enter how many of each (₱1000 … 1¢; Enter moves to the next). The total adds itself up. Or switch to **Enter the total**.',
      'Over or short shows at once (not with blind close: then it shows on the Z reading). Add Notes if needed.',
      '**Close shift & print Z**.',
      '**Sales → Shifts** lists every shift; open one for its X or Z reading again.',
    ],
    expected: ['The Z reading: its number, beginning and ending grand totals, the invoice range, voids and returns apart, over/short.'],
    tips: [
      'After the Z reading the shift\'s totals never change: corrections are returns.',
      'The count by bill and coin prints on the Z reading and shows on the shift (Sales → Shifts → the shift).',
      '**Blind close** (Setup → Store): the cashier doesn\'t see the expected cash or the cash sales before counting; supervisors with the Shifts list still do.',
    ],
    related: ['x-reading', 'voids', 'sales-report', 'store-settings'],
  },
  {
    id: 'sales-list', category: 'corrections', title: 'Find a sale',
    path: '/sales', permissions: ['sale-list', 'sale-return'],
    summary: 'Search invoices and returns, open one, reprint or void it.',
    keywords: ['sales', 'invoice', 'receipt', 'reprint', 'search', 'history'],
    steps: ['**Sales → Sales**: find the sale, open it for its lines, payments, returns and actions (reprint, void).'],
    related: ['voids', 'returns'],
  },

  // ── Inventory ──
  {
    id: 'stock', category: 'inventory', title: 'Stock on hand',
    path: '/inventory/stock', permissions: ['inventory-list'],
    summary: 'Quantities and value per location; receive, adjust and transfer from here.',
    keywords: ['stock', 'inventory', 'on hand', 'quantity', 'value', 'receive', 'adjust', 'transfer'],
    steps: [
      '**Inventory → Stock**, choose a Location.',
      '**Receive** stock in, **Adjust** it (damage, expiry, found) or **Transfer** it to another location.',
      '**History** on a row shows its movements.',
    ],
    tips: ['Sales can take stock below zero rather than stop a customer at the till; check negatives and count them.'],
    related: ['stock-documents', 'movements', 'stock-counts'],
  },
  {
    id: 'stock-documents', category: 'inventory', title: 'Stock documents',
    path: '/inventory/documents', permissions: ['inventory-list'],
    summary: 'Every receipt, adjustment and transfer as a numbered document.',
    keywords: ['document', 'receipt', 'adjustment', 'transfer', 'opening'],
    steps: ['**Inventory → Stock documents**: open one for its lines, lots and who posted it.'],
    related: ['stock', 'movements'],
  },
  {
    id: 'movements', category: 'inventory', title: 'Stock movements',
    path: '/inventory/movements', permissions: ['inventory-list'],
    summary: 'The ledger: one line per change of stock, with the document that caused it.',
    keywords: ['movements', 'ledger', 'history', 'audit'],
    steps: ['**Inventory → Movements**: filter by product, location or type.'],
    related: ['stock'],
  },
  {
    id: 'lots-serials', category: 'inventory', title: 'Lots, expiry and serial numbers',
    path: '/inventory/lots', permissions: ['inventory-list'],
    summary: 'Batches with expiry dates (sold first-expiry-first-out) and serial-numbered items.',
    keywords: ['lot', 'batch', 'expiry', 'fefo', 'serial', 'imei'],
    steps: [
      'Turn on lot or serial tracking on the product.',
      'Receiving asks for the lot and expiry, or the serial numbers.',
      '**Inventory → Lots & serials** shows what is on hand and when it expires.',
    ],
    related: ['products', 'stock'],
  },
  {
    id: 'stock-counts', category: 'inventory', title: 'Stock count',
    path: '/inventory/counts', permissions: ['inventory-list'],
    summary: 'Count a location (or one category), then post the differences as one adjustment.',
    keywords: ['count', 'physical', 'cycle count', 'inventory count', 'variance'],
    steps: [
      '**Inventory → Stock counts → New count**: Location, optionally a Category → **Make count sheet**.',
      'Enter what you counted; **Save** as you go.',
      '**Post count**.',
    ],
    expected: ['One adjustment for the differences; stock now equals what was counted.'],
    related: ['stock'],
  },

  // ── Purchasing ──
  {
    id: 'purchase-orders', category: 'purchasing', title: 'Purchase orders',
    path: '/purchasing/orders', permissions: ['purchase-order-list'],
    summary: 'Order from a supplier, then receive all or part of it into stock.',
    keywords: ['purchase order', 'po', 'order', 'receive', 'supplier', 'restock'],
    steps: [
      '**Purchasing → Purchase orders → New order**: Supplier, Deliver to, Expected, lines with **Add product**. **Save draft**.',
      '**Mark as ordered** when it is sent to the supplier.',
      'When goods arrive: **Receive** → quantities (part is fine) → **Post receipt**.',
    ],
    expected: ['Stock goes up at Deliver to; the order shows what is received and what is still due.'],
    related: ['suppliers', 'stock'],
  },
  {
    id: 'suppliers', category: 'purchasing', title: 'Suppliers',
    path: '/suppliers', permissions: ['supplier-list'],
    summary: 'The companies you buy from.',
    keywords: ['supplier', 'vendor'],
    steps: ['**Purchasing → Suppliers → Add Supplier**.'],
    related: ['purchase-orders'],
  },

  // ── Catalog ──
  {
    id: 'products', category: 'catalog', title: 'Products',
    path: '/products', permissions: ['product-list'],
    summary: 'What you sell: price, barcode, tax class, senior/PWD eligibility, tracking.',
    keywords: ['product', 'item', 'price', 'barcode', 'sku', 'vat', 'exempt', 'zero rated', 'tax class', 'unit', 'pack', 'box', 'case', 'uom'],
    steps: [
      '**Catalog → Products → Add Product**: name, SKU, barcode, category, price (VAT-inclusive).',
      'Tax class: **VATable**, **VAT-exempt** (e.g. fresh eggs, rice) or **zero-rated**.',
      'Tick **SC/PWD** if the senior/PWD discount applies to it.',
      '**Selling units → Add a unit** to sell by pack, box or case too: its name (e.g. Box), how many base units it holds (12), its own barcode and price (empty = that many times the piece price).',
    ],
    expected: ['At the register, scanning a unit\'s barcode adds that unit at its price; tapping the product asks which unit. Stock always moves in the base unit (a box of 12 takes 12).'],
    tips: [
      'Changing a price never changes past sales: each sale keeps the price it was sold at.',
      'Products sold by lot or serial number are sold in their base unit only.',
      'Connected to the ERP: an item\'s units of measure come in as selling units (their price stays yours to set).',
    ],
    related: ['categories', 'modifiers', 'register-senior-pwd'],
  },
  {
    id: 'categories', category: 'catalog', title: 'Categories',
    path: '/categories', permissions: ['category-list'],
    summary: 'Groups of products for the register grid, reports and counts.',
    keywords: ['category', 'group'],
    steps: ['**Catalog → Categories → Add Category**.'],
    related: ['products'],
  },
  {
    id: 'modifiers', category: 'catalog', title: 'Modifiers (options and add-ons)',
    path: '/modifier-groups', permissions: ['modifier-group-list'],
    summary: 'Choices asked at the till, such as size or extra shot, with or without a price.',
    keywords: ['modifier', 'option', 'add-on', 'size', 'variant'],
    steps: [
      '**Catalog → Modifiers → Add Modifier Group**: Name, options with **Add option**, At least / At most choices.',
      'Attach the group to products.',
    ],
    related: ['products'],
  },

  // ── Reports ──
  {
    id: 'sales-report', category: 'reports', title: 'Sales report and BIR exports',
    path: '/reports/sales', permissions: ['report-view'],
    summary: 'Sales, returns, voids, VAT and payments for any period; e-journal and daily sales exports.',
    keywords: ['report', 'sales', 'vat', 'export', 'csv', 'e-journal', 'journal', 'daily sales', 'bir', 'senior'],
    steps: [
      '**Reports → Sales report**: a range (Today, This month …), optionally a location or till.',
      'Tabs: Products, Categories, Days, Senior / PWD; Cashiers and Payments summaries.',
      'Export the **e-journal** (every document) or **daily sales** (per till: invoice range, grand totals, VAT).',
    ],
    expected: ['For a closed day the totals equal the Z readings.'],
    related: ['shift-close', 'register-senior-pwd'],
  },

  // ── Store setup ──
  {
    id: 'store-settings', category: 'setup', title: 'Store settings (what prints on invoices)',
    path: '/settings/store', permissions: ['store-setting-edit'],
    summary: 'Registered name, TIN, VAT status and rates, receipt lines, discount limit, loyalty.',
    keywords: ['store', 'settings', 'tin', 'vat', 'non-vat', 'branch', 'receipt', 'header', 'footer', 'loyalty', 'limit', 'blind close'],
    steps: [
      '**Setup → Store**: Registered name, Business style / trade name, Address, TIN, Branch code.',
      'VAT-registered on (12 %) or off (non-VAT: invoices show NON-VAT REG TIN and no VAT lines).',
      'Senior / PWD discount, Cashier discount limit, receipt header and footer, loyalty points.',
    ],
    tips: [
      'These print on every invoice and reading from now on; past invoices keep what they printed.',
      '**Blind close**: cashiers count the drawer without seeing what it should hold; the Z shows over / short after the close.',
    ],
    related: ['shift-close', 'terminals', 'register-senior-pwd', 'register-discount'],
  },
  {
    id: 'terminals', category: 'setup', title: 'Terminals (tills)',
    path: '/terminals', permissions: ['terminal-list'],
    summary: 'Each till: its code, location and BIR machine details (MIN, serial, PTU).',
    keywords: ['terminal', 'till', 'register', 'min', 'machine', 'serial', 'ptu', 'grand total'],
    steps: [
      '**Setup → Terminals → Add Terminal**: code (prints in invoice numbers), name, location.',
      'Fill in Machine ID (MIN), Serial no., PTU number from the BIR permit.',
    ],
    expected: ['The terminal page shows its next invoice and Z numbers and its grand total.'],
    related: ['store-settings', 'locations'],
  },
  {
    id: 'locations', category: 'setup', title: 'Locations (stores and warehouses)',
    path: '/locations', permissions: ['location-list'],
    summary: 'Places that hold stock: stores (with tills) and warehouses.',
    keywords: ['location', 'store', 'warehouse', 'branch', 'bir', 'branch code', 'rdo', 'registered address', 'erp store code'],
    steps: [
      '**Setup → Locations → Add Location**: code, name, type, address.',
      'For a store registered as its own BIR branch: **BIR branch code** (the TIN\'s branch part, e.g. 00001) and its registered **Address**.',
    ],
    expected: ['Invoices, return slips and X / Z readings of that store\'s tills print its branch code and address; empty fields print the store-wide ones (Setup → Store).'],
    tips: ['A printed invoice keeps the branch details it was issued under: reprints don\'t change if the location is edited later.'],
    related: ['terminals', 'stock', 'store-settings', 'erp-connection'],
  },

  // ── Administration ──
  {
    id: 'users-roles', category: 'admin', title: 'Users and roles',
    path: '/administration/users', routes: ['/administration/users', '/administration/roles', '/administration/permissions'],
    permissions: ['user-list', 'role-list'],
    summary: 'Who can sign in, and what each role may do.',
    keywords: ['user', 'role', 'permission', 'cashier', 'supervisor', 'access'],
    steps: [
      '**Administration → Roles**: a role per job (Cashier, Supervisor, Stock clerk) with its permissions.',
      '**Users → Add User**: name, email, password, role(s).',
      'Password expiry on the same form: tick **Password never expires**, or type the days in **Password expires within** (blank = the default from Session Settings).',
    ],
    expected: ['When a password expires, the user can still sign in but sees only **Set a new password** until they choose a different one (someone already signed in, e.g. a cashier mid-shift, is not interrupted). The user page shows **Expired** or the expiry date.'],
    tips: ['The **Administrator** role can do everything. Keep sale-void and sale-discount-override for supervisors.', 'Use **Password never expires** for shared or service accounts only.'],
    related: ['pos-pin', 'audit-trail'],
  },
  {
    id: 'pos-pin', category: 'admin', title: 'POS PIN (supervisor approvals)',
    path: '/profile',
    summary: 'A short PIN supervisors type at the till to approve discounts and returns.',
    keywords: ['pin', 'supervisor', 'override', 'manager', 'approve'],
    steps: [
      'Your name (top right) → **My Profile** → POS PIN: a new PIN twice and your current password.',
      'An administrator can reset another user\'s PIN from their user page.',
    ],
    tips: ['Never share your PIN: every approval records whose PIN was used.'],
    related: ['register-discount', 'returns'],
  },
  {
    id: 'approvals', category: 'admin', title: 'Approvals and approval flows',
    path: '/approvals', routes: ['/approvals', '/administration/approval-flows'],
    summary: 'Requests waiting for your decision, and the flows that route them.',
    keywords: ['approval', 'approve', 'reject', 'flow', 'request'],
    steps: [
      '**Approvals**: open a request and decide it.',
      '**Administration → Approval Flows** sets who approves what, level by level.',
    ],
    related: ['users-roles'],
  },
  {
    id: 'audit-trail', category: 'admin', title: 'Audit trail',
    path: '/administration/audit-trail', permissions: ['audit-trail-list'],
    summary: 'Who changed what and when, across the back office.',
    keywords: ['audit', 'log', 'history', 'who', 'changes'],
    steps: ['**Administration → Audit Trail**: filter by module, user or date.'],
    related: ['users-roles'],
  },
  {
    id: 'session-settings', category: 'admin', title: 'Session settings',
    path: '/administration/session-settings', permissions: ['session-setting-edit'],
    summary: 'How long a signed-in user may stay idle before being signed out, and how long passwords last.',
    keywords: ['session', 'timeout', 'idle', 'sign out', 'password', 'expiry', 'expire'],
    steps: [
      '**Administration → Session Settings**.',
      '**Password expiry → Default: passwords expire within**: days (1–365) for every user without their own number, then **Save settings**.',
    ],
    related: ['navigation'],
  },

  {
    id: 'erp-connection', category: 'admin', title: 'Connect the POS to the ERP',
    path: '/administration/erp-connection', permissions: ['erp-connection-edit', 'erp-sync-list'],
    summary: 'Take items, prices, customers and stock from the company\'s ERP and post every closed shift there.',
    keywords: ['erp', 'connect', 'integration', 'sync', 'accounting', 'books', 'sap', 'items', 'prices', 'z reading'],
    steps: [
      'In the **ERP**: Sales → **POS Stores** → add one per store (its code, warehouse, walk-in customer, cash / card / e-wallet accounts, tax codes, price list).',
      'In the **ERP**: Administration → **Integrations** → add an API client with the **POS Sync** role, the **pos:sync** scope and the store\'s warehouse. Copy its client ID and secret (the secret is shown once).',
      'Here: **Setup → Locations** → edit each store location → **ERP store code** = the store\'s code in the ERP.',
      '**Administration → ERP Connection**: the ERP address, **Client ID** and **Client secret**, turn on **Connected**, **Save**, then **Test connection**. Each location shows its ERP store, warehouse and walk-in customer.',
      '**Administration → ERP Sync → From the ERP → Pull now** brings the items, prices, customers and stock the first time.',
    ],
    expected: [
      'Items, prices, customers and stock are pulled again every 15 minutes (only what changed).',
      'Every closed shift is sent right after the close and posts in the ERP as invoices, credit memos and a settlement.',
      'Purchasing, stock receipts, adjustments, transfers and counts are done in the ERP while connected; here they say so.',
    ],
    tips: [
      'Stock here = the ERP\'s on hand less what this store sold in shifts the ERP hasn\'t posted yet, so nothing is counted twice.',
      'A customer pulled from the ERP is billed to its own account; one made only here (e.g. a senior\'s record) counts as a walk-in sale.',
      'The automatic runs need the scheduler container (production: `scheduler` in docker-compose.prod.yml).',
    ],
    related: ['erp-sync', 'locations'],
  },
  {
    id: 'erp-sync', category: 'admin', title: 'ERP Sync: shifts not posted and pulls',
    path: '/administration/erp-sync', permissions: ['erp-sync-list'],
    summary: 'See each closed shift\'s trip to the ERP, why one is not posted, and retry it.',
    keywords: ['erp', 'sync', 'failed', 'retry', 'not posted', 'outbox', 'pull', 'shift'],
    steps: [
      '**Administration → ERP Sync → Shifts to the ERP**: each closed shift with its status: **posted**, **pending** (waiting to be sent), **failed** (with **Why not posted**).',
      'Fix the reason: in the ERP (a closed period, an item or customer it doesn\'t know, a store setup) or here (a location\'s ERP store code, the connection).',
      'Click **Retry** on the shift, or **Send now** for all of them. Failed shifts are also retried automatically, waiting longer each time (5 minutes up to 4 hours).',
      '**From the ERP** lists each pull: products, prices, customers, stock lines adjusted, and any warning. **Pull now** runs one.',
    ],
    expected: ['A shift is never posted twice in the ERP, however many times it is sent.'],
    related: ['erp-connection', 'shift-close'],
  },

  // ── Troubleshooting ──
  {
    id: 'errors', category: 'faq', title: 'Messages you may see',
    summary: 'What common messages mean and what to do.',
    keywords: ['error', 'problem', 'cannot', 'refused', 'server', 'connection', 'sign in', 'permission', 'slow'],
    steps: [
      '**"The server can\'t be reached — check your connection."** The server is down or the network is out. The register can keep selling offline; tell the administrator.',
      '**"Your password has expired."** Your password reached its expiry (Session Settings, or your own number of days). Enter your current password and a new, different one on the **Set a new password** screen.',
      '**"We couldn\'t sign you in right now."** The server had a problem signing you in (not a wrong password). Try again shortly; if it stays, tell the administrator.',
      '**"No permission" page.** Your role does not include that page. Ask an administrator.',
      '**"Above 20 % needs a supervisor"** / a wrong PIN. A supervisor must type their POS PIN.',
      '**A void is refused after the Z reading.** Make a return instead.',
      '**A sale shows as Refused in Offline sales.** Open it for the reason, fix it and **Try again**, or **Discard**.',
    ],
    related: ['register-offline', 'pos-pin', 'voids'],
  },
];

export default ARTICLES;
