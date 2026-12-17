// src/components/inputs/CashCountGrid.jsx — count the drawer by bill and coin: pieces per denomination, each row's
// amount and the total. Controlled: value = { [denomination]: pieces }, onChange(next). Enter moves to the next row.
import { InputNumber, Typography } from 'antd';
import { DENOMINATIONS, denominationLabel } from '../../utils/denominations';
import { formatMoney } from '../../utils/money';

const CashCountGrid = ({ value = {}, onChange }) => {
  const set = (d, pieces) => onChange?.({ ...value, [d]: pieces ?? 0 });
  const total = DENOMINATIONS.reduce((s, d) => s + d * (value[d] || 0), 0);
  const next = (i) => document.getElementById(`count-${DENOMINATIONS[i + 1]}`)?.focus();

  return (
    <div>
      <div style={{ display: 'grid', gridTemplateColumns: '1fr 1fr', columnGap: 16, rowGap: 6 }}>
        {DENOMINATIONS.map((d, i) => (
          <div key={d} style={{ display: 'grid', gridTemplateColumns: '64px 90px 1fr', alignItems: 'center', gap: 8 }}>
            <strong>{denominationLabel(d)}</strong>
            <InputNumber id={`count-${d}`} min={0} max={100000} precision={0} value={value[d] || null} placeholder="0"
              autoFocus={i === 0} onChange={(v) => set(d, v)} onPressEnter={() => next(i)} style={{ width: '100%' }} aria-label={`${denominationLabel(d)} pieces`} />
            <span className="money muted-sm" style={{ textAlign: 'right' }}>{value[d] ? formatMoney(d * value[d]) : ''}</span>
          </div>
        ))}
      </div>
      <Typography.Title level={4} style={{ textAlign: 'right', margin: '12px 0 0' }}>Total <span className="money">{formatMoney(total)}</span></Typography.Title>
    </div>
  );
};

export default CashCountGrid;
