import axios from '../../api/axiosInstance';

// Modifier groups — backend ModifierGroupController (`/modifier-groups`). REST; 422 = field errors.
// ModifierGroup = { id, name, min_select (1 = required), max_select (0 = no limit), active,
//                   modifiers: [{ id, name, price (centavos, added to the line), active }], products_count, created_at, updated_at }
// - getAll({ page, per_page, search, active, sort: name|active|created_at, order }) → { data, meta }
//     (modifier-group-list | product-create | product-edit)
// - getById(id) → { data }                               (modifier-group-list | modifier-group-edit)
// - create({ name, min_select, max_select, active, modifiers: [{ id?, name, price, active }] }) → 201 { data }  (modifier-group-create)
// - update(id, same: the full list; rows without id are new, missing ones removed) → { data }                 (modifier-group-edit)
// - remove(id) → { message }                             (modifier-group-delete; products lose the group, past sales keep their snapshot)
const modifierGroupApi = {
  getAll:  (params)      => axios.get('/modifier-groups', { params }),
  getById: (id)          => axios.get(`/modifier-groups/${id}`),
  create:  (payload)     => axios.post('/modifier-groups', payload),
  update:  (id, payload) => axios.put(`/modifier-groups/${id}`, payload),
  remove:  (id)          => axios.delete(`/modifier-groups/${id}`),
};

export default modifierGroupApi;
