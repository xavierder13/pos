// src/pages/shifts/OverShort.jsx — a cash count's difference: Balanced / Over ₱x / Short ₱x.

import { formatMoney } from '../../utils/money';
import { COLORS } from '../../utils/theme';

const OverShort = ({ value }) => (value === null || value === undefined ? '—' : (
  <span className="money" style={{ color: value === 0 ? COLORS.success : COLORS.error, fontWeight: 700 }}>
    {value === 0 ? 'Balanced' : `${value < 0 ? 'Short' : 'Over'} ${formatMoney(Math.abs(value))}`}
  </span>
));

export default OverShort;
