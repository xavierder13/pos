// Screenshots for the user guide: signs in as the seeded admin, walks the main tasks.
const puppeteer = require('puppeteer');
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const BASE = process.env.BASE;
const MODAL = '.ant-modal-container, .ant-modal-content';
(async () => {
  const browser = await puppeteer.launch({ args: ['--no-sandbox'] });
  const page = await browser.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  await page.setViewport({ width: 1366, height: 800, deviceScaleFactor: 1.5 });
  const shot = async (name, el) => {
    await wait(700);
    if (el) { const h = await page.$(el); await h.screenshot({ path: `/out/shots/${name}.png` }); }
    else await page.screenshot({ path: `/out/shots/${name}.png` });
    console.log('shot', name);
  };
  const go = async (path) => { await page.goto(`${BASE}${path}`, { waitUntil: 'networkidle0' }); await wait(600); };
  const click = async (sel) => { await page.waitForSelector(sel, { visible: true }); await page.click(sel); };

  await go('/login');
  await wait(4500);
  await shot('01-login');
  await page.type('input[type=email], input#email, input[name=email]', process.env.EMAIL);
  await page.type('input[type=password]', process.env.PW);
  await page.keyboard.press('Enter');
  await page.waitForNavigation({ waitUntil: 'networkidle0' }).catch(() => {});
  await wait(800);
  await shot('02-dashboard');

  // register
  await go('/register');
  await shot('03-register-empty');
  const tiles = await page.$$('.reg-tile');
  await tiles[0].click(); await wait(200);
  await tiles[3].click(); await wait(200);
  await tiles[3].click(); await wait(200);
  await tiles[7].click(); await wait(200);
  await shot('04-register-sale');
  await click('::-p-text(SC / PWD)');
  await page.waitForSelector('.ant-modal input#name', { visible: true });
  await page.type('.ant-modal input#name', 'Juana Dela Cruz');
  await page.type('.ant-modal input#id_no', 'SC-QC-0012345');
  await shot('05-scpwd-dialog', MODAL);
  await click('.ant-modal-footer ::-p-text(Apply)');
  await wait(500);
  await shot('06-register-scpwd');
  await page.keyboard.press('F9');
  await page.waitForSelector('.pay-modal', { visible: true });
  await shot('07-payment', MODAL);
  await click('.pay-quick button:nth-child(2)');
  await page.waitForSelector('.pay-done', { visible: true, timeout: 15000 });
  await shot('08-payment-done', MODAL);
  await click('.pay-done__next');

  // sales
  await go('/sales');
  await shot('09-sales-list');
  await click('.ant-table-tbody a[href^="/sales/"]');
  await page.waitForSelector('.ant-card', { visible: true });
  await wait(800);
  await shot('10-sale-view');
  const refundBtn = await page.$('::-p-text(Refund)');
  if (refundBtn) {
    await refundBtn.click();
    await page.waitForSelector(MODAL, { visible: true });
    await page.click('.ant-modal ::-p-text(Refund everything left)');
    await shot('11-refund-dialog', MODAL);
    await page.click('.ant-modal-footer ::-p-text(Cancel)');
  }

  // catalog & stock
  await go('/products');
  await shot('12-products');
  await click('::-p-text(Add Product)');
  await page.waitForSelector(MODAL, { visible: true });
  await shot('13-product-form', MODAL);
  await go('/inventory/stock');
  await shot('14-stock');
  await click('::-p-text(Receive)');
  await page.waitForSelector(MODAL, { visible: true });
  await shot('15-receive-dialog', MODAL);

  // settings
  await go('/terminals');
  await shot('16-terminals');
  await go('/terminals/1');
  await shot('17-terminal-view');
  await go('/administration/roles');
  await shot('18-roles');
  console.log(errors.length ? `page errors:\n${[...new Set(errors)].join('\n')}` : 'page errors: none');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
