// src/utils/ulid.js — a ULID (sortable, 26 chars, Crockford base32) made in the browser: the register
// names each sale before sending it, so a retried POST is the same sale (pos-domain invariant 6).

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

export const ulid = () => {
  let time = Date.now();
  let head = '';
  for (let i = 0; i < 10; i += 1) {
    head = ALPHABET[time % 32] + head;
    time = Math.floor(time / 32);
  }
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  let tail = '';
  for (let i = 0; i < 16; i += 1) tail += ALPHABET[bytes[i] % 32];
  return head + tail;
};
