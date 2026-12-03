// src/services/register/offlineStore.js
//
// The register's offline memory (pos-domain → areas/offline-devices.md), in IndexedDB (Dexie):
// - cache: the last catalog and the terminal's open shift, so the till still opens without a network;
// - outbox: sales completed while the API couldn't be reached. Each keeps the ticket exactly as it would
//   have been sent, with the ULID made at the till, so sending it again can never make two sales
//   (POST /sales is idempotent). syncOutbox() sends them oldest first: 200/201 removes it; a refusal
//   (422/403) marks it failed for a supervisor to look at; no connection, signed out (401) or a password
//   change pending (403 password_change_required) stops and tries again later.

import Dexie from 'dexie';
import saleApi from '../sales/saleApi';

const db = new Dexie('pos-register');
db.version(1).stores({ cache: 'key', outbox: 'id, queuedAt, status' });

export const cacheSet = (key, value) => db.cache.put({ key, value, savedAt: new Date().toISOString() }).catch(() => {});
export const cacheGet = async (key) => (await db.cache.get(key).catch(() => null)) ?? null;

// summary: what the cashier saw (total, change, items) for the outbox list
export const enqueueSale = (payload, summary) => db.outbox.put({
  id: payload.id, payload, summary, queuedAt: new Date().toISOString(), status: 'pending', error: null, attempts: 0,
});

export const outboxItems = () => db.outbox.orderBy('queuedAt').toArray();
export const discardSale = (id) => db.outbox.delete(id);

let syncing = null;

// → { synced: [Sale], stillOffline: bool }
export const syncOutbox = () => {
  if (syncing) return syncing;
  syncing = (async () => {
    const synced = [];
    try {
      const items = await db.outbox.where('status').equals('pending').sortBy('queuedAt');
      for (const item of items) {
        try {
          const { data } = await saleApi.complete(item.payload);
          await db.outbox.delete(item.id);
          synced.push(data.data);
        } catch (error) {
          if (!error.response) return { synced, stillOffline: true };
          const status = error.response.status;
          if (status === 401) return { synced, stillOffline: true };   // signed out: retry after sign-in
          // password expired / change required: not a refusal of the sale, retry once a new password is set
          if (status === 403 && error.response.data?.code === 'password_change_required') return { synced, stillOffline: true };
          await db.outbox.update(item.id, { status: 'failed', attempts: item.attempts + 1, error: error.response.data?.message ?? `Refused (${status})` });
        }
      }
      return { synced, stillOffline: false };
    } finally {
      syncing = null;
    }
  })();
  return syncing;
};

// a request that never reached the API (offline, server down) — not a refusal
export const isNetworkError = (error) => !error?.response;
