import axios from '../../api/axiosInstance';

// Store settings — backend StoreSettingController. Rates in basis points (1200 = 12 %); money in centavos.
// Settings = { business_name, trade_name, address, tin, branch_code, vat_registered, vat_rate_bp, sc_pwd_discount_bp,
//              max_discount_bp, loyalty_enabled, points_earn_per, point_value, receipt_header, receipt_footer,
//              ewallet_qr (data:image/png|jpeg|webp;base64,… ≤ ~500 KB, shown on the payment screen), ewallet_qr_label, updated_at,
//              erp_connected (read only: purchasing and stock documents are done in the ERP) }
// - get() → { data: Settings }                   (every signed-in user)
// - update(Settings) → { data, message }         (store-setting-edit)
const storeSettingApi = {
  get:    ()        => axios.get('/store-settings'),
  update: (payload) => axios.put('/store-settings', payload),
};

export default storeSettingApi;
