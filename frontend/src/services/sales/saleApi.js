import axios from '../../api/axiosInstance';

// Sales & returns — backend SaleController (`/sales`). Money: integer centavos; quantities decimals.
// Sale = { id (ULID), number, type: sale|return, status: completed|voided, original: {id,number,completed_at}|null,
//          terminal: {id,code,name,machine_id,serial_no,ptu_number}, location: {id,code,name,address}, shift_id,
//          user: {id,name}, customer: {id,code,name,tin,address,points}|null, vat_registered, issuer: { business_name, trade_name, address, tin, branch_code } | null (the BIR header
//          it was issued under: its till location's branch; null on older sales = print the store settings), discount_pct,
//          statutory_type: senior|pwd|null, statutory_id_no, statutory_name,
//          subtotal, discount_amount, statutory_discount, vat_exemption, vatable_sales, vat_amount, exempt_sales,
//          zero_rated_sales, total, paid_amount, change_amount, points_earned, points_redeemed, reason, note,
//          lines?: [{ id, product_id, original_line_id, sku, name, unit (the selling unit's name when sold by pack / box), unit_id, unit_factor (base units per quantity), tax_class, sc_pwd_eligible, price (incl. modifiers), modifiers: [{ id, group, name, price }], lots: [{ lot_id, lot_no, expiry_date, quantity }], serials: [..], quantity, gross,
//                     discount_amount, statutory_discount, vat_exemption, vat_amount, net_total, returned_quantity, restock }],
//          payments?: [{ id, method: cash|card|ewallet|points, provider (ewallet), amount, tendered, reference }],
//          returns?: [{ id, number, total, completed_at }], lines_count?, completed_at, voided_at, voider, void_reason }
// - list({ search, type, status, statutory, terminal_id, location_id, user_id, customer_id, shift_id, date_from, date_to, page, per_page })
//     → { data: [Sale], meta }                                                  (sale-list | sale-return)
// - get(id) → { data: Sale }                                                   (sale-list | sale-return | register-use)
// - lookup(number) → { data: Sale } | 404                                      (sale-list | sale-return | register-use)
// override_pin (complete, createReturn): a supervisor's POS PIN when the cashier lacks sale-discount-override /
//   sale-return; 403 "needs a manager PIN" / "Wrong PIN.", 429 after 5 wrong PINs a minute. Sale.approver = { id, name } | null.
// - complete({ id, terminal_id, customer_id?, discount_pct?, statutory?: {type,id_no,name},
//              lines: [{ product_id, unit_id? (a selling unit: pack / box; priced at its price, stock moves quantity × its factor), quantity, modifier_ids?, serials? (serial-tracked: one per unit) }], payments: [{ method, provider? (ewallet: gcash|maya|qrph|other, required), amount, reference? (required for ewallet) }], note?, held_sale_id? })
//     → 201 { data: Sale, message } (200 = the same id again)                 (register-use; 422 rules, 403 discount over limit)
// - void(id, { reason }) → { data: Sale, message }                             (sale-void; only while the shift is open)
// - createReturn(id, { id, terminal_id, reason, override_pin?, refund_method: cash|card|ewallet, reference?,
//                      lines: [{ sale_line_id, quantity, restock, serials? (serial lines) }] }) → 201 { data: Sale (type return), message }   (sale-return | register-use + PIN)
const saleApi = {
  list:         (params)      => axios.get('/sales', { params }),
  get:          (id)          => axios.get(`/sales/${id}`),
  lookup:       (number)      => axios.get('/sales/lookup', { params: { number } }),
  complete:     (payload)     => axios.post('/sales', payload),
  void:         (id, payload) => axios.post(`/sales/${id}/void`, payload),
  createReturn: (id, payload) => axios.post(`/sales/${id}/returns`, payload),
};

export const METHOD_LABELS = { cash: 'Cash', card: 'Card', ewallet: 'E-wallet', points: 'Points' };
export const EWALLET_PROVIDERS = { gcash: 'GCash', maya: 'Maya', qrph: 'QR Ph', other: 'Other' };
export const paymentLabel = (p) => (p.method === 'ewallet' && p.provider ? EWALLET_PROVIDERS[p.provider] ?? p.provider : METHOD_LABELS[p.method] ?? p.method);
export const STATUTORY_LABELS = { senior: 'Senior citizen', pwd: 'PWD' };

export default saleApi;
