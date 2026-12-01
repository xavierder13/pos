// Builds ../POS-User-Guide.docx (the printable user guide) from the content below and the screenshots in
// ./shots (take them with ./shots.sh). The host has no Node: run it in Docker, see README.md.
const fs = require('fs');
const {
  Document, Packer, Paragraph, TextRun, HeadingLevel, ImageRun, Table, TableRow, TableCell, WidthType, ShadingType,
  AlignmentType, LevelFormat, LineRuleType, Footer, Header, PageNumber, PageBreak, BorderStyle,
} = require('docx');

const NAVY = '172A39', CORAL = 'E03E25', MUTED = '6E7575';
const FONT = 'Arial';
const PAGE_W = 11906, MARGIN = 1134;          // A4, 2 cm margins
const CONTENT_W = PAGE_W - 2 * MARGIN;         // 9638 DXA
const DIR = __dirname + '/shots/';

// "text with **bold** parts" → runs
const runs = (str, base = {}) => str.split(/(\*\*[^*]+\*\*)/).filter(Boolean).map((part) => (part.startsWith('**')
  ? new TextRun({ text: part.slice(2, -2), bold: true, ...base })
  : new TextRun({ text: part, ...base })));

const p = (str, opts = {}) => new Paragraph({ children: runs(str), spacing: { after: 120 }, ...opts });
const h1 = (str) => new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun(str)], pageBreakBefore: true });
const h2 = (str) => new Paragraph({ heading: HeadingLevel.HEADING_2, children: [new TextRun(str)] });
const h3 = (str) => new Paragraph({ heading: HeadingLevel.HEADING_3, children: [new TextRun(str)] });
const bullets = (items, level = 0) => items.map((t) => new Paragraph({ children: runs(t), numbering: { reference: 'bullets', level }, spacing: { after: 60 } }));
let stepList = 0;
const steps = (items) => {
  stepList += 1;
  const instance = stepList;
  return items.map((t) => new Paragraph({ children: runs(t), numbering: { reference: 'steps', level: 0, instance }, spacing: { after: 80 } }));
};

// a coloured box: tip / important
const box = (kind, lines) => {
  const cfg = kind === 'tip'
    ? { label: 'Tip', fill: 'EAF2FA', edge: '2F6FB0' }
    : { label: 'Important', fill: 'FDECE8', edge: CORAL };
  const border = { style: BorderStyle.SINGLE, size: 4, color: cfg.fill };
  return [new Table({
    width: { size: CONTENT_W, type: WidthType.DXA },
    columnWidths: [CONTENT_W],
    rows: [new TableRow({ children: [new TableCell({
      width: { size: CONTENT_W, type: WidthType.DXA },
      shading: { type: ShadingType.CLEAR, color: 'auto', fill: cfg.fill },
      borders: { top: border, bottom: border, right: border, left: { style: BorderStyle.SINGLE, size: 24, color: cfg.edge } },
      margins: { top: 100, bottom: 100, left: 180, right: 180 },
      children: [
        new Paragraph({ children: [new TextRun({ text: cfg.label, bold: true, color: cfg.edge })], spacing: { after: 60 } }),
        ...lines.map((l) => new Paragraph({ children: runs(l), spacing: { after: 40 } })),
      ],
    })] })],
  }), new Paragraph({ spacing: { after: 120 }, children: [] })];
};

// table: first row = header
const table = (rows, widths) => {
  const total = widths.reduce((a, b) => a + b, 0);
  const cols = widths.map((w) => Math.round((w / total) * CONTENT_W));
  cols[cols.length - 1] += CONTENT_W - cols.reduce((a, b) => a + b, 0);
  const cell = (text, i, header) => new TableCell({
    width: { size: cols[i], type: WidthType.DXA },
    shading: header ? { type: ShadingType.CLEAR, color: 'auto', fill: NAVY } : undefined,
    margins: { top: 60, bottom: 60, left: 100, right: 100 },
    children: [new Paragraph({ children: runs(text, header ? { bold: true, color: 'FFFFFF' } : {}) })],
  });
  return [new Table({
    width: { size: CONTENT_W, type: WidthType.DXA },
    columnWidths: cols,
    rows: rows.map((r, ri) => new TableRow({ tableHeader: ri === 0, cantSplit: true, children: r.map((t, i) => cell(t, i, ri === 0)) })),
  }), new Paragraph({ spacing: { after: 120 }, children: [] })];
};

