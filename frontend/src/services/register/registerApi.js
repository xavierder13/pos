import axios from '../../api/axiosInstance';

// Register — backend RegisterCatalogController.
// - catalog() → { categories: [{ id, name }],
//                 products: [{ id, sku, barcode, name, category_id, unit, price (centavos), tax_class: vatable|exempt|zero_rated,
//                              sc_pwd_eligible, track_stock }],
//                 locations: [{ id, code, name }],   (active store locations)
//                 terminals: [{ id, code, name, location_id, location: {id,code,name} }],   (active tills at active stores)
//                 vat_rate_bp (1200 = 12 %),
//                 statutory_discounts: [{ type: senior|pwd, label, rate_bp, vat_exempt }] }   (register-use)
// Completing a sale is saleApi.complete (POST /sales).
const registerApi = {
  catalog: () => axios.get('/register/catalog'),
};

export default registerApi;
