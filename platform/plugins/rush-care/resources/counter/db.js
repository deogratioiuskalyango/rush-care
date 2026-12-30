// Tiny IndexedDB store for the counter: catalog snapshot, outbox of unsent sales, meta.
// shortcut: plain IndexedDB instead of Dexie (ARCHITECTURE.md) while there are three stores
// and no queries; switch to Dexie when we need indexes or schema migrations.
// One database per shop, so a user who works in two shops never mixes their sales.
const NAME = `rush-care-counter-${window.RC?.shopId ?? 'none'}`;
const VERSION = 1;
let dbPromise;

function open() {
  dbPromise ??= new Promise((resolve, reject) => {
    const req = indexedDB.open(NAME, VERSION);
    req.onupgradeneeded = () => {
      const db = req.result;
      db.createObjectStore('meta');
      db.createObjectStore('outbox', { keyPath: 'id' });
      db.createObjectStore('rejected', { keyPath: 'id' });
    };
    req.onsuccess = () => resolve(req.result);
    req.onerror = () => reject(req.error);
  });
  return dbPromise;
}

async function run(stores, mode, fn) {
  const db = await open();
  return new Promise((resolve, reject) => {
    const tx = db.transaction(stores, mode);
    let out;
    Promise.resolve(fn(tx)).then((v) => { out = v; });
    tx.oncomplete = () => resolve(out);
    tx.onerror = () => reject(tx.error);
    tx.onabort = () => reject(tx.error);
  });
}

const req = (r) => new Promise((resolve, reject) => { r.onsuccess = () => resolve(r.result); r.onerror = () => reject(r.error); });

export const getMeta = (key) => run(['meta'], 'readonly', (tx) => req(tx.objectStore('meta').get(key)));
export const setMeta = (key, value) => run(['meta'], 'readwrite', (tx) => { tx.objectStore('meta').put(value, key); });
export const outboxAll = () => run(['outbox'], 'readonly', (tx) => req(tx.objectStore('outbox').getAll()));

// The sale is safe on the phone once this resolves.
export const addSale = (sale) => run(['outbox'], 'readwrite', (tx) => { tx.objectStore('outbox').add(sale); });

export const settle = (keepIds, rejected) => run(['outbox', 'rejected'], 'readwrite', async (tx) => {
  const box = tx.objectStore('outbox');
  const all = await req(box.getAll());
  for (const s of all) if (!keepIds.has(s.id)) box.delete(s.id);
  for (const r of rejected) tx.objectStore('rejected').put(r);
});
