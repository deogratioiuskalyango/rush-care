// Staff PIN checks on the counter phone. Mirror of src/Domain/PinPolicy.php (tests/fixtures/rules/pin.json).
export const MAX_TRIES = 5;
export const LOCK_MS = 300_000;

export function weakReason(pin) {
  if (!/^\d{4,6}$/.test(pin)) return 'format';
  const d = [...pin].map(Number);
  const steps = new Set(d.slice(1).map((v, i) => v - d[i]));
  if (steps.size === 1 && [-1, 0, 1].includes([...steps][0])) return 'too_simple';
  return null;
}

export function after(state, ok, now) {
  if (ok) return { failures: 0, locked_until: null };
  const failures = state.failures + 1;
  return failures >= MAX_TRIES ? { failures: 0, locked_until: now + LOCK_MS } : { failures, locked_until: state.locked_until };
}

export const lockedFor = (state, now) => Math.max(0, (state.locked_until ?? 0) - now);

const hex = (buf) => [...new Uint8Array(buf)].map((b) => b.toString(16).padStart(2, '0')).join('');
const unhex = (s) => new Uint8Array(s.match(/../g).map((h) => parseInt(h, 16)));

export async function hashPin(pin, saltHex, iterations) {
  const key = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, ['deriveBits']);
  return hex(await crypto.subtle.deriveBits({ name: 'PBKDF2', hash: 'SHA-256', salt: unhex(saltHex), iterations }, key, 256));
}

// Constant-time compare so the time taken doesn't hint at how much of the hash matched.
export async function checkPin(pin, staff) {
  const got = await hashPin(pin, staff.pin_salt, staff.pin_iterations);
  let diff = got.length ^ staff.pin_hash.length;
  for (let i = 0; i < got.length; i++) diff |= got.charCodeAt(i) ^ staff.pin_hash.charCodeAt(i);
  return diff === 0;
}
