// src/components/auth/LoginShowcase.jsx
//
// The navy side panel of the sign-in pages: the brand, the POS scene (LoginTillScene: a till,
// an invoice printing out, floating cards) and rotating captions.
// Hidden on small screens; motion stops under prefers-reduced-motion.

import { useEffect, useState } from 'react';
import { APP_NAME } from '../../utils/brand';
import LoginTillScene from './LoginTillScene';

const CAPTIONS = [
  { title: 'Ring up sales fast', text: 'Scan a barcode or tap a tile, split cash, card and GCash, hold a sale and pick it up later.' },
  { title: 'VAT the BIR way', text: 'VATable, VAT-exempt and zero-rated sales on every ticket, 12 % VAT-inclusive, to the centavo.' },
  { title: 'Stock you can trust', text: 'Receipts, transfers and adjustments on one ledger, with low-stock alerts per store.' },
];

const CAPTION_MS = 5500;

const LoginShowcase = () => {
  const [caption, setCaption] = useState(0);

  useEffect(() => {
    if (window.matchMedia?.('(prefers-reduced-motion: reduce)').matches) return undefined;
    const id = setInterval(() => setCaption((i) => (i + 1) % CAPTIONS.length), CAPTION_MS);
    return () => clearInterval(id);
  }, [caption]);

  return (
    <aside className="login-showcase">
      <div className="login-showcase__grid" aria-hidden="true" />
      <div className="login-showcase__glow login-showcase__glow--a" aria-hidden="true" />
      <div className="login-showcase__glow login-showcase__glow--b" aria-hidden="true" />

      <div className="login-showcase__brand">
        <span className="app-logo">{APP_NAME.charAt(0).toUpperCase()}</span>
        <span>{APP_NAME}</span>
        <span className="login-showcase__tag">Point of sale</span>
      </div>

      <LoginTillScene />

      <div className="login-showcase__caption">
        <h2 key={caption}>{CAPTIONS[caption].title}</h2>
        <p key={`t${caption}`}>{CAPTIONS[caption].text}</p>
        <div className="login-showcase__dots">
          {CAPTIONS.map((c, i) => (
            <button key={c.title} type="button" aria-label={c.title}
              className={i === caption ? 'is-active' : undefined} onClick={() => setCaption(i)} />
          ))}
        </div>
      </div>
    </aside>
  );
};

export default LoginShowcase;