// screenshot with caption; maxW in inches
const pngSize = (buf) => ({ w: buf.readUInt32BE(16), h: buf.readUInt32BE(20) });
let figure = 0;
const shot = (file, caption, maxW = 6.5) => {
  const data = fs.readFileSync(DIR + file + '.png');
  const { w, h } = pngSize(data);
  let width = maxW * 96;
  let height = (width * h) / w;
  const maxH = 4.6 * 96;
  if (height > maxH) { width = (width * maxH) / height; height = maxH; }
  figure += 1;
  return [
    new Paragraph({ alignment: AlignmentType.CENTER, keepNext: true, spacing: { before: 120, after: 60 },
      children: [new ImageRun({ type: 'png', data, transformation: { width: Math.round(width), height: Math.round(height) },
        altText: { title: caption, description: caption, name: file } })] }),
    new Paragraph({ alignment: AlignmentType.CENTER, spacing: { after: 200 },
      children: [new TextRun({ text: `Figure ${figure}. ${caption}`, italics: true, size: 18, color: MUTED })] }),
  ];
};

// ── content ─────────────────────────────────────────────────────────────
const cover = [
  new Paragraph({ spacing: { before: 2400, after: 200 }, children: [new TextRun({ text: 'POS', bold: true, size: 36, color: CORAL })] }),
  new Paragraph({ spacing: { after: 200 }, children: [new TextRun({ text: 'User Guide', bold: true, size: 72, color: NAVY })] }),
  new Paragraph({ spacing: { after: 600 }, children: [new TextRun({ text: 'Selling, refunds, products, stock and store setup', size: 28, color: MUTED })] }),
  new Paragraph({ border: { bottom: { style: BorderStyle.SINGLE, size: 12, color: CORAL, space: 4 } }, spacing: { after: 300 }, children: [] }),
  p('For **cashiers**, **supervisors**, **store managers** and the **administrator**.'),
  p('Describes the app as it works on **1 December 2026** (Sales module). Philippine setup: prices in pesos, 12 % VAT included in shelf prices, senior citizen / PWD discount.'),
  new Paragraph({ children: [new PageBreak()] }),
];

const contents = [
  new Paragraph({ heading: HeadingLevel.HEADING_1, children: [new TextRun('Contents')] }),
  ...table([
    ['Chapter', 'Read it if you are…'],
    ['1. Getting started', 'everyone'],
    ['2. Selling at the register', 'a cashier'],
    ['3. Sales and refunds', 'a supervisor'],
    ['4. Products and stock', 'a store manager'],
    ['5. Store setup and access', 'the administrator'],
    ['6. Quick reference', 'everyone (print it for the counter)'],
  ], [3, 4]),
  h3('Words used in this guide'),
  ...table([
    ['Word', 'Meaning'],
    ['Register', 'the full-screen selling screen'],
    ['Terminal / till', 'one selling station at a store, with its own invoice numbers and BIR machine number'],
    ['Back office', 'everything else (menu on the left): sales, products, stock, settings'],
    ['Sales invoice (SI-…)', 'the document a sale creates; it never changes once saved'],
    ['Refund (RF-…)', 'the document a refund creates, linked to its sale'],
    ['SC / PWD', 'the senior citizen and person-with-disability discount: VAT removed, then 20 % off eligible items'],
    ['Location', 'a store (sells) or a warehouse (holds stock)'],
  ], [2, 5]),
  ...box('important', [
    '**Not in the app yet:** shifts and cash count (X / Z readings), printed receipts, customers and loyalty, working offline.',
    'Until then, count the drawer by hand and keep your usual end-of-day log.',
  ]),
];

const ch1 = [
  h1('1. Getting started'),
  h2('Signing in'),
  ...shot('01-login', 'The sign-in page. Top right: whether the till is online, and the time.'),
  ...steps([
    'Open the POS in the browser.',
    'Enter your **email** and **password**, then click **Sign in**.',
    'On a shared till, tick **Remember my email** so only the password is needed next time.',
  ]),
  ...bullets([
    '**Forgot password?** Click it, enter your email and follow the link in the email (valid for 60 minutes).',
    'If the app asks you to **change your password**, do it first: nothing else opens until you do.',
    '**Caps Lock is on** under the password box means exactly that.',
    'After too many wrong tries, wait a minute before trying again.',
  ]),
  h2('Staying signed in'),
  ...bullets([
    'The app signs you out after a while without activity, and after a maximum time even if you are active. The administrator sets both.',
    'One minute before an idle sign-out a warning with a countdown appears: click **Stay signed in** to keep working.',
    'Always **sign out** when you leave a shared till (click your name at the top right, or the sign-out button on the register).',
  ]),
  h2('Finding your way'),
  ...shot('02-dashboard', 'The back office: menu on the left, Open Register at the top.'),
  ...bullets([
    'The **left menu** groups pages: **Sell** (Register, Sales), **Inventory**, **Catalog**, **Back office** and **Settings**. You only see what your role allows.',
    'Press **Ctrl + K** to search for any page by name.',
    '**Open Register** (top left) goes straight to selling.',
    'The **Online / Offline** pill at the top: offline means nothing can be saved. Do not complete sales until it is back.',
  ]),
];

