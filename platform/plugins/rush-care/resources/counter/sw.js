// Counter service worker: keeps the shell (page + scripts) for offline use.
// Data never goes through here: sales live in IndexedDB and sync talks to the network directly.
const CACHE = 'rc-counter-v6';
const SHELL = self.location.pathname.replace(/sw\.js$/, '');            // "/counter/"
const ASSETS = ['app.js', 'db.js', 'sync.js', 'outbox.js', 'rules.js', 'money.js', 'uuid7.js', 'pin.js'].map((f) => `${SHELL}assets/${f}`);
const PAGE = SHELL.replace(/\/$/, '');                                   // "/counter"
const OFFLINE = `${SHELL}offline`;
const DEVICE = `${SHELL}device`;

self.addEventListener('install', (e) => {
  // Each file on its own: a paired phone has no session, so /counter redirects to sign-in there.
  // A redirect is never cached; the rest still is.
  const keep = (c, u) => fetch(u, { credentials: 'same-origin' }).then((r) => (r.ok && !r.redirected ? c.put(u, r) : null)).catch(() => null);
  e.waitUntil(caches.open(CACHE).then((c) => Promise.all([PAGE, OFFLINE, DEVICE, ...ASSETS].map((u) => keep(c, u)))).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

// Network first with a 4 s limit, then the cached copy.
async function shell(request, key, fallback = null) {
  const cache = await caches.open(CACHE);
  try {
    const res = await Promise.race([fetch(request), new Promise((_, no) => setTimeout(() => no(new Error('slow')), 4000))]);
    if (res.ok && !res.redirected) cache.put(key, res.clone());
    return res;
  } catch {
    return (await cache.match(key)) ?? (fallback ? await cache.match(fallback) : null) ?? Response.error();
  }
}

self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) return;
  if (url.pathname === PAGE || url.pathname === SHELL) e.respondWith(shell(e.request, PAGE));
  else if (url.pathname === DEVICE) e.respondWith(shell(e.request, DEVICE));
  else if (url.pathname.startsWith(`${SHELL}assets/`)) e.respondWith(shell(e.request, url.pathname));
  // Other counter pages (Sales, Stock, Today) need the network; offline they show the offline page.
  else if (e.request.mode === 'navigate' && url.pathname.startsWith(SHELL) && !url.pathname.startsWith(`${SHELL}api/`)) {
    e.respondWith(shell(e.request, url.pathname, OFFLINE));
  }
});
