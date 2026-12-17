// src/utils/denominations.js — Philippine bills and coins in centavos, largest first (mirror of backend
// Shift::DENOMINATIONS; ₱20 is both a bill and a coin: one row). Used by the close's cash count and the Z reading.
export const DENOMINATIONS = [100000, 50000, 20000, 10000, 5000, 2000, 1000, 500, 100, 25, 5, 1];

export const denominationLabel = (value) => (value >= 100 ? `₱${(value / 100).toLocaleString('en-PH')}` : `${value}¢`);

// [{ value, pieces }] → total centavos
export const countTotal = (rows = []) => rows.reduce((sum, r) => sum + r.value * (r.pieces || 0), 0);

// the grid's { [denomination]: pieces } → [{ value, pieces }] largest first, empty rows left out (the API's cash_count)
export const toRows = (value = {}) => DENOMINATIONS.filter((d) => value[d] > 0).map((d) => ({ value: d, pieces: value[d] }));