const ch2 = [
  h1('2. Selling at the register'),
  p('Open it from **Sell → Register** or **Open Register**. It fills the screen: products on the left, the current sale on the right.'),
  ...shot('03-register-empty', 'The register, ready for a sale.'),
  h2('Before the first sale'),
  ...steps([
    'In the box at the top left, **choose this till** (for example T1 · Till 1 (MAIN)). The browser remembers it.',
    'Every sale gets the next invoice number of that till.',
  ]),
  ...box('important', ['If you see **No terminal is set up**, ask the administrator to add one (Settings → Terminals). You cannot take payment without a till.']),
  h2('Adding items'),
  ...bullets([
    '**Scan** the barcode: the item is added at once.',
    'Or **type** part of the name or SKU, then tap the product (or press **Enter** when only one matches).',
    'The **category buttons** (Drinks, Food…) narrow the products shown.',
    'On the sale: **−** and **+** change the quantity; the **bin** removes a line. A red number on a product shows how many are already in the sale.',
  ]),
  ...shot('04-register-sale', 'A sale with three lines. The totals show the VAT breakdown.'),
  ...box('tip', ['Keyboard shortcuts: **F2** search box · **F8** hold the sale · **F9** pay.']),
  h2('Senior citizen / PWD discount'),
  p('Only one kind of discount per sale: either SC/PWD or a normal discount.'),
  ...steps([
    'Ask for the **senior citizen or PWD ID**.',
    'Tap **SC / PWD**. Choose **Senior citizen** or **Person with disability**.',
    'Type the **name on the ID** and the **ID number** (both are required by law). Add the **TIN** if they give one.',
    'Check the message: how many items qualify and the **new total**. Tap **Apply**.',
  ]),
  ...shot('05-scpwd-dialog', 'Entering the senior citizen\'s details.', 4.2),
  p('Only items marked for the senior / PWD discount get it: their **VAT is removed, then 20 % comes off**. Other items stay at full price. The sale shows the holder\'s name, a **Less VAT** line and the **discount** line.'),
  ...shot('06-register-scpwd', 'The same sale with the senior citizen discount: Less VAT and the 20 % discount.'),
  ...bullets([
    'To undo it: tap **SC / PWD → Remove discount**.',
    'Applying a normal discount removes the SC/PWD discount, and the other way round.',
  ]),
  h2('Normal discount'),
  p('Tap **Discount**, choose a percentage (5 %, 10 %…) or type one (up to 99.99 %), then **Apply**. The button is grey if your role is not allowed to give discounts: ask a supervisor.'),
  h2('Taking payment'),
  ...steps([
    'Tap **Pay** (or press **F9**).',
    'Choose **Cash**, **Card** or **E-wallet**.',
    '**Cash:** tap **Exact** or a note button (₱100, ₱500…), or type the amount and tap **Add Cash**. Cash may be more than the total: the rest is the change.',
    '**Card / e-wallet:** type the **approval code or reference number** (GCash, Maya, QR Ph), then the amount. These cannot be more than what is still owed.',
    'To **split** a payment (for example ₱200 GCash and the rest cash), add each one. Remove one with its bin.',
    'When the sale is paid in full it **saves by itself**. The screen shows the **change** and the **sales invoice number**. Tap **New sale**.',
  ]),
  ...shot('07-payment', 'Taking payment: choose the method, then the amount.', 4.6),
  ...shot('08-payment-done', 'Saved: the change to give and the invoice number.', 4.2),
  h3('If saving fails'),
  ...table([
    ['Message', 'What to do'],
    ['No connection to the server', 'The payments stay in the window. Check the network and tap **Try again**. It is safe: the same sale is never saved twice.'],
    ['Prices changed…', 'Someone edited a price. The sale is updated to the new prices and the window closes. Tell the customer the new total and take payment again.'],
    ['You closed the window after an error and changed the sale', 'Check **Sales** afterwards: the first try may have been saved. If so, a supervisor refunds it.'],
  ], [2, 5]),
  h2('Hold, resume and void'),
  ...bullets([
    '**Hold** (F8) parks the sale and clears the screen, for example when a customer forgot something. **Held** (top right) lists parked sales: **Resume** brings one back.',
    'Held sales are kept in this browser only: do not refresh the page or sign out while sales are on hold.',
    '**Void** clears the sale on the screen after you confirm. Nothing was saved, so nothing is recorded.',
    'To undo a sale that is **already paid**, a supervisor makes a **refund** (chapter 3).',
  ]),
];

