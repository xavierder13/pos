// src/pages/register/useOutbox.js — the register's queue of sales made offline: how many wait, which were
// refused, and a sync loop (on mount, when the browser comes back online, and every 20 s while any wait).
// onSynced(sales) gets the sales the server accepted (their invoice numbers now exist).

import { useCallback, useEffect, useRef, useState } from 'react';
import { discardSale, enqueueSale, outboxItems, syncOutbox } from '../../services/register/offlineStore';

const useOutbox = (onSynced) => {
  const [items, setItems] = useState([]);
  const [syncing, setSyncing] = useState(false);
  const cb = useRef(onSynced);
  useEffect(() => { cb.current = onSynced; }, [onSynced]);

  const refresh = useCallback(async () => setItems(await outboxItems().catch(() => [])), []);

  const sync = useCallback(async () => {
    setSyncing(true);
    try {
      const { synced } = await syncOutbox();
      if (synced.length) cb.current?.(synced);
    } finally {
      setSyncing(false);
      await refresh();
    }
  }, [refresh]);

  const pending = items.filter((i) => i.status === 'pending').length;

  useEffect(() => {
    const run = async () => { await refresh(); await sync(); };
    run();
    window.addEventListener('online', sync);
    return () => window.removeEventListener('online', sync);
  }, [refresh, sync]);

  useEffect(() => {
    if (!pending) return undefined;
    const t = setInterval(sync, 20000);
    return () => clearInterval(t);
  }, [pending, sync]);

  const enqueue = useCallback(async (payload, summary) => { await enqueueSale(payload, summary); await refresh(); }, [refresh]);
  const discard = useCallback(async (id) => { await discardSale(id); await refresh(); }, [refresh]);

  return { items, pending, failed: items.filter((i) => i.status === 'failed').length, syncing, sync, enqueue, discard };
};

export default useOutbox;
