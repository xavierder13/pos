// src/utils/receiptText.js — the receipt and X / Z reading as plain text for the print agent (32 or 48
// characters wide), with the same content as components/print/Receipt.jsx and ReadingSlip.jsx (change
// them together). "**" at the start of a line asks the agent for bold.

import dayjs from 'dayjs';
import { formatMoney } from './money';
import { formatQty } from './quantity';
import { STATUTORY_LABELS, paymentLabel, METHOD_LABELS } from '../services/sales/saleApi';

const wrapWords = (s, w) => {
  const out = [];
  let line = '';
  String(s ?? '').split(/\s+/).filter(Boolean).forEach((word) => {
    while (word.length > w) { if (line) { out.push(line); line = ''; } out.push(word.slice(0, w)); word = word.slice(w); }
    if (!line) line = word; else if (line.length + 1 + word.length <= w) line += ` ${word}`; else { out.push(line); line = word; }
  });
  if (line || !out.length) out.push(line);
  return out;
};
// centered, wrapped on words when longer than the paper (several lines joined by \n)
const center = (s, w) => wrapWords(s, w).map((t) => ' '.repeat(Math.max(0, Math.floor((w - t.length) / 2))) + t).join('\n');
// a bold block: "**" on every one of its lines
const boldLines = (text) => text.split('\n').map((l) => `**${l}`).join('\n');
const row = (l, r, w) => { const right = String(r ?? ''); const left = String(l ?? '').slice(0, Math.max(1, w - right.length - 1)); return left + ' '.repeat(Math.max(1, w - left.length - right.length)) + right; };
const wrap = (s, w) => wrapWords(s, w);

export const receiptText = (sale, settings, cols = 48, reprint = false) => {
  const w = cols;
  const hr = '-'.repeat(w);
  const isReturn = sale.type === 'return';
  const sign = isReturn ? '-' : '';
  const t = sale.terminal ?? {};
  const h = { ...settings, ...(sale.issuer ?? {}) };   // the branch's BIR header as issued
  const L = [];
  if (settings?.receipt_header) L.push(...wrap(settings.receipt_header, w).map((s) => center(s, w)));
  L.push(boldLines(center(h.trade_name || h.business_name, w)));
  if (h.trade_name) L.push(center(h.business_name, w));
  if (h.address) L.push(...wrap(h.address, w).map((s) => center(s, w)));
  L.push(center(`${sale.vat_registered ? 'VAT REG TIN' : 'NON-VAT REG TIN'} ${h.tin || '-'}${h.branch_code ? `-${h.branch_code}` : ''}`, w));
  if (t.machine_id || t.serial_no) L.push(center(`MIN ${t.machine_id || '-'} S/N ${t.serial_no || '-'}`, w));
  if (t.ptu_number) L.push(center(`PTU ${t.ptu_number}`, w));
  L.push(hr, boldLines(center(isReturn ? 'RETURN / REFUND SLIP' : 'SALES INVOICE', w)));
  if (reprint) L.push(center('*** REPRINT ***', w));
  if (sale.status === 'voided') L.push(boldLines(center('*** VOIDED ***', w)));
  L.push(row(isReturn ? 'Return no.' : 'Invoice no.', sale.number, w));
  if (isReturn && sale.original) L.push(row('For invoice', sale.original.number, w));
  L.push(row('Date', dayjs(sale.completed_at).format('YYYY-MM-DD hh:mm A'), w), row('Terminal', t.code, w), row('Cashier', sale.user?.name, w), hr);
  (sale.lines ?? []).forEach((l) => {
    L.push(...wrap(`${l.name}${l.tax_class === 'exempt' ? ' (VE)' : l.tax_class === 'zero_rated' ? ' (Z)' : ''}`, w));
    (l.modifiers ?? []).forEach((m) => L.push(`  + ${m.name}${m.price ? ` ${formatMoney(m.price)}` : ''}`));
    if (l.serials?.length) L.push(...wrap(`  S/N ${l.serials.join(', ')}`, w));
    L.push(row(`  ${formatQty(l.quantity, l.unit)} x ${formatMoney(l.price)}`, `${sign}${formatMoney(l.gross)}`, w));
  });
  L.push(hr, row('Subtotal', `${sign}${formatMoney(sale.subtotal)}`, w));
  if (sale.discount_amount > 0) L.push(row(`Discount ${Number(sale.discount_pct)}%`, `-${formatMoney(sale.discount_amount)}`, w));
  if (sale.vat_exemption > 0) L.push(row('Less VAT (SC/PWD)', `-${formatMoney(sale.vat_exemption)}`, w));
  if (sale.statutory_discount > 0) L.push(row(`Less ${STATUTORY_LABELS[sale.statutory_type]} disc.`, `-${formatMoney(sale.statutory_discount)}`, w));
  L.push(`**${row(isReturn ? 'REFUND' : 'TOTAL', `${sign}${formatMoney(sale.total)}`, w)}`);
  (sale.payments ?? []).forEach((p) => L.push(row(`${paymentLabel(p)}${p.reference ? ` (${p.reference})` : ''}`, formatMoney(p.method === 'cash' && p.tendered ? p.tendered : p.amount), w)));
  if (sale.change_amount > 0) L.push(`**${row('CHANGE', formatMoney(sale.change_amount), w)}`);
  if (sale.vat_registered) {
    L.push(hr, row('VATable sales', formatMoney(sale.vatable_sales), w), row('VAT 12%', formatMoney(sale.vat_amount), w),
      row('VAT-exempt sales', formatMoney(sale.exempt_sales), w), row('Zero-rated sales', formatMoney(sale.zero_rated_sales), w));
  }
  if (sale.statutory_type || sale.customer) L.push(hr);
  if (sale.statutory_type) L.push(row(`${STATUTORY_LABELS[sale.statutory_type]} ID`, sale.statutory_id_no, w), row('Name', sale.statutory_name, w), '', 'Signature: ____________________');
  if (sale.customer) {
    L.push(row('Customer', sale.customer.name, w));
    if (sale.customer.tin) L.push(row('TIN', sale.customer.tin, w));
    if (sale.points_earned || sale.points_redeemed) L.push(row('Points', `${sale.points_earned ? `+${sale.points_earned}` : ''} ${sale.points_redeemed ? `-${sale.points_redeemed}` : ''}`.trim(), w));
  }
  if (isReturn && sale.reason) L.push(row('Reason', sale.reason, w));
  L.push(hr);
  if (settings?.receipt_footer) L.push(...wrap(settings.receipt_footer, w).map((s) => center(s, w)));
  L.push(center(isReturn ? 'Keep this slip for your records.' : 'This serves as your sales invoice.', w));
  return L.join('\n');
};