const ch3 = [
  h1('3. Sales and refunds'),
  p('**Sell → Sales** lists every sales invoice (SI-…) and refund (RF-…) from every till, newest first. Your role needs the “sale-list” permission.'),
  ...shot('09-sales-list', 'The Sales list with its filters.'),
  h2('Finding a sale'),
  ...bullets([
    '**Search** by invoice number (SI-000000124 or just 124) or by the senior / PWD holder\'s name.',
    'Filter by **type** (sale or refund), **terminal** and **dates**, or tick **SC / PWD only** for the statutory discount report.',
    'Click a column title to sort by number, date or total.',
    'In the list, the ID number of a senior / PWD is **masked** (••••2345). Open the sale to see it in full.',
  ]),
  ...box('important', ['Senior citizen and PWD ID numbers are **personal data** (Data Privacy Act). Do not copy them anywhere else.']),
  h2('A sale\'s page'),
  p('It is laid out like the invoice: the items (with the tax class each one counted as, and the amount taken off), the **totals** with the VAT breakdown, the **payments**, the **senior / PWD details**, the **terminal** (MIN, serial number, PTU), its **refunds** and its **history**.'),
  ...shot('10-sale-view', 'A sale with a senior citizen discount: items, totals, payments, holder, terminal.'),
  p('A saved sale **cannot be edited or deleted**. Mistakes are corrected with a refund.'),
  h2('Making a refund'),
  p('Your role needs the “sale-refund” permission.'),
  ...steps([
    'Open the sale and click **Refund**.',
    'For each item, enter **how many come back** (up to what has not been refunded yet), or click **Refund everything left**.',
    '**Refund at:** choose a till of the store that made the sale.',
    '**Reason:** choose one (Damaged / defective, Wrong item…) or type your own.',
    '**Money back by:** cash, card or e-wallet, with the reference number for card / e-wallet.',
    '**Put the goods back in stock:** leave it on for items that can be sold again; turn it off for damaged or expired goods.',
    'Click **Refund**. The refund gets its own number (RF-…) and page, linked to the sale.',
  ]),
  ...shot('11-refund-dialog', 'The refund window: quantities, till, reason, how the money goes back.', 5.2),
  ...bullets([
    'The amount shown before saving is an **estimate**; the refund page shows the exact amount.',
    'A senior / PWD sale is refunded **with its discount**: the customer gets back what they actually paid.',
    'Refunding a sale in several parts adds up exactly to what was paid.',
    'The button says **Fully refunded** when nothing is left to refund.',
  ]),
];

