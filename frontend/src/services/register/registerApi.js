import axios from '../../api/axiosInstance';

// Register — backend RegisterCatalogController.
// - catalog() → { large_catalog: bool (true: products is [] and the register searches products()), categories: [{ id, name }],
//                 products: [{ id, sku, barcode, name, category_id, parent_id (variant of), variant_name, unit, price (centavos),
//                              tax_class: vatable|exempt|zero_rated, sc_pwd_eligible, track_stock, tracking: none|batch|serial, modifier_group_ids,
//                              units: [{ id, name, factor, barcode, price (centavos: what one sells for) }] (active selling units) }],
//                 modifier_groups: [{ id, name, min_select, max_select (0 = any), modifiers: [{ id, name, price }] }] (active),
//                 locations: [{ id, code, name }] (active stores), terminals: [{ id, code, name, location_id }] (active),
//                 settings: StoreSettings (see settings/storeSettingApi.js) }   (register-use)
// - products({ search?, category_id?, parent_id? }) → { data: [product + variants_count] } ≤ 60, exact barcode / SKU / unit barcode first;
//     without a search, variants are left out (parent_id lists one product's variants)   (register-use)
// Held tickets (HeldSaleController), shared by the terminals of one store:
// - held(terminalId) → { data: [{ id, label, payload: { lines, discountPct, customer, statutory, note }, total, user, terminal, created_at }] }
// - hold({ id (ULID), terminal_id, label?, payload, total }) → 201 { data, message }  (same id replaces)
// - dropHeld(id) → { message }                                                       (all register-use)
const registerApi = {
  catalog:  ()        => axios.get('/register/catalog'),
  products: (params)  => axios.get('/register/products', { params }),
  held:     (terminalId) => axios.get('/register/held', { params: { terminal_id: terminalId } }),
  hold:     (payload) => axios.post('/register/held', payload),
  dropHeld: (id)      => axios.delete(`/register/held/${id}`),
};

export default registerApi;
