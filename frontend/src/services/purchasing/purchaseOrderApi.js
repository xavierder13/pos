import axios from '../../api/axiosInstance';

// Purchase orders — backend PurchaseOrderController (`/purchase-orders`). unit_cost/total: centavos.
// PO = { id, number, status: draft|ordered|partial|received|cancelled, supplier: {id,code,name,phone,email,payment_terms},
//        location: {id,code,name}, user, expected_date, note, total, ordered_at, lines_count?,
//        lines?: [{ id, product_id, product: {id,sku,name,unit}, quantity, received_quantity, unit_cost }],
//        receipts?: [{ id, number, reference, user, created_at }], created_at }
// - list({ search, status, supplier_id, location_id, page, per_page }) → { data, meta }    (purchase-order-list)
// - get(id) → { data: PO }                                                                 (purchase-order-list)
// - create({ supplier_id, location_id, expected_date?, note?, lines: [{ product_id, quantity, unit_cost }] }) → 201   (purchase-order-create)
// - update(id, same) → { data }  (draft only)                                              (purchase-order-edit)
// - remove(id) (draft only) · order(id) (send) · cancel(id) (nothing received yet)         (purchase-order-edit)
// - receive(id, { reference?, note?, lines: [{ line_id, quantity, unit_cost?, lot_no?, expiry_date?, serials? }] }) → 201 { data: StockDocument }   (purchase-order-receive)
const purchaseOrderApi = {
  list:    (params)      => axios.get('/purchase-orders', { params }),
  get:     (id)          => axios.get(`/purchase-orders/${id}`),
  create:  (payload)     => axios.post('/purchase-orders', payload),
  update:  (id, payload) => axios.put(`/purchase-orders/${id}`, payload),
  remove:  (id)          => axios.delete(`/purchase-orders/${id}`),
  order:   (id)          => axios.post(`/purchase-orders/${id}/order`),
  cancel:  (id)          => axios.post(`/purchase-orders/${id}/cancel`),
  receive: (id, payload) => axios.post(`/purchase-orders/${id}/receive`, payload),
};

export const PO_STATUS = {
  draft: { label: 'Draft', color: 'default' },
  ordered: { label: 'Ordered', color: 'blue' },
  partial: { label: 'Partly received', color: 'orange' },
  received: { label: 'Received', color: 'green' },
  cancelled: { label: 'Cancelled', color: 'red' },
};

export default purchaseOrderApi;
