// UUID v7 (RFC 9562): 48-bit Unix ms timestamp, then random bits. Sorts by creation time.
export function uuid7(now = Date.now(), random = crypto.getRandomValues(new Uint8Array(10))) {
  const b = new Uint8Array(16);
  let ts = now;
  for (let i = 5; i >= 0; i--) { b[i] = ts % 256; ts = Math.floor(ts / 256); }
  b.set(random, 6);
  b[6] = 0x70 | (b[6] & 0x0f);   // version 7
  b[8] = 0x80 | (b[8] & 0x3f);   // variant 10
  const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
  return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
}
