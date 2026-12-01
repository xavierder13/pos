import axios from '../../api/axiosInstance';

// Terminals (registers) — backend TerminalController (`/terminals`). REST; 422 = field errors.
// Terminal = { id, code, name, location_id, location: {id,code,name}, machine_id (BIR MIN), serial_no, ptu_number,
//              next_invoice_no, next_return_no, next_z_no, grand_total (centavos, never reset),
//              open_shift: { id, opened_at, user: {id,name} } | null, active, created_at, updated_at }
// - getAll({ page, per_page, search, location_id, active, sort: code|name|active|created_at, order }) → { data, meta }
//     (terminal-list | shift-list | sale-list | report-view)
// - getById(id) → { data: Terminal }                    (terminal-list | terminal-edit)
// - create({ code, name, location_id (a store), machine_id, serial_no, ptu_number, active }) → 201 { data }  (terminal-create; code upper-cased)
// - update(id, same) → { data }                          (terminal-edit; sequences are never fields)
// - remove(id) → { message }                             (terminal-delete; 422 once it has shifts or sales → deactivate)
const terminalApi = {
  getAll:  (params)      => axios.get('/terminals', { params }),
  getById: (id)          => axios.get(`/terminals/${id}`),
  create:  (payload)     => axios.post('/terminals', payload),
  update:  (id, payload) => axios.put(`/terminals/${id}`, payload),
  remove:  (id)          => axios.delete(`/terminals/${id}`),
};

export default terminalApi;
