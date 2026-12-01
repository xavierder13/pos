import axios from '../../api/axiosInstance';

// Customers — backend CustomerController (`/customers`). REST; 422 = field errors.
// Customer = { id, code, name, phone, email, address, tin, sc_pwd_type: senior|pwd|null, sc_pwd_id, points, notes, active, created_at, updated_at }
// - getAll({ page, per_page, search (name / code / phone / email), active, sort: code|name|points|active|created_at, order })
//     → { data, meta }                                  (customer-list | register-use)
// - getById(id) → { data: Customer }                    (customer-list | customer-edit)
// - create({ code?, name, phone, email, address, tin, sc_pwd_type, sc_pwd_id, notes, active }) → 201 { data }  (customer-create; code CUS-000001 when blank)
// - update(id, same) → { data }                          (customer-edit; points are never a field)
// - remove(id) → { message }                             (customer-delete; 422 once they have sales)
const customerApi = {
  getAll:  (params)      => axios.get('/customers', { params }),
  getById: (id)          => axios.get(`/customers/${id}`),
  create:  (payload)     => axios.post('/customers', payload),
  update:  (id, payload) => axios.put(`/customers/${id}`, payload),
  remove:  (id)          => axios.delete(`/customers/${id}`),
};

export default customerApi;
