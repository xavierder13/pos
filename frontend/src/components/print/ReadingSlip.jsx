// src/components/print/ReadingSlip.jsx — an X reading (open shift, live) or Z reading (closed, frozen)
// for the roll printer: sales, deductions, VAT breakdown, payments, cash count, accumulated grand totals.

import dayjs from 'dayjs';
import './print.css';
import { formatMoney } from '../../utils/money';
import { denominationLabel } from '../../utils/denominations';
import { METHOD_LABELS } from '../../services/sales/saleApi';

const Row = ({ label, value, className }) => (
  <div className={`row ${className ?? ''}`}><span>{label}</span><span>{value}</span></div>
);
const when = (iso) => (iso ? dayjs(iso).format('YYYY-MM-DD hh:mm A') : '—');

// the header is the branch's as of the reading (r.issuer; frozen on a Z), else today's settings
const ReadingSlip = ({ report: r, settings, cashier }) => {
  const h = { ...settings, ...(r.issuer ?? {}) };
  return (
    <div className="slip">
      <h1>{h.trade_name || h.business_name}</h1>
      {h.address && <div className="c">{h.address}</div>}
      {h.tin && <div className="c">TIN {h.tin}{h.branch_code ? `-${h.branch_code}` : ''}</div>}
      <hr />
      <div className="title">{r.kind === 'Z' ? `Z READING #${r.z_number}` : 'X READING'}</div>
      <Row label="Terminal" value={`${r.terminal?.code}`} />
      <Row label="Shift" value={`#${r.shift_id}${cashier ? ` · ${cashier}` : ''}`} />
      <Row label="Opened" value={when(r.opened_at)} />
      <Row label={r.kind === 'Z' ? 'Closed' : 'Printed'} value={when(r.kind === 'Z' ? r.closed_at : r.generated_at)} />
      <Row label="Invoices" value={r.first_invoice ? `${r.first_invoice} – ${r.last_invoice}` : 'none'} />
      <hr />
      <Row label={`Gross sales (${r.sales_count})`} value={formatMoney(r.gross_sales)} />
      <Row label="Discounts" value={`−${formatMoney(r.discounts)}`} />
      <Row label="SC/PWD discounts" value={`−${formatMoney(r.statutory_discounts)}`} />
      <Row label="SC/PWD VAT exemption" value={`−${formatMoney(r.vat_exemptions)}`} />
      <Row label={`Returns (${r.returns_count})`} value={`−${formatMoney(r.returns_total)}`} />
      <Row className="big" label="NET SALES" value={formatMoney(r.net_sales)} />
      <Row label={`Voids (${r.voids_count})`} value={formatMoney(r.voids_total)} />
      <hr />
      <Row label="VATable sales" value={formatMoney(r.vatable_sales)} />
      <Row label="VAT amount" value={formatMoney(r.vat_amount)} />
      <Row label="VAT-exempt sales" value={formatMoney(r.exempt_sales)} />
      <Row label="Zero-rated sales" value={formatMoney(r.zero_rated_sales)} />
      <hr />
      <div className="title">PAYMENTS</div>
      {Object.entries(r.payments ?? {}).map(([m, p]) => <Row key={m} label={`${METHOD_LABELS[m] ?? m} (${p.count})`} value={formatMoney(p.amount)} />)}
      {Object.entries(r.refunds ?? {}).map(([m, p]) => <Row key={`r${m}`} label={`Refund ${METHOD_LABELS[m] ?? m} (${p.count})`} value={`−${formatMoney(p.amount)}`} />)}
      <hr />
      <div className="title">CASH</div>
      <Row label="Opening float" value={formatMoney(r.cash.opening_float)} />
      {!r.blind && <Row label="Cash sales" value={formatMoney(r.cash.cash_sales)} />}
      {!r.blind && <Row label="Cash refunds" value={`−${formatMoney(r.cash.cash_refunds)}`} />}
      <Row label="Pay-ins" value={formatMoney(r.cash.pay_in)} />
      <Row label="Pay-outs" value={`−${formatMoney(r.cash.pay_out)}`} />
      <Row label="No-sale openings" value={r.cash.no_sale_count ?? 0} />
      {!r.blind && <Row className="big" label="Expected cash" value={formatMoney(r.cash.expected)} />}
      {r.kind === 'Z' && (
        <>
          {r.cash_count?.length > 0 && (
            <>
              <div className="title">CASH COUNT</div>
              {r.cash_count.map((c) => <Row key={c.value} label={`${denominationLabel(c.value)} × ${c.pieces}`} value={formatMoney(c.value * c.pieces)} />)}
            </>
          )}
          <Row label="Counted cash" value={formatMoney(r.counted_cash)} />
          <Row className="big" label={r.cash_difference < 0 ? 'SHORT' : 'OVER'} value={formatMoney(Math.abs(r.cash_difference))} />
        </>
      )}
      <hr />
      <Row label="Beginning grand total" value={formatMoney(r.grand_total_beginning)} />
      <Row label="Ending grand total" value={formatMoney(r.grand_total_ending)} />
    </div>
  );
};

export default ReadingSlip;
