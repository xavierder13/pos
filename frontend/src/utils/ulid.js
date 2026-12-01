// src/utils/ulid.js — a ULID (time-ordered, 26 chars, Crockford base32) made in the browser, for records
// the register creates (pos-domain invariant 6): sending the same one twice stores one record.

const ALPHABET = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

const ulid = () => {
  let time = Date.now();
  let out = '';
  for (let i = 0; i < 10; i += 1) {
    out = ALPHABET[time % 32] + out;
    time = Math.floor(time / 32);
  }
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  for (let i = 0; i < 16; i += 1) out += ALPHABET[bytes[i] % 32];
  return out;
};

export default ulid;
