import axios from '../../api/axiosInstance';

// Reports — backend ReportController. Days are the store's calendar days. Money: integer centavos.
// - sales({ date_from, date_to, location_id?, terminal_id?, user_id? }) → { data: {
//     summary: { sales_count, returns_count, gross_sales, discounts, statutory_discounts, vat_exemptions, returns_total,
//                net_sales, vatable_sales, vat_amount, exempt_sales, zero_rated_sales, voids_count, voids_total, average_sale },
//     by_day: [{ day, sales_count, net_sales, vat_amount }], by_payment: [{ method, count, taken, refunded, net }],
//     by_cashier: [{ id, name, sales_count, net_sales }], by_product: [{ product_id, sku, name, unit, quantity, net_sales }] (top 50),
//     by_category: [{ id, name, net_sales }],
//     statutory: [{ id, number, type, completed_at, statutory_type, name, id_no, gross, discount, vat_exemption, total }] } }  (report-view; ≤ 1 year)
// - journal({ date_from, date_to, terminal_id?, location_id? }) → e-journal-<from>-<to>.csv (blob): every sale / return / void (BIR e-journal)
// - dailySales(same) → daily-sales-<from>-<to>.csv (blob): per day per terminal, invoice range, grand totals, VAT breakdown   (report-view)
// - today({ location_id? }) → { data: { date, summary, by_payment, top_products } }   (report-view | register-use)
const reportApi = {
  sales: (params) => axios.get('/reports/sales', { params }),
  today: (params) => axios.get('/reports/today', { params }),
  journal:    (params) => axios.get('/reports/journal', { params, responseType: 'blob' }),
  dailySales: (params) => axios.get('/reports/daily-sales', { params, responseType: 'blob' }),
};

export default reportApi;