const ch4 = [
  h1('4. Products and stock'),
  h2('Products'),
  p('**Catalog → Products** lists every product. Click **Add Product**, or open a product and click **Edit**.'),
  ...shot('12-products', 'The product list.'),
  ...shot('13-product-form', 'Adding a product.', 5.2),
  ...table([
    ['Field', 'What to enter'],
    ['SKU', 'your own short code, unique (for example DRK-001)'],
    ['Barcode', 'click the box and scan the item'],
    ['Name, Category, Unit', 'as you want them on the register; unit: pc, kg, g, L, mL, m, box, pack'],
    ['Selling price', 'the shelf price, **VAT included** for VATable items'],
    ['Unit cost', 'filled in automatically from the last delivery'],
    ['Tax class', '**VATable** (most goods), **VAT-exempt** or **zero-rated**. Ask your accountant if unsure.'],
    ['Senior / PWD discount', 'turn on for items the law covers (food, medicine, restaurant meals…)'],
    ['Track stock', 'turn off for services (delivery, gift wrapping)'],
    ['Reorder level', 'the low-stock alert shows at or below this number, per location'],
    ['Active', 'turn off to hide it from the register'],
  ], [2, 5]),
  ...bullets([
    'A product that has been sold or has stock history **cannot be deleted**: make it inactive instead.',
    'A new price applies to new sales only. Past invoices keep the price they were sold at.',
    '**Catalog → Categories** groups products on the register and in the filters.',
  ]),
  h2('Stock'),
  p('**Inventory → Stock** shows what is on hand at each location (or all), with filters **Low**, **Out of stock** and **Negative**, and the stock value at cost.'),
  ...shot('14-stock', 'Stock on hand, with the Receive, Adjust and Transfer buttons.'),
  ...table([
    ['Button', 'Use it for'],
    ['Receive', 'a delivery: location, supplier, DR / invoice number, products, quantities and unit cost'],
    ['Adjust', 'a correction with a reason (damaged, expired, lost, found, stock count, internal use). Plus (+) adds, minus (−) removes. Refused if it would go below zero.'],
    ['Transfer', 'moving stock between locations (for example warehouse → store). Refused if the source does not have enough.'],
  ], [1, 4]),
  ...shot('15-receive-dialog', 'Receiving a delivery.', 5.6),
  ...bullets([
    'Every change is a **stock document**. Posted documents are final: fix a mistake with an adjustment.',
    '**Sales** take stock out and **refunds** put it back (when restocked) automatically. They appear as documents of type **Sale** and **Refund**, with the invoice number as the reference.',
    'Sales are never blocked by stock. If the system thinks an item is out but it is on the shelf, the sale goes through and the stock shows **negative**: count it and adjust.',
    '**Inventory → Movements** is the full history: every in and out, the balance after it, and who did it.',
  ]),
];

const ch5 = [
  h1('5. Store setup and access'),
  p('This chapter is for the **administrator**.'),
  h2('First-time setup, in this order'),
  ...steps([
    '**Locations** (Settings → Locations): each store (type store) and warehouse (type warehouse), with a short code such as MAIN or WH1.',
    '**Terminals** (Settings → Terminals): one for each till, with a code (printed on invoices, e.g. T1), a name, its store, and the BIR **MIN**, **serial number** and **PTU number**.',
    '**Categories**, then **Products**, then the **opening stock** (Inventory → Receive).',
    '**Roles**, then **Users** (below).',
  ]),
  ...shot('16-terminals', 'Settings → Terminals.'),
  ...box('important', [
    'Once a terminal has sales, its **code, store, MIN, serial number and PTU** are locked: they belong to the invoices it issued.',
    'A new machine or a new permit means **adding a new terminal** and deactivating the old one.',
  ]),
  ...shot('17-terminal-view', 'A terminal\'s page: details, last invoice and refund numbers, accumulated sales.'),
  p('The terminal page shows the last invoice and refund numbers and the **accumulated sales and refunds**: running totals that never reset, as the BIR requires.'),
  h2('Users and roles'),
  ...bullets([
    '**Users** (Settings → Administration → Users): name, email, roles and whether active. New users must change their password the first time they sign in.',
    'Deactivate people who leave instead of deleting them: their history stays.',
    '**Roles** hold **permissions**. A user may do something when one of their roles has its permission. The **Administrator** role can do everything.',
  ]),
  ...shot('18-roles', 'Settings → Administration → Roles.'),
  h3('Suggested roles'),
  ...table([
    ['Role', 'Permissions to tick'],
    ['Cashier', 'register-use'],
    ['Supervisor', 'Cashier + sale-list, sale-refund, sale-discount'],
    ['Store manager', 'Supervisor + product-list, product-edit, category-list, inventory-list, inventory-receive, inventory-adjust, inventory-transfer, location-list, terminal-list'],
    ['Administrator', 'everything (built in)'],
  ], [1, 4]),
  h3('What each permission allows'),
  ...table([
    ['Permission', 'Allows'],
    ['register-use', 'sell at the register, including the senior / PWD discount'],
    ['sale-list', 'see Sales and each sale\'s page'],
    ['sale-refund', 'make refunds'],
    ['sale-discount', 'give a normal % discount at the register'],
    ['product-…, category-…, location-…, terminal-…', '-list see · -create add · -edit change · -delete delete'],
    ['inventory-list', 'see stock, stock documents and movements'],
    ['inventory-receive / -adjust / -transfer', 'post that kind of stock document'],
    ['user-…, role-…, permission-list', 'manage users and roles'],
    ['audit-trail-list', 'see the Audit Trail and the history on record pages'],
    ['session-setting-edit', 'change the sign-out times'],
    ['approval-flow-edit, approval-list', 'set up approval flows; see every approval request'],
  ], [2, 3]),
  h2('Other settings'),
  ...bullets([
    '**Session Settings:** sign out after so many minutes without activity, and after a maximum session length.',
    '**Approval Flows:** who must approve changes to a kind of record. Requests appear in **Back office → Approvals**, and the bell shows new ones.',
    '**Audit Trail:** every change to users, roles, products, locations and terminals, and every refund: who, when, and the old and new values.',
  ]),
];

