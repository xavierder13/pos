import axios from '../../api/axiosInstance';

// POS ↔ ERP — backend ErpController. The ERP (~/projects/erp) owns items, prices, customers, stock and purchasing; each
// closed shift goes up from an outbox (erp:sync every 5 min, and right after the close).
// Connection = { enabled, connected (enabled + address + client ID + secret), base_url, client_id, has_secret (the secret
//   is never sent back), last_pull_at, last_pull: Pull|null, uploads: { pending?, sending?, posted?, failed? } (counts),
//   locations: [{ id, code, name, type, erp_store_code }] }
// Upload = { id, status: pending|sending|posted|failed, attempts, message (why it isn't posted), http_status, erp_shift_id,
//   next_attempt_at, sent_at, posted_at, shift: { id, z_number, opened_at, closed_at, terminal, location {id, code, name} } }
// Pull = { id, status: running|ok|failed, counts: { products, prices, customers, stock_adjusted, warnings[] }, message, user {id, name},
//   started_at, finished_at }
// - getConnection() → { data: Connection }                                         erp-connection-edit | erp-sync-list
// - saveConnection({ enabled, base_url, client_id, client_secret? (blank = keep; required again when base_url or client_id
//     changes: 422 errors.client_secret) }) → { data, message }   erp-connection-edit
// - test() → { data: { signed_in, stores: [{ location, ok, store?, message? }] } } · 422 { message }      erp-connection-edit
// - uploads({ status, page, per_page }) → { data: [Upload], meta }                  erp-sync-list
// - sendAll() → { data: { sent, posted, failed }, message }                         erp-sync-run
// - retry(id) → { data: { id, status, message }, message } · 422 when still not posted   erp-sync-run
// - pulls({ page, per_page }) → { data: [Pull], meta }                              erp-sync-list
// - pull() → { data: Pull, message } · 422 when it failed                           erp-sync-run
const erpApi = {
  getConnection:  ()        => axios.get('/erp/connection'),
  saveConnection: (payload) => axios.put('/erp/connection', payload),
  test:           ()        => axios.post('/erp/connection/test'),
  uploads:        (params)  => axios.get('/erp/uploads', { params }),
  sendAll:        ()        => axios.post('/erp/uploads/send'),
  retry:          (id)      => axios.post(`/erp/uploads/${id}/retry`),
  pulls:          (params)  => axios.get('/erp/pulls', { params }),
  pull:           ()        => axios.post('/erp/pulls'),
};

export default erpApi;
