import axios from '../../api/axiosInstance';

// Shifts — backend ShiftController (`/shifts`). Money: integer centavos.
// Shift = { id, status: open|closed, terminal: {id,code,name,location}, user: {id,name}, closer, opening_float,
//           opened_at, closed_at, expected_cash, counted_cash, cash_count: [{ value (centavos), pieces }] | null, cash_difference, z_number, notes,
//           cash_movements?: [{ id, type: pay_in|pay_out, amount, reason, user, created_at }], report?: Report }
// Report (X live / Z frozen) = { kind: X|Z, shift_id, terminal, issuer: { business_name, trade_name, address, tin, branch_code }
//           (the branch's BIR header; older Zs: none, print the settings), opened_at, closed_at, generated_at, sales_count, gross_sales,
//           discounts, statutory_discounts, vat_exemptions, returns_count, returns_total, voids_count, voids_total,
//           net_sales, vatable_sales, vat_amount, exempt_sales, zero_rated_sales, payments: { method: {amount,count} },
//           refunds: { method: {amount,count} }, first_invoice, last_invoice, grand_total_beginning, grand_total_ending,
//           cash: { opening_float, cash_sales, cash_refunds, pay_in, pay_out, no_sale_count, expected }, z_number?, counted_cash?, cash_count?, cash_difference?,
//           blind? (true: blind close and an open shift seen without shift-list: cash.expected / cash_sales / cash_refunds are null and
//           payments.cash / refunds.cash are left out) }
// - list({ terminal_id, user_id, status, date_from, date_to, page, per_page, sort: opened_at|closed_at, order }) → { data, meta }  (shift-list)
// - current(terminalId) → { data: Shift with report | null }        (shift-use | shift-list)
// - get(id) → { data: Shift with report }                            (shift-use | shift-list)
// - open({ terminal_id, opening_float }) → 201 { data, message }     (shift-use; 422 if one is open)
// - cash(id, { type: pay_in|pay_out|no_sale, amount (not for no_sale), reason }) → { data, message }   (shift-use; no_sale = drawer opened without a sale)
// - close(id, { counted_cash?, cash_count? [{ value: one of DENOMINATIONS, pieces }] (its total = the count; both given must agree), notes? })
//     → { data (report kind Z), message }  (shift-use; 422 when the count and the total disagree)
const shiftApi = {
  list:    (params)      => axios.get('/shifts', { params }),
  current: (terminalId)  => axios.get('/shifts/current', { params: { terminal_id: terminalId } }),
  get:     (id)          => axios.get(`/shifts/${id}`),
  open:    (payload)     => axios.post('/shifts', payload),
  cash:    (id, payload) => axios.post(`/shifts/${id}/cash`, payload),
  close:   (id, payload) => axios.post(`/shifts/${id}/close`, payload),
};

export default shiftApi;
