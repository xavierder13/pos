import axios from '../../api/axiosInstance';

// Suppliers — backend SupplierController (`/suppliers`). REST; 422 = field errors.
// Supplier = { id, code, name, contact_person, phone, email, address, tin, payment_terms (days), notes, active, created_at, updated_at }
// - getAll({ page, per_page, search, active, sort: code|name|active|created_at, order }) → { data, meta }
//     (supplier-list | purchase-order-list | inventory-receive)
// - getById(id) → { data: Supplier }                    (supplier-list | supplier-edit)
// - create({ code?, name, contact_person, phone, email, address, tin, payment_terms, notes, active }) → 201 { data }  (supplier-create; SUP-000001 when blank)
// - update(id, same) → { data }                          (supplier-edit)
// - remove(id) → { message }                             (supplier-delete; 422 once it has orders or receipts)
const supplierApi = {
  getAll:  (params)      => axios.get('/suppliers', { params }),
  getById: (id)          => axios.get(`/suppliers/${id}`),
  create:  (payload)     => axios.post('/suppliers', payload),
  update:  (id, payload) => axios.put(`/suppliers/${id}`, payload),
  remove:  (id)          => axios.delete(`/suppliers/${id}`),
};

export default supplierApi;
