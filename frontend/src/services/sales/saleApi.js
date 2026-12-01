import axios from '../../api/axiosInstance';

// Sales & refunds — backend SaleController (`/sales`). Money is integer centavos; quantities decimals.
// Sale = { id, client_id, type: sale|refund, number, display_number (SI-000000124 | RF-000000003), status,
//          terminal: {id,code,name,machine_id,serial_no,ptu_no}, location: {id,code,name,address}, user: {id,name},
//          vat_rate_bp, discount_pct, subtotal, discount_amount, sc_pwd_discount_amount, vat_exempt_amount, total,
//          vatable_sales, vat_amount, vat_exempt_sales, zero_rated_sales, paid_amount, change_amount,
//          statutory: { type, label, name, id_no, tin } | null  (id_no / tin masked ••••1234 in the list, full in getById), reason, restocked, note, lines_count?,
//          lines?: [{ id, original_line_id, product_id, sku, name, unit, tax_class, invoice_class, sc_pwd_applied,
//                     quantity, refunded_quantity, unit_price, gross_amount, discount_amount, vat_exempt_amount,
//                     net_amount, vat_amount }],
//          payments?: [{ id, method: cash|card|ewallet, amount, reference }],
//          original?: { id, display_number, completed_at } | null,
//          refunds?: [{ id, display_number, total, reason, user: {id,name}, completed_at }], completed_at }
// - complete({ client_id (ULID made here: a retry is the same sale), terminal_id, lines: [{ product_id, quantity }],
//              discount_pct? (0–99.99), statutory?: { type, name, id_no, tin? }, payments: [{ method, amount, reference? }],
//              expected_total, note? }) → 201 { data: Sale } (200 when that client_id was already stored)
//     (register-use; manual discount also sale-discount → else 403; 422: total ≠ the server's (prices changed),
//      payments short, card/e-wallet over the total, SC/PWD with no eligible item or with a manual discount)
// - getAll({ type, terminal_id, location_id, user_id, date_from, date_to, statutory: 1, search (number or SC/PWD name),
//            page, per_page, sort: number|completed_at|total, order }) → { data: [Sale], meta }   (sale-list)
//     (a client_id already stored answers 200 only when cashier, terminal and total match; else 422)
// - getById(id) → { data: Sale with lines, payments, original, refunds }                       (sale-list)
// - refund(id, { terminal_id (a till of the sale's store, else 422), reason, restock (default true), method, reference?, note?,
//                lines: [{ sale_line_id, quantity (≤ what is left) }] }) → 201 { data: Sale (type refund) } (sale-refund)
const saleApi = {
  complete: (payload)     => axios.post('/sales', payload),
  getAll:   (params)      => axios.get('/sales', { params }),
  getById:  (id)          => axios.get(`/sales/${id}`),
  refund:   (id, payload) => axios.post(`/sales/${id}/refunds`, payload),
};

export const PAYMENT_METHODS = {
  cash: { label: 'Cash' },
  card: { label: 'Card' },
  ewallet: { label: 'E-wallet' },
};

export const SALE_TYPES = {
  sale: { label: 'Sale', color: 'blue' },
  refund: { label: 'Refund', color: 'volcano' },
};

export default saleApi;
