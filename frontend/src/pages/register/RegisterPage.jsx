// src/pages/register/RegisterPage.jsx
//
// The sell screen, built for a till: products on the left (scan or search box, category chips, big tap
// targets), the sale on the right (customer, senior / PWD, lines with − / + and typed quantities for
// weighed items, totals with the PH VAT breakdown, Hold / Discount / Void, and a large Pay button).
//
// The till is a terminal (Setup → Terminals), remembered per browser. Selling needs an open shift on
// it; the shift button shows the X reading, pay-in / pay-out and closing (Z reading). Payment completes
// the sale on the server (POST /sales), which prices it again with the same maths (utils/saleMath.js),
// numbers it, moves the stock and prints from what it stored. Held tickets are kept on the server so
// another till of the same store can resume them.
//
// Scanners type the barcode and press Enter, so Enter in the search box adds an exact barcode / SKU match
// (or the only match). Shortcuts: F2 search · F4 customer · F8 hold · F9 pay.
// A large catalog (catalog.large_catalog) isn't loaded: the grid shows server search results as you type.
// Offline: the last catalog and open shift come from this device (offlineStore) and paid sales can be saved
// to the outbox (useOutbox), which sends them when the connection is back.

import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { App, Badge, Button, Dropdown, Empty, Input, InputNumber, Popconfirm, Result, Select, Spin, Tag, Tooltip } from 'antd';
import {
  BarcodeOutlined, ClockCircleOutlined, DeleteOutlined, DesktopOutlined, IdcardOutlined, MinusOutlined, MoreOutlined,
  PauseCircleOutlined, PercentageOutlined, PlusOutlined, PrinterOutlined, RollbackOutlined, ShoppingCartOutlined, StopOutlined, UserOutlined,
} from '@ant-design/icons';
import { COLORS } from '../../utils/theme';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import { ulid } from '../../utils/ulid';
import registerApi from '../../services/register/registerApi';
import shiftApi from '../../services/shifts/shiftApi';
import { STATUTORY_LABELS } from '../../services/sales/saleApi';
import handleApiError from '../../utils/handleApiError';
import useAuth from '../../hooks/useAuth';
import PrintPortal from '../../components/print/PrintPortal';
import Receipt from '../../components/print/Receipt';
import ReadingSlip from '../../components/print/ReadingSlip';
import useTicket from './useTicket';
import PaymentModal from './PaymentModal';
import DiscountModal from './DiscountModal';
import HeldSalesDrawer from './HeldSalesDrawer';
import CustomerModal from './CustomerModal';
import StatutoryModal from './StatutoryModal';
import OpenShiftPanel from './OpenShiftPanel';
import ShiftModal from './ShiftModal';
import { unitByBarcode, unitChoices } from './sellingUnits';
import ReturnModal from './ReturnModal';
import OutboxDrawer from './OutboxDrawer';
import useOutbox from './useOutbox';
import { cacheGet, cacheSet, isNetworkError } from '../../services/register/offlineStore';
import OptionsModal from './OptionsModal';
import SerialModal from './SerialModal';
import PrinterModal from './PrinterModal';
import { agentDrawer, agentPrint, loadPrinter } from '../../utils/printer';
import { readingText, receiptText } from '../../utils/receiptText';

// category colours, in order (a strip on each tile and the active chip)
const TONES = [COLORS.info, COLORS.accent, COLORS.success, COLORS.actionDownload, COLORS.navy, COLORS.actionView];

const TERMINAL_KEY = 'register_terminal';
const readTerminal = () => {
  try { return Number(localStorage.getItem(TERMINAL_KEY)) || null; } catch { return null; }
};

