// src/components/auth/LoginTillScene.jsx
//
// The login showcase's scene: a till screen (product tiles, one being tapped), a sales invoice
// printing out with the PH VAT breakdown and a PAID stamp, and floating cards (a barcode scan,
// an e-wallet payment, a low-stock alert). Pure CSS animation (login.css); decorative only.
// The invoice is a consistent example: 590.00 VAT-inclusive → VATable 526.79 + VAT 63.21.

// till tiles: [name, price, category tone]
const TILES = [
  ['Kape Barako', '185.00', 'a'], ['Pandesal ×10', '50.00', 'b'], ['Coke 1.5L', '95.00', 'c'],
  ['Eggs, tray', '260.00', 'b'], ['Rice 5kg', '310.00', 'd'], ['Sardines', '28.50', 'c'],
  ['Iced tea', '65.00', 'a'], ['Ensaymada', '45.00', 'b'], ['Bottled water', '20.00', 'c'],
];

const INVOICE_LINES = [['Kape Barako 250g', '185.00'], ['Pandesal ×10', '50.00'], ['Coke 1.5L', '95.00'], ['Eggs, tray', '260.00']];

const LoginTillScene = () => (
  <div className="pos-scene" aria-hidden="true">
    {/* the till */}
    <div className="pos-till">
      <div className="pos-till__bar">
        <span className="pos-till__search">▮▮▯▮▮▯▮ Scan or search</span>
        <span className="pos-till__pill">MAIN · Till 1</span>
      </div>
      <div className="pos-till__tiles">
        {TILES.map(([name, price, tone], i) => (
          <span key={name} className={`pos-tile pos-tile--${tone}${i === 0 ? ' is-tapped' : ''}`}>
            <b>{name}</b>
            <small>₱{price}</small>
          </span>
        ))}
      </div>
      <div className="pos-till__pay">
        <span>Pay</span>
        <strong>₱590.00</strong>
      </div>
    </div>

    {/* the invoice printing out */}
    <div className="pos-receipt">
      <div className="pos-receipt__paper">
        <div className="pos-receipt__head">
          <b>SALES INVOICE</b>
          <small>No. 000000124 · Till 1</small>
        </div>
        <ul className="pos-receipt__lines">
          {INVOICE_LINES.map(([name, amount], i) => (
            <li key={name} style={{ '--d': `${0.6 + i * 0.45}s` }}><span>{name}</span><span>{amount}</span></li>
          ))}
        </ul>
        <div className="pos-receipt__totals">
          <div><span>VATable sales</span><span>526.79</span></div>
          <div><span>VAT 12%</span><span>63.21</span></div>
          <div className="is-total"><span>TOTAL</span><span>₱590.00</span></div>
        </div>
        <span className="pos-receipt__stamp">PAID</span>
      </div>
    </div>

    <div className="login-card login-card--a">
      <span className="login-card__dot login-card__dot--blue" />
      <b>Scanned 4800016644290</b>
      <small>Kape Barako 250g · +1</small>
    </div>
    <div className="login-card login-card--b">
      <span className="login-card__dot login-card__dot--green" />
      <b>GCash ₱590.00 received</b>
      <small>Ref 8012 4471 · just now</small>
    </div>
    <div className="login-card login-card--c">
      <span className="login-card__dot" />
      <b>Low stock: Coke 1.5L</b>
      <small>6 left at MAIN · reorder at 12</small>
    </div>
  </div>
);

export default LoginTillScene;
