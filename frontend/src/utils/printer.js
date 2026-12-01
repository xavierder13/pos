// src/utils/printer.js — how this till prints (kept per browser, like the terminal): the browser's print
// dialog, or the local print agent (agent/print-agent.mjs: ESC/POS to the receipt printer + cash drawer).
// The agent is a local service on the till's own computer, so it is called with fetch, not the API's axios.

const KEY = 'pos_printer';
export const DEFAULT_PRINTER = { mode: 'browser', url: 'http://127.0.0.1:9120', cols: 48, drawerOnCash: true };

export const loadPrinter = () => {
  try { return { ...DEFAULT_PRINTER, ...JSON.parse(localStorage.getItem(KEY) || '{}') }; } catch { return DEFAULT_PRINTER; }
};
export const savePrinter = (p) => { try { localStorage.setItem(KEY, JSON.stringify(p)); } catch { /* storage blocked */ } };

const call = async (printer, path, body) => {
  const res = await fetch(`${printer.url.replace(/\/$/, '')}${path}`, {
    method: body ? 'POST' : 'GET', headers: body ? { 'Content-Type': 'application/json' } : undefined, body: body ? JSON.stringify(body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(data.message || `Print agent answered ${res.status}`);
  return data;
};

export const agentStatus = (printer) => call(printer, '/status');
export const agentPrint = (printer, text, { drawer = false } = {}) => call(printer, '/print', { text, cut: true, drawer });
export const agentDrawer = (printer) => call(printer, '/drawer', {});
