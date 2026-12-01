// src/utils/tax.js — Philippine VAT classes (target market; pos-domain → areas/ph-compliance.md).
// Prices are VAT-inclusive; each product has a tax class. The VAT rate itself comes from the API
// (GET /register/catalog → vat_rate_bp; backend config/pos.php).

export const TAX_CLASSES = {
  vatable: { label: 'VATable', color: 'blue' },
  exempt: { label: 'VAT-exempt', color: 'gold' },
  zero_rated: { label: 'Zero-rated', color: 'purple' },
};

export const TAX_CLASS_OPTIONS = Object.entries(TAX_CLASSES).map(([value, { label }]) => ({ value, label }));
