// src/components/print/PrintPortal.jsx
//
// Prints one piece of content (a receipt, a reading) without leaving the page: it is rendered into a
// #print-root element on <body>, the browser's print dialog opens, and print.css hides everything
// else while printing. onDone runs after the dialog closes.
//   {printing && <PrintPortal onDone={() => setPrinting(null)}><Receipt sale={printing} /></PrintPortal>}

import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import './print.css';

const rootEl = () => {
  let el = document.getElementById('print-root');
  if (!el) {
    el = document.createElement('div');
    el.id = 'print-root';
    document.body.appendChild(el);
  }
  return el;
};

const PrintPortal = ({ children, onDone }) => {
  useEffect(() => {
    const after = () => onDone?.();
    window.addEventListener('afterprint', after, { once: true });
    const t = setTimeout(() => window.print(), 50);   // let the portal paint first
    return () => { clearTimeout(t); window.removeEventListener('afterprint', after); };
  }, [onDone]);

  return createPortal(children, rootEl());
};

export default PrintPortal;
