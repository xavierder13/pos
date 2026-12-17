// src/components/print/Receipt.jsx
//
// A sale's invoice / a return's slip, laid out for an 80 mm roll (pos-domain → ph-compliance): the
// business header (registered name, trade name, address, VAT REG TIN or NON-VAT + branch), the
// machine (MIN / serial / PTU), the invoice number and date, the lines, the VAT breakdown, payments,
// the buyer (senior / PWD ID and name, customer TIN), and the footer. Reads only what the sale stored.

import dayjs from 'dayjs';
import './print.css';
import { formatMoney } from '../../utils/money';
import { formatQty } from '../../utils/quantity';
import { STATUTORY_LABELS, paymentLabel } from '../../services/sales/saleApi';

const Row = ({ label, value, className }) => (
  <div className={`row ${className ?? ''}`}><span>{label}</span><span>{value}</span></div>
);

const Receipt = ({ sale, settings, reprint = false }) => {
  const isReturn = sale.type === 'return';
  const vat = sale.vat_registered;
  const sign = isReturn ? '−' : '';
  const t = sale.terminal ?? {};
  const h = { ...settings, ...(sale.issuer ?? {}) };   // the BIR header the sale was issued under (its branch); older sales: today's settings

  return (
    <div className="slip">
      {settings?.receipt_header && <div className="c">{settings.receipt_header}</div>}
      <h1>{h.trade_name || h.business_name}</h1>
      {h.trade_name && <div className="c">{h.business_name}</div>}
      {h.address && <div className="c">{h.address}</div>}
      <div className="c">{vat ? 'VAT REG TIN' : 'NON-VAT REG TIN'} {h.tin || '—'}{h.branch_code ? `-${h.branch_code}` : ''}</div>
      {(t.machine_id || t.serial_no) && <div className="c muted">MIN {t.machine_id || '—'} · S/N {t.serial_no || '—'}</div>}
      {t.ptu_number && <div className="c muted">PTU {t.ptu_number}</div>}
      <hr />
      <div className="title">{isReturn ? 'RETURN / REFUND SLIP' : 'SALES INVOICE'}</div>
      {reprint && <div className="c">*** REPRINT ***</div>}
      {sale.status === 'voided' && <div className="void">VOIDED</div>}
      <Row label={isReturn ? 'Return no.' : 'Invoice no.'} value={sale.number} />
      {isReturn && sale.original && <Row label="For invoice" value={sale.original.number} />}
      <Row label="Date" value={dayjs(sale.completed_at).format('YYYY-MM-DD hh:mm A')} />
      <Row label="Terminal" value={t.code} />
      <Row label="Cashier" value={sale.user?.name} />
      <hr />
      {sale.lines?.map((l) => (
        <div key={l.id} className="item">
          <div>{l.name}{l.tax_class === 'exempt' ? ' (VE)' : l.tax_class === 'zero_rated' ? ' (Z)' : ''}</div>
          {l.modifiers?.map((m) => <div key={m.id} className="sub">+ {m.name}{m.price ? ` ${formatMoney(m.price)}` : ''}</div>)}
          {l.serials?.length > 0 && <div className="sub">S/N {l.serials.join(', ')}</div>}
          <Row className="sub" label={`${formatQty(l.quantity, l.unit)} × ${formatMoney(l.price)}`} value={`${sign}${formatMoney(l.gross)}`} />
          {(l.statutory_discount > 0 || l.vat_exemption > 0) && (
            <Row className="sub" label={`  less VAT ${formatMoney(l.vat_exemption)} · ${STATUTORY_LABELS[sale.statutory_type] ?? ''} ${formatMoney(l.statutory_discount)}`} value="" />
          )}
        </div>
      ))}
      <hr />
      <Row label="Subtotal" value={`${sign}${formatMoney(sale.subtotal)}`} />
      {sale.discount_amount > 0 && <Row label={`Discount ${Number(sale.discount_pct)}%`} value={`−${formatMoney(sale.discount_amount)}`} />}
      {sale.vat_exemption > 0 && <Row label="Less VAT (SC/PWD)" value={`−${formatMoney(sale.vat_exemption)}`} />}
      {sale.statutory_discount > 0 && <Row label={`Less ${STATUTORY_LABELS[sale.statutory_type]} disc.`} value={`−${formatMoney(sale.statutory_discount)}`} />}
      <Row className="big" label={isReturn ? 'REFUND' : 'TOTAL'} value={`${sign}${formatMoney(sale.total)}`} />
      {sale.payments?.map((p) => (
        <Row key={p.id} label={`${paymentLabel(p)}${p.reference ? ` (${p.reference})` : ''}`}
          value={formatMoney(p.method === 'cash' && p.tendered ? p.tendered : p.amount)} />
      ))}
      {sale.change_amount > 0 && <Row className="big" label="CHANGE" value={formatMoney(sale.change_amount)} />}
      {vat && (
        <>
          <hr />
          <Row label="VATable sales" value={formatMoney(sale.vatable_sales)} />
          <Row label="VAT 12%" value={formatMoney(sale.vat_amount)} />
          <Row label="VAT-exempt sales" value={formatMoney(sale.exempt_sales)} />
          <Row label="Zero-rated sales" value={formatMoney(sale.zero_rated_sales)} />
        </>
      )}
      {(sale.statutory_type || sale.customer) && <hr />}
      {sale.statutory_type && (
        <>
          <Row label={`${STATUTORY_LABELS[sale.statutory_type]} ID`} value={sale.statutory_id_no} />
          <Row label="Name" value={sale.statutory_name} />
          <div>Signature: ____________________</div>
        </>
      )}
      {sale.customer && (
        <>
          <Row label="Customer" value={sale.customer.name} />
          {sale.customer.tin && <Row label="TIN" value={sale.customer.tin} />}
          {(sale.points_earned > 0 || sale.points_redeemed > 0) && (
            <Row label="Points" value={`${sale.points_earned ? `+${sale.points_earned}` : ''} ${sale.points_redeemed ? `−${sale.points_redeemed}` : ''}`} />
          )}
        </>
      )}
      {isReturn && sale.reason && <Row label="Reason" value={sale.reason} />}
      <hr />
      {settings?.receipt_footer && <div className="c">{settings.receipt_footer}</div>}
      <div className="c muted">{isReturn ? 'Keep this slip for your records.' : 'This serves as your sales invoice.'}</div>
    </div>
  );
};

export default Receipt;