export const readingText = (r, settings, cols = 48, cashier = null) => {
  const w = cols;
  const hr = '-'.repeat(w);
  const when = (iso) => (iso ? dayjs(iso).format('YYYY-MM-DD hh:mm A') : '-');
  const h = { ...settings, ...(r.issuer ?? {}) };
  const L = [boldLines(center(h.trade_name || h.business_name, w))];
  if (h.address) L.push(...wrap(h.address, w).map((s) => center(s, w)));
  if (h.tin) L.push(center(`TIN ${h.tin}${h.branch_code ? `-${h.branch_code}` : ''}`, w));
  L.push(hr, boldLines(center(r.kind === 'Z' ? `Z READING #${r.z_number}` : 'X READING', w)),
    row('Terminal', r.terminal?.code, w), row('Shift', `#${r.shift_id}${cashier ? ` ${cashier}` : ''}`, w), row('Opened', when(r.opened_at), w),
    row(r.kind === 'Z' ? 'Closed' : 'Printed', when(r.kind === 'Z' ? r.closed_at : r.generated_at), w),
    ...wrap(`Invoices ${r.first_invoice ? `${r.first_invoice} - ${r.last_invoice}` : 'none'}`, w), hr,
    row(`Gross sales (${r.sales_count})`, formatMoney(r.gross_sales), w), row('Discounts', `-${formatMoney(r.discounts)}`, w),
    row('SC/PWD discounts', `-${formatMoney(r.statutory_discounts)}`, w), row('SC/PWD VAT exemption', `-${formatMoney(r.vat_exemptions)}`, w),
    row(`Returns (${r.returns_count})`, `-${formatMoney(r.returns_total)}`, w), `**${row('NET SALES', formatMoney(r.net_sales), w)}`,
    row(`Voids (${r.voids_count})`, formatMoney(r.voids_total), w), hr,
    row('VATable sales', formatMoney(r.vatable_sales), w), row('VAT amount', formatMoney(r.vat_amount), w),
    row('VAT-exempt sales', formatMoney(r.exempt_sales), w), row('Zero-rated sales', formatMoney(r.zero_rated_sales), w), hr, center('PAYMENTS', w));
  Object.entries(r.payments ?? {}).forEach(([m, p]) => L.push(row(`${METHOD_LABELS[m] ?? m} (${p.count})`, formatMoney(p.amount), w)));
  Object.entries(r.refunds ?? {}).forEach(([m, p]) => L.push(row(`Refund ${METHOD_LABELS[m] ?? m} (${p.count})`, `-${formatMoney(p.amount)}`, w)));
  L.push(hr, center('CASH', w), row('Opening float', formatMoney(r.cash.opening_float), w), row('Cash sales', formatMoney(r.cash.cash_sales), w),
    row('Cash refunds', `-${formatMoney(r.cash.cash_refunds)}`, w), row('Pay-ins', formatMoney(r.cash.pay_in), w), row('Pay-outs', `-${formatMoney(r.cash.pay_out)}`, w),
    row('No-sale openings', String(r.cash.no_sale_count ?? 0), w), `**${row('Expected cash', formatMoney(r.cash.expected), w)}`);
  if (r.kind === 'Z') L.push(row('Counted cash', formatMoney(r.counted_cash), w), `**${row(r.cash_difference < 0 ? 'SHORT' : 'OVER', formatMoney(Math.abs(r.cash_difference)), w)}`);
  L.push(hr, row('Beginning grand total', formatMoney(r.grand_total_beginning), w), row('Ending grand total', formatMoney(r.grand_total_ending), w));
  return L.join('\n');
};
