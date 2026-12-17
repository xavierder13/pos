// src/pages/register/sellingUnits.js — a product's selling units (pack, box) as things the register can add: each is the
// product with the unit's id, name (the line's unit) and price. `variant_name` labels the choice in OptionsModal.

// one product → the unit as a product-like item (unit null = the base unit)
export const asUnit = (product, unit) => (unit
  ? { ...product, unit_id: unit.id, unit: unit.name, price: unit.price, barcode: unit.barcode, units: [],
    variant_name: `${unit.name} · ${unit.factor} ${product.unit}` }
  : { ...product, unit_id: null, units: [], variant_name: `1 ${product.unit}` });

// the choices for a product with units: the base unit first, then each unit
export const unitChoices = (product) => [asUnit(product, null), ...(product.units ?? []).map((u) => asUnit(product, u))];

// a scanned code that is one of the product's unit barcodes → that unit, else null
export const unitByBarcode = (product, code) => {
  const u = (product.units ?? []).find((x) => x.barcode && x.barcode.toLowerCase() === code);
  return u ? asUnit(product, u) : null;
};