const ch6 = [
  h1('6. Quick reference'),
  p('Print this page and keep it at the counter.'),
  h2('Register shortcuts'),
  ...table([['Key', 'Does'], ['F2', 'go to the search / scan box'], ['F8', 'hold the sale'], ['F9', 'pay'], ['Enter in the search box', 'add the scanned or only matching item']], [1, 3]),
  h2('Senior citizen / PWD checklist'),
  ...steps([
    'See the **ID** (senior citizen ID, or PWD ID).',
    'Tap **SC / PWD**, choose the type, type the **name** and **ID number**.',
    'Check the new total, then **Apply**.',
    'Only eligible items are discounted: VAT removed, then 20 % off.',
    'No other discount on the same sale.',
  ]),
  h2('Who to ask'),
  ...table([
    ['Need to…', 'Ask'],
    ['give a normal discount', 'a supervisor (sale-discount)'],
    ['undo a paid sale (refund)', 'a supervisor (sale-refund)'],
    ['fix a price or add a product', 'the store manager'],
    ['add a till, a user, or change a role', 'the administrator'],
  ], [3, 2]),
];

const doc = new Document({
  creator: 'POS',
  title: 'POS User Guide',
  description: 'User guide for cashiers, supervisors, store managers and administrators',
  styles: {
    default: { document: { run: { font: FONT, size: 22, color: '1F2A33' }, paragraph: { spacing: { line: 276, lineRule: LineRuleType.AUTO } } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: FONT, size: 36, bold: true, color: NAVY }, paragraph: { spacing: { before: 240, after: 200 }, keepNext: true, outlineLevel: 0 } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: FONT, size: 28, bold: true, color: CORAL }, paragraph: { spacing: { before: 320, after: 120 }, keepNext: true, outlineLevel: 1 } },
      { id: 'Heading3', name: 'Heading 3', basedOn: 'Normal', next: 'Normal', quickFormat: true,
        run: { font: FONT, size: 24, bold: true, color: NAVY }, paragraph: { spacing: { before: 240, after: 100 }, keepNext: true, outlineLevel: 2 } },
    ],
  },
  numbering: {
    config: [
      { reference: 'bullets', levels: [{ level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT,
        style: { paragraph: { indent: { left: 540, hanging: 270 } } } }] },
      { reference: 'steps', levels: [{ level: 0, format: LevelFormat.DECIMAL, text: '%1.', alignment: AlignmentType.LEFT,
        style: { run: { bold: true, color: CORAL }, paragraph: { indent: { left: 540, hanging: 360 } } } }] },
    ],
  },
  sections: [{
    properties: { page: { size: { width: PAGE_W, height: 16838 }, margin: { top: MARGIN, bottom: MARGIN, left: MARGIN, right: MARGIN } }, titlePage: true },
    headers: { default: new Header({ children: [new Paragraph({ alignment: AlignmentType.RIGHT,
      children: [new TextRun({ text: 'POS User Guide', size: 16, color: MUTED })] })] }) },
    footers: {
      default: new Footer({ children: [new Paragraph({ alignment: AlignmentType.CENTER,
        children: [new TextRun({ children: ['Page ', PageNumber.CURRENT, ' of ', PageNumber.TOTAL_PAGES], size: 16, color: MUTED })] })] }),
      first: new Footer({ children: [new Paragraph({ children: [] })] }),
    },
    children: [...cover, ...contents, ...ch1, ...ch2, ...ch3, ...ch4, ...ch5, ...ch6],
  }],
});

Packer.toBuffer(doc).then((buf) => {
  fs.writeFileSync(__dirname + '/../POS-User-Guide.docx', buf);
  console.log('written', buf.length, 'bytes,', figure, 'figures');
});
