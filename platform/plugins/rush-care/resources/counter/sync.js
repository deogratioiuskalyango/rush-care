// Push unsent sales, then pull the catalog. Never blocks selling; the pill shows the state.
import { outboxAll, settle, setMeta, getMeta } from './db.js';
import { afterPush } from './outbox.js';

const BATCH = 200;

async function csrf(refresh = false) {
  if (refresh) {
    const html = await (await fetch(location.pathname, { cache: 'no-store', credentials: 'same-origin' })).text();
    const m = html.match(/name="csrf-token" content="([^"]+)"/);
    if (m) document.querySelector('meta[name="csrf-token"]').content = m[1];
  }
  return document.querySelector('meta[name="csrf-token"]').content;
}

// A paired phone sends its device token and no cookies; a signed-in owner uses the session + CSRF.
async function call(url, options = {}, retried = false, token = null) {
  const auth = token ? { Authorization: `Bearer ${token}` } : { 'X-CSRF-TOKEN': await csrf() };
  const res = await fetch(url, {
    ...options, credentials: token ? 'omit' : 'same-origin', cache: 'no-store',
    headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...auth, ...(options.headers ?? {}) },
  });
  if (!token && res.status === 419 && !retried) { await csrf(true); return call(url, options, true); }
  if (token && res.status === 401) throw Object.assign(new Error('revoked'), { kind: 'revoked' });
  if (res.status === 401 || res.status === 403 || res.redirected) throw Object.assign(new Error('signed_out'), { kind: 'signed_out' });
  if (!res.ok) throw Object.assign(new Error(`HTTP ${res.status}`), { kind: 'failed' });
  return res.json();
}

export async function syncNow(urls) {
  if (!navigator.onLine) return { state: 'offline' };
  const token = window.RC?.mode === 'device' ? (await getMeta('device'))?.token : null;
  if (window.RC?.mode === 'device' && !token) return { state: 'never' };
  try {
    let outbox = await outboxAll();
    while (outbox.length > 0) {
      const chunk = outbox.slice(0, BATCH);
      const sales = chunk.map(({ total_ugx, subtotal_ugx, ...sale }) => sale);
      const result = await call(urls.push, { method: 'POST', body: JSON.stringify({ sales }) }, false, token);
      const { keep, rejected } = afterPush(chunk, result);
      await settle(new Set([...keep, ...outbox.slice(BATCH)].map((s) => s.id)), rejected);
      outbox = await outboxAll();
      if (keep.length === chunk.length) break; // server took nothing; try again later
    }
    const catalog = await call(urls.pull, {}, false, token);
    await setMeta('catalog', catalog);
    const at = new Date().toISOString();
    await setMeta('lastSync', at);
    return { state: 'ok', catalog, at };
  } catch (e) {
    // fetch() throws TypeError when the server can't be reached: for the attendant that is "offline".
    if (e.kind === 'signed_out' || e.kind === 'revoked') return { state: e.kind };
    return { state: !navigator.onLine || e instanceof TypeError ? 'offline' : 'failed' };
  }
}
