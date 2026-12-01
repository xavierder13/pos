import axios from '../../api/axiosInstance';

// Terminals (tills) — backend TerminalController (`/terminals`). REST; 422 = field errors.
// Terminal = { id, code, name, location_id, location: {id,code,name}, machine_id (BIR MIN), serial_no, ptu_no,
//              last_invoice_no, last_refund_no, accumulated_sales, accumulated_refunds (centavos, read-only:
//              only sales move them; returned only to users with terminal-list), active, created_at, updated_at }
// - getAll({ page, per_page, search, location_id, active, sort: code|name|active|created_at, order })
//     → { data: [Terminal], meta: { current_page, per_page, total } }   (terminal-list | register-use | sale-list)
// - getById(id) → { data: Terminal }                    (terminal-list | terminal-edit)
// - create({ code, name, location_id (a store), machine_id, serial_no, ptu_no, active }) → 201 { data } (terminal-create)
// - update(id, same) → { data }                          (terminal-edit; 422 changing code, store, MIN, serial or PTU once it has sales)
// - remove(id) → { message }                             (terminal-delete; 422 once it has sales: deactivate instead)
const terminalApi = {
  getAll:  (params)      => axios.get('/terminals', { params }),
  getById: (id)          => axios.get(`/terminals/${id}`),
  create:  (payload)     => axios.post('/terminals', payload),
  update:  (id, payload) => axios.put(`/terminals/${id}`, payload),
  remove:  (id)          => axios.delete(`/terminals/${id}`),
};

export default terminalApi;