const RegisterPage = () => {
  const { message } = App.useApp();
  const { can, user } = useAuth();
  const [catalog, setCatalog] = useState({ state: 'loading', products: [], categories: [], terminals: [], modifier_groups: [], settings: null });
  const [options, setOptions] = useState(null);   // { product, variants } whose variant / options are being chosen
  const [serialFor, setSerialFor] = useState(null);   // a serial-numbered product waiting for its serial
  const [remote, setRemote] = useState({ items: [], loading: false });   // large catalogs: the server's matches
  const large = !!catalog.large_catalog;
  const [terminalId, setTerminalId] = useState(readTerminal);
  const [shift, setShift] = useState({ state: 'loading', data: null });
  const settings = catalog.settings;
  const ticket = useTicket(settings);
  const { sale, totals } = ticket;
  const [query, setQuery] = useState('');
  const [category, setCategory] = useState('all');
  const [dialog, setDialog] = useState(null);   // pay | discount | customer | statutory | shift | return
  const [held, setHeld] = useState({ open: false, items: [], loading: false, count: 0 });
  const [printing, setPrinting] = useState(null);   // { kind: receipt|reading, data, reprint? }
  const [lastSale, setLastSale] = useState(null);
  const [printer, setPrinter] = useState(loadPrinter);   // this till's printer (browser dialog or print agent)
  const searchRef = useRef(null);
  const linesEndRef = useRef(null);

  const terminal = catalog.terminals.find((t) => t.id === terminalId) ?? null;
  const [outboxOpen, setOutboxOpen] = useState(false);
  const outbox = useOutbox(useCallback((sales) => {
    message.success(`${sales.length} offline sale${sales.length === 1 ? '' : 's'} sent: ${sales.map((s) => s.number).join(', ')}`);
    setLastSale(sales.at(-1));
  }, [message]));
  const selling = !!shift.data;

  const applyCatalog = (data, offlineSince = null) => {
    setCatalog({ state: 'ready', ...data, offlineSince });
    setTerminalId((id) => (data.terminals.some((t) => t.id === id) ? id : data.terminals[0]?.id ?? null));
  };

  const loadCatalog = async () => {
    setCatalog((c) => ({ ...c, state: 'loading' }));
    try {
      const { data } = await registerApi.catalog();
      applyCatalog(data);
      cacheSet('catalog', data);
    } catch (error) {
      const cached = isNetworkError(error) ? await cacheGet('catalog') : null;
      if (cached) { applyCatalog(cached.value, cached.savedAt); return; }
      handleApiError(error, message);
      setCatalog((c) => ({ ...c, state: 'error' }));
    }
  };

  useEffect(() => {
    const run = async () => { await loadCatalog(); };
    run();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const loadShift = useCallback(async (id) => {
    if (!id) { setShift({ state: 'ready', data: null }); return; }
    try {
      const { data } = await shiftApi.current(id);
      setShift({ state: 'ready', data: data.data });
      cacheSet(`shift:${id}`, data.data);
    } catch (error) {
      const cached = isNetworkError(error) ? await cacheGet(`shift:${id}`) : null;
      if (cached) { setShift({ state: 'ready', data: cached.value, offline: true }); return; }
      if (error.response?.status === 403) setShift({ state: 'ready', data: null, forbidden: true });
      else { handleApiError(error, message); setShift({ state: 'ready', data: null }); }
    }
  }, [message]);

  const loadHeld = useCallback(async (open = false) => {
    if (!terminalId) return;
    setHeld((h) => ({ ...h, open: open || h.open, loading: true }));
    try {
      const { data } = await registerApi.held(terminalId);
      setHeld((h) => ({ ...h, items: data.data, count: data.data.length, loading: false }));
    } catch (error) {
      handleApiError(error, message);
      setHeld((h) => ({ ...h, loading: false }));
    }
  }, [terminalId, message]);

  useEffect(() => {
    try { if (terminalId) localStorage.setItem(TERMINAL_KEY, terminalId); } catch { /* storage blocked */ }
    const run = async () => { await loadShift(terminalId); await loadHeld(); };
    run();
  }, [terminalId, loadShift, loadHeld]);

  const toneOf = useMemo(() => {
    const map = new Map(catalog.categories.map((c, i) => [c.id, TONES[i % TONES.length]]));
    return (categoryId) => map.get(categoryId) ?? COLORS.muted;
  }, [catalog.categories]);

  // variants are grouped under their parent tile; a search finds them directly too
  const variantsOf = useMemo(() => {
    const map = new Map();
    catalog.products.forEach((p) => { if (p.parent_id) map.set(p.parent_id, [...(map.get(p.parent_id) ?? []), p]); });
    return map;
  }, [catalog.products]);
  const groupsOf = useMemo(() => {
    const byId = new Map((catalog.modifier_groups ?? []).map((g) => [g.id, g]));
    return (p) => (p.modifier_group_ids ?? []).map((id) => byId.get(id)).filter(Boolean);
  }, [catalog.modifier_groups]);

  // large catalog: ask the server as the cashier types (or picks a category)
  useEffect(() => {
    if (!large) return undefined;
    let alive = true;
    const t = setTimeout(async () => {
      setRemote((r) => ({ ...r, loading: true }));
      try {
        const { data } = await registerApi.products({ search: query.trim() || undefined, category_id: category === 'all' ? undefined : category });
        if (alive) setRemote({ items: data.data, loading: false });
      } catch {
        if (alive) setRemote((r) => ({ ...r, loading: false }));
      }
    }, 250);
    return () => { alive = false; clearTimeout(t); };
  }, [large, query, category]);

  const products = useMemo(() => {
    if (large) return remote.items;
    const words = query.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return catalog.products.filter((p) => (category === 'all' || p.category_id === category)
      && (words.length ? true : !p.parent_id)
      && words.every((w) => `${p.name} ${p.sku} ${p.barcode ?? ''} ${(p.units ?? []).map((u) => u.barcode ?? '').join(' ')}`.toLowerCase().includes(w)));
  }, [large, remote.items, catalog.products, query, category]);

  const focusSearch = () => setTimeout(() => searchRef.current?.focus(), 0);
  const hasLines = sale.lines.length > 0;
  const canPay = hasLines && selling;
  const eligibleCount = sale.lines.filter((l) => l.scPwdEligible).length;

  const addProduct = async (product) => {
    if (!selling) { message.warning('Open the shift first.'); return; }
    let variants = variantsOf.get(product.id) ?? [];
    if (large && product.variants_count > 0) {
      try { variants = (await registerApi.products({ parent_id: product.id })).data.data; } catch (error) { handleApiError(error, message); return; }
    }
    // a product sold in several units (piece, pack, box): which one (then its options)
    if (!variants.length && product.units?.length && product.unit_id === undefined) { setOptions({ product, variants: unitChoices(product) }); return; }
    if (variants.length || groupsOf(product).length) { setOptions({ product, variants }); return; }
    if (product.tracking === 'serial') { setSerialFor(product); return; }
    ticket.add(product);
    focusSearch();
  };

  // Enter: an exact barcode / SKU (what a scanner sends), else the only match
  const onSearchEnter = async () => {
    const code = query.trim().toLowerCase();
    if (!code) return;
    if (large) {
      try {
        const { data } = await registerApi.products({ search: query.trim() });
        const hit = data.data.find((p) => p.barcode?.toLowerCase() === code || p.sku.toLowerCase() === code)
          ?? data.data.map((p) => unitByBarcode(p, code)).find(Boolean) ?? (data.data.length === 1 ? data.data[0] : null);
        if (hit) { setQuery(''); addProduct(hit); } else message.warning(data.data.length ? 'Several products match: tap one' : `No product for “${query.trim()}”`);
      } catch (error) { handleApiError(error, message); }
      return;
    }
    // a product's own barcode / SKU = its base unit; a unit's barcode = that unit (a box scanned is a box sold)
    const exact = catalog.products.find((p) => p.barcode?.toLowerCase() === code || p.sku.toLowerCase() === code)
      ?? catalog.products.map((p) => unitByBarcode(p, code)).find(Boolean);
    const pick = exact ?? (products.length === 1 ? products[0] : null);
    if (pick) { setQuery(''); addProduct(pick); } else {
      message.warning(products.length ? 'Several products match: tap one' : `No product for “${query.trim()}”`);
    }
  };

  // a held ticket never stores a supervisor's PIN: the discount is re-approved when it is resumed
  const payloadOf = (s) => ({ lines: s.lines, discountPct: s.overridePin ? 0 : s.discountPct, customer: s.customer, statutory: s.statutory, note: s.note });

  const hold = async () => {
    if (!hasLines) return;
    try {
      await registerApi.hold({ id: ulid(), terminal_id: terminalId, label: sale.customer?.name ?? null, payload: payloadOf(sale), total: totals.total });
      ticket.clear();
      message.success('Sale held');
      loadHeld();
      focusSearch();
    } catch (error) {
      handleApiError(error, message);
    }
  };

  const resume = async (h) => {
    try {
      await registerApi.dropHeld(h.id);   // first: two tills can't both resume it
    } catch (error) {
      if (error.response?.status === 404) message.warning('Another till already resumed that sale.');
      else handleApiError(error, message);
      loadHeld();
      return;
    }
    if (hasLines) {
      await registerApi.hold({ id: ulid(), terminal_id: terminalId, label: sale.customer?.name ?? null, payload: payloadOf(sale), total: totals.total }).catch(() => {});
    }
    ticket.load(h.payload);
    setHeld((s) => ({ ...s, open: false }));
    loadHeld();
    focusSearch();
  };

  const dropHeld = async (h) => {
    try {
      await registerApi.dropHeld(h.id);
    } catch (error) {
      if (error.response?.status !== 404) handleApiError(error, message);
    }
    loadHeld();
  };

  const buildPayload = (extra) => ({
    ...extra,
    terminal_id: terminalId,
    customer_id: sale.customer?.id ?? null,
    discount_pct: sale.discountPct || 0,
    override_pin: sale.overridePin || undefined,
    statutory: sale.statutory ?? undefined,
    note: sale.note || undefined,
    lines: sale.lines.map((l) => ({ product_id: l.id, unit_id: l.unitId ?? undefined, quantity: l.qty, modifier_ids: (l.modifiers ?? []).map((m) => m.id), serials: l.serials ?? undefined })),
  });

  // print a receipt / reading: through the agent when set up, else (or if it fails) the browser dialog
  const printDoc = async (doc) => {
    if (printer.mode === 'agent') {
      try {
        const text = doc.kind === 'receipt' ? receiptText(doc.data, settings, printer.cols, doc.reprint) : readingText(doc.data, settings, printer.cols, user?.name);
        await agentPrint(printer, text);
        return;
      } catch (error) {
        message.warning(`Print agent: ${error.message}. Using the browser instead.`);
      }
    }
    setPrinting(doc);
  };

  const onCompleted = (done) => {
    if (done && printer.mode === 'agent' && printer.drawerOnCash && done.payments?.some((p) => p.method === 'cash')) {
      agentDrawer(printer).catch((e) => message.warning(`Cash drawer: ${e.message}`));
    }
    if (done) setLastSale(done);
    ticket.clear();
    if (done) loadShift(terminalId);
  };

  const closeDialog = () => { setDialog(null); focusSearch(); };

  // keyboard shortcuts, off while a dialog is open
  useEffect(() => {
    const onKey = (e) => {
      if (dialog || held.open || options || serialFor) return;
      if (e.key === 'F2') { e.preventDefault(); focusSearch(); }
      if (e.key === 'F4' && selling) { e.preventDefault(); setDialog('customer'); }
      if (e.key === 'F8') { e.preventDefault(); hold(); }
      if (e.key === 'F9' && canPay) { e.preventDefault(); setDialog('pay'); }
    };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  });

  // keep the newest line in view
  useEffect(() => {
    linesEndRef.current?.scrollIntoView({ block: 'nearest' });
  }, [sale.lines.length]);

  const moreItems = [
    { key: 'return', icon: <RollbackOutlined />, label: 'Return / refund', disabled: !selling },
    { key: 'reprint', icon: <PrinterOutlined />, label: lastSale ? `Reprint ${lastSale.number}` : 'Reprint last receipt', disabled: !lastSale },
    { key: 'printer', icon: <PrinterOutlined />, label: 'Printer & cash drawer' },
  ].filter(Boolean);

  if (catalog.state === 'ready' && catalog.terminals.length === 0) {
    return (
      <Result className="reg-setup" status="info" icon={<DesktopOutlined />} title="No terminal yet"
        subTitle="A register sells as a terminal of a store. Add one in Setup → Terminals, then come back."
        extra={<Button type="primary" onClick={loadCatalog}>Check again</Button>} />
    );
  }

  return (
    <div className="reg">
      {/* ── products ─────────────────────────────── */}
      <section className="reg-catalog" aria-label="Products">
        <div className="reg-toolbar">
          <Select value={terminalId} onChange={(id) => { if (hasLines) { message.warning('Finish or hold the sale before switching tills.'); return; } setTerminalId(id); }}
            size="large" className="reg-location" prefix={<DesktopOutlined />} placeholder="Terminal…"
            options={catalog.terminals.map((t) => ({ value: t.id, label: `${t.code} · ${t.name}` }))} aria-label="Terminal" />
          {selling ? (
            <Button size="large" icon={<ClockCircleOutlined />} onClick={() => setDialog('shift')} disabled={!can('shift-use')}>
              Shift #{shift.data.id}
            </Button>
          ) : <Tag color="default">No shift</Tag>}
          {catalog.offlineSince && <Tooltip title={`Products as of ${new Date(catalog.offlineSince).toLocaleString()}`}><Tag color="orange">Offline catalog</Tag></Tooltip>}
          {outbox.items.length > 0 && (
            <Badge count={outbox.items.length} size="small" color={outbox.failed ? COLORS.error : COLORS.warning}>
              <Button onClick={() => setOutboxOpen(true)}>Offline sales</Button>
            </Badge>
          )}
          <span className="reg-toolbar__count">{large ? 'Large catalog: type to search' : `${catalog.products.length} products`}</span>
        </div>

        <Input ref={searchRef} size="large" autoFocus allowClear className="reg-search" disabled={!selling}
          prefix={<BarcodeOutlined />} suffix={<kbd className="kbd">F2</kbd>}
          placeholder="Scan a barcode or search products" value={query}
          onChange={(e) => setQuery(e.target.value)} onPressEnter={onSearchEnter} aria-label="Scan or search" />

        <div className="reg-cats" role="tablist" aria-label="Categories">
          {[{ id: 'all', name: 'All' }, ...catalog.categories].map((c) => (
            <button key={c.id} type="button" role="tab" aria-selected={category === c.id}
              className={`reg-cat${category === c.id ? ' is-active' : ''}`}
              style={c.id !== 'all' ? { '--tile': toneOf(c.id) } : undefined}
              onClick={() => { setCategory(c.id); focusSearch(); }}>
              {c.name}
            </button>
          ))}
        </div>

        {catalog.state === 'ready' && shift.state === 'ready' && !selling && terminal && (
          <OpenShiftPanel terminal={terminal} canOpen={can('shift-use')} onOpened={(s) => { setShift({ state: 'ready', data: s }); focusSearch(); }} />
        )}
        <div className="reg-grid">
          {(catalog.state === 'loading' || shift.state === 'loading' || (large && remote.loading && !remote.items.length)) && <Spin className="reg-grid__empty" size="large" />}
          {catalog.state === 'error' && (
            <Result className="reg-grid__empty" status="warning" title="Couldn't load the products"
              extra={<Button type="primary" onClick={loadCatalog}>Try again</Button>} />
          )}
          {catalog.state === 'ready' && selling && products.length === 0 && (
            <Empty className="reg-grid__empty" description={catalog.products.length || large ? 'No products match' : 'No active products yet: add them in Catalog → Products'} />
          )}
          {selling && products.map((p) => {
            const family = variantsOf.get(p.id)?.map((v) => v.id) ?? [];
            const inSale = sale.lines.reduce((s, l) => (l.id === p.id || family.includes(l.id) ? s + l.qty : s), 0);
            return (
              <button key={p.id} type="button" className="reg-tile" style={{ '--tile': toneOf(p.category_id) }}
                onClick={() => addProduct(p)} aria-label={`Add ${p.name}`} title={`${p.name} · ${p.sku} · ${formatMoney(p.price)}`}>
                {inSale > 0 && <span className="reg-tile__qty">{formatQty(inSale)}</span>}
                <span className="reg-tile__name">{p.name}</span>
                <span className="reg-tile__foot">
                  {/* name + price first (as on Square / Shopify / Toast tiles); only what a tap will do: options or the selling unit. The SKU is in search and the hover text */}
                  <span className="reg-tile__meta">{[
                    (variantsOf.has(p.id) || p.variants_count) && `${variantsOf.get(p.id)?.length ?? p.variants_count} options`,
                    p.unit !== 'pc' && `/${p.unit}`,
                  ].filter(Boolean).join(' · ')}</span>
                  <span className="reg-tile__price money">{formatMoney(p.price)}</span>
                </span>
              </button>
            );
          })}
        </div>
      </section>

      {/* ── the sale ─────────────────────────────── */}
      <aside className="reg-ticket" aria-label="Current sale">
        <div className="reg-ticket__head">
          <div>
            <div className="reg-ticket__title">Current sale</div>
            <div className="reg-ticket__sub">{formatQty(totals.items)} item{totals.items === 1 ? '' : 's'}</div>
          </div>
          <Badge count={held.count} size="small" color={COLORS.accent}>
            <Button onClick={() => loadHeld(true)}>Held</Button>
          </Badge>
          <Dropdown menu={{ items: moreItems, onClick: ({ key }) => (key === 'return' || key === 'printer' ? setDialog(key) : printDoc({ kind: 'receipt', data: lastSale, reprint: true })) }}
            trigger={['click']}>
            <Button icon={<MoreOutlined />} aria-label="More" />
          </Dropdown>
        </div>

        <div className="reg-who">
          <Button icon={<UserOutlined />} disabled={!selling} onClick={() => setDialog('customer')} className={sale.customer ? 'is-set' : ''}>
            {sale.customer ? <>{sale.customer.name}{settings?.loyalty_enabled && <small> · {sale.customer.points} pts</small>}</> : <>Walk-in <kbd className="kbd">F4</kbd></>}
          </Button>
          <Button icon={<IdcardOutlined />} disabled={!selling} onClick={() => setDialog('statutory')} className={sale.statutory ? 'is-set' : ''}>
            {sale.statutory ? `${STATUTORY_LABELS[sale.statutory.type]} · ${sale.statutory.id_no}` : 'Senior / PWD'}
          </Button>
        </div>

        <div className="reg-lines">
          {!hasLines ? (
            <div className="reg-lines__empty">
              <ShoppingCartOutlined />
              <strong>No items yet</strong>
              <span>{selling ? 'Scan a barcode or tap a product to start a sale.' : 'Open the shift to start selling.'}</span>
            </div>
          ) : (
            <ul>
              {sale.lines.map((l) => (
                <li key={l.key} className={`reg-line${ticket.lastAddedId === l.key ? ' is-recent' : ''}`}>
                  <div className="reg-line__info">
                    <span className="reg-line__name">{l.name}</span>
                    {l.modifiers?.length > 0 && <span className="reg-line__mods">{l.modifiers.map((m) => m.name).join(' · ')}</span>}
                    {l.serials?.length > 0 && <span className="reg-line__mods">S/N {l.serials.join(', ')}</span>}
                    <span className="reg-line__unit money">
                      {formatMoney(l.price)}{l.unit !== 'pc' ? ` / ${l.unit}` : ' each'}
                      {sale.statutory && l.scPwdEligible && <Tag color="purple" className="reg-line__tag">SC/PWD</Tag>}
                    </span>
                  </div>
                  <div className="reg-stepper">
                    <Button icon={<MinusOutlined />} disabled={!!l.serials} onClick={() => ticket.setQty(l.key, l.qty - 1)} aria-label={`One less ${l.name}`} />
                    <InputNumber value={l.qty} min={0} precision={l.unit === 'pc' || l.unit === 'pack' || l.unit === 'box' ? 0 : 3} controls={false}
                      variant="borderless" disabled={!!l.serials} className="reg-stepper__qty money" onChange={(v) => v !== null && ticket.setQty(l.key, v)} aria-label={`Quantity of ${l.name}`} />
                    <Button icon={<PlusOutlined />} onClick={() => (l.serials ? setSerialFor(catalog.products.find((p) => p.id === l.id) ?? { id: l.id, name: l.name, sku: l.sku, unit: l.unit, price: l.price, tracking: 'serial' }) : ticket.setQty(l.key, l.qty + 1))} aria-label={`One more ${l.name}`} />
                  </div>
                  <span className="reg-line__total money">{formatMoney(Math.round(l.price * l.qty))}</span>
                  <Button type="text" className="reg-line__remove" icon={<DeleteOutlined />} onClick={() => ticket.remove(l.key)} aria-label={`Remove ${l.name}`} />
                </li>
              ))}
              <li ref={linesEndRef} aria-hidden className="reg-lines__end" />
            </ul>
          )}
        </div>

        <div className="reg-totals">
          <div><span>Subtotal</span><span className="money">{formatMoney(totals.subtotal)}</span></div>
          {totals.discount > 0 && (
            <div className="is-discount"><span>Discount {sale.discountPct}%</span><span className="money">−{formatMoney(totals.discount)}</span></div>
          )}
          {totals.vatExemption > 0 && (
            <div className="is-discount"><span>Less VAT (SC/PWD)</span><span className="money">−{formatMoney(totals.vatExemption)}</span></div>
          )}
          {totals.statutory > 0 && (
            <div className="is-discount"><span>{STATUTORY_LABELS[sale.statutory?.type]} discount</span><span className="money">−{formatMoney(totals.statutory)}</span></div>
          )}
          {settings?.vat_registered ? (
            <>
              <div className="is-minor"><span>VATable sales</span><span className="money">{formatMoney(totals.vatableSales)}</span></div>
              <div className="is-minor"><span>VAT {settings.vat_rate_bp / 100}% (included)</span><span className="money">{formatMoney(totals.tax)}</span></div>
              {totals.exemptSales > 0 && <div className="is-minor"><span>VAT-exempt sales</span><span className="money">{formatMoney(totals.exemptSales)}</span></div>}
              {totals.zeroRatedSales > 0 && <div className="is-minor"><span>Zero-rated sales</span><span className="money">{formatMoney(totals.zeroRatedSales)}</span></div>}
            </>
          ) : <div className="is-minor"><span>Non-VAT</span><span /></div>}
          <div className="reg-totals__grand"><span>Total</span><span className="money">{formatMoney(totals.total)}</span></div>
        </div>

        <div className="reg-actions">
          <Button size="large" icon={<PauseCircleOutlined />} disabled={!hasLines} onClick={hold}>Hold <kbd className="kbd">F8</kbd></Button>
          <Button size="large" icon={<PercentageOutlined />} disabled={!hasLines} onClick={() => setDialog('discount')}>Discount</Button>
          <Popconfirm title="Void this sale?" description="Every line is removed." okText="Void sale" okButtonProps={{ danger: true }}
            disabled={!hasLines} onConfirm={() => { ticket.clear(); focusSearch(); }}>
            <Button size="large" danger icon={<StopOutlined />} disabled={!hasLines}>Void</Button>
          </Popconfirm>
        </div>

        <Tooltip title={!selling ? 'Open the shift first' : null}>
          <Button type="primary" size="large" block className="reg-pay" disabled={!canPay} onClick={() => setDialog('pay')}>
            <span>Pay</span>
            <span className="money">{formatMoney(totals.total)}</span>
            <kbd className="kbd kbd--on-accent">F9</kbd>
          </Button>
        </Tooltip>
      </aside>

      {dialog === 'pay' && (
        <PaymentModal total={totals.total} buildPayload={buildPayload} settings={settings} customer={sale.customer}
          onClose={closeDialog} onCompleted={onCompleted} onOffline={outbox.enqueue}
          onPrint={(s) => printDoc({ kind: 'receipt', data: s })} onNewSale={closeDialog} />
      )}
      {dialog === 'discount' && (
        <DiscountModal current={sale.discountPct} maxPct={(settings?.max_discount_bp ?? 10000) / 100} canOverride={can('sale-discount-override')}
          statutory={!!sale.statutory} onClose={closeDialog} onApply={(pct, pin) => { ticket.setDiscount(pct, pin); closeDialog(); }} />
      )}
      {dialog === 'customer' && (
        <CustomerModal current={sale.customer} canCreate={can('customer-create')} onClose={closeDialog}
          onPick={(c) => {
            ticket.setCustomer(c);
            if (c?.sc_pwd_type && !sale.statutory && eligibleCount > 0) message.info(`${c.name} has a ${c.sc_pwd_type === 'senior' ? 'senior' : 'PWD'} ID on file: tap Senior / PWD to apply it.`);
            closeDialog();
          }} />
      )}
      {dialog === 'statutory' && (
        <StatutoryModal current={sale.statutory} customer={sale.customer} eligibleCount={eligibleCount} pct={(settings?.sc_pwd_discount_bp ?? 2000) / 100}
          onClose={closeDialog} onApply={(s) => { ticket.setStatutory(s); closeDialog(); }} />
      )}
      {dialog === 'shift' && shift.data && (
        <ShiftModal shift={shift.data} pendingOffline={outbox.items.length} onClose={closeDialog} onChange={(s) => setShift({ state: 'ready', data: s })}
          onPrint={(r) => printDoc({ kind: 'reading', data: r })}
          onClosed={(s) => { setShift({ state: 'ready', data: null }); setDialog(null); printDoc({ kind: 'reading', data: s.report }); }} />
      )}
      {dialog === 'return' && (
        <ReturnModal terminalId={terminalId} needsPin={!can('sale-return')} onClose={closeDialog}
          onDone={(r) => { setDialog(null); setLastSale(r); loadShift(terminalId); printDoc({ kind: 'receipt', data: r }); }} />
      )}
      {options && (
        <OptionsModal product={options.product} variants={options.variants} groupsOf={groupsOf} onClose={() => { setOptions(null); focusSearch(); }}
          onAdd={(p, mods) => {
            const all = [...(options.mods ?? []), ...mods];
            // a variant with units: now which unit (its options are chosen already)
            if (p.units?.length && p.unit_id === undefined) {
              setOptions({ product: p, variants: unitChoices(p).map((u) => ({ ...u, modifier_group_ids: [] })), mods: all });
              return;
            }
            setOptions(null);
            if (p.tracking === 'serial') { setSerialFor(p); return; }
            ticket.add(p, 1, all);
            focusSearch();
          }} />
      )}
      {serialFor && (
        <SerialModal product={serialFor} locationId={terminal?.location_id} onClose={() => { setSerialFor(null); focusSearch(); }}
          taken={sale.lines.find((l) => l.id === serialFor.id)?.serials ?? []}
          onAdd={(s) => { ticket.addSerial(serialFor, s); setSerialFor(null); focusSearch(); }} />
      )}
      {dialog === 'printer' && (
        <PrinterModal printer={printer} shift={shift.data} canOpenDrawer={can('shift-use')} onChange={setPrinter}
          onShift={(s) => setShift({ state: 'ready', data: s })} onClose={closeDialog} />
      )}
      <OutboxDrawer open={outboxOpen} outbox={outbox} canDiscard={can('sale-void')} onClose={() => setOutboxOpen(false)} />
      <HeldSalesDrawer open={held.open} held={held.items} loading={held.loading} onClose={() => setHeld((h) => ({ ...h, open: false }))}
        onResume={resume} onDrop={dropHeld} />

      {printing && (
        <PrintPortal onDone={() => setPrinting(null)}>
          {printing.kind === 'receipt'
            ? <Receipt sale={printing.data} settings={settings} reprint={printing.reprint} />
            : <ReadingSlip report={printing.data} settings={settings} cashier={user?.name} />}
        </PrintPortal>
      )}
    </div>
  );
};

export default RegisterPage;
