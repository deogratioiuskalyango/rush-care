// Pure sale and outbox logic for the counter (no DOM, no IndexedDB), tested with node --test.
import { fefoPick, checkBatch, needsPrescription } from './rules.js';
import { times, formatUgx } from './money.js';

export function baseUnitsFor(product, pack) {
  if (pack === 'unit') return 1;
  const p = product.packs.find((x) => x.name === pack);
  if (!p) throw new Error(`Unknown pack ${pack}`);
  return p.base_units;
}

// shortcut: one price per base unit; a pack costs units × that price. Pack discounts need
// pack-level sale lines (see PHASES.md "Later").
// A pack with its own price (strip UGX 1,000) uses it; otherwise units × unit price.
export function linePrice(product, pack, qty) {
  const own = pack === 'unit' ? null : product.packs.find((p) => p.name === pack)?.price_ugx;
  return own > 0 ? times(own, qty) : times(times(product.price_ugx, baseUnitsFor(product, pack)), qty);
}

// Share an item's price over the batches it came from, in proportion; the last batch takes the rest.
// Every share stays at or under that batch's list price, which the server checks.
export function spread(total, allocations) {
  const units = allocations.reduce((n, a) => n + a.qty, 0);
  let left = total;
  return allocations.map((a, i) => {
    const share = i === allocations.length - 1 ? left : Math.floor((total * a.qty) / units);
    left -= share;
    return share;
  });
}

// What the phone believes is left: server on_hand minus sales not yet sent.
export function availableByBatch(products, outbox) {
  const left = new Map();
  for (const p of products) for (const b of p.batches) left.set(b.id, b.on_hand);
  for (const sale of outbox) for (const l of sale.lines) left.set(l.batch_id, (left.get(l.batch_id) ?? 0) - l.qty_base_units);
  return left;
}

// Why a product can't be sold right now, or null. Class/outlet first, then "no sellable batch".
export function productBlock(product, outletType, today, available) {
  const classCheck = checkBatch({ outlet_type: outletType, drug_class: product.drug_class, expiry_date: '9999-12-31', blocked_reason: null, today });
  if (!classCheck.allowed) return classCheck.reason;
  if (product.batches.length === 0) return 'out_of_stock';
  const checks = product.batches.map((b) => ({ b, c: checkBatch({ outlet_type: outletType, drug_class: product.drug_class, expiry_date: b.expiry_date, blocked_reason: b.blocked_reason, today }) }));
  if (checks.some(({ b, c }) => c.allowed && (available.get(b.id) ?? 0) > 0)) return null;
  // Every batch with stock is blocked: say why (recall beats expiry), else it is simply empty.
  const stocked = checks.filter(({ b }) => (available.get(b.id) ?? 0) > 0);
  return stocked.find(({ c }) => c.reason === 'recalled')?.c.reason ?? stocked[0]?.c.reason ?? 'out_of_stock';
}

export function sellableQty(product, today, available) {
  return fefoPick(product.batches.map((b) => ({ ...b, on_hand: available.get(b.id) ?? 0 })), Number.MAX_SAFE_INTEGER, today)
    .allocations.reduce((n, a) => n + a.qty, 0);
}

// Cart lines are { productId, pack, qty }. Lines of the same product share its batches.
// payments: [{ method, amount_ugx?, tendered_ugx?, reference? }]; a single payment without an amount takes the total.
// discount: { amount_ugx, reason } or null. customer: { id, name, phone } or null (needed for credit).
// Does anything in the cart need a prescription here (Class A/B1 in a pharmacy)?
export function cartNeedsRx(cart, products, outletType) {
  const byId = new Map(products.map((p) => [p.id, p]));
  return cart.some((c) => needsPrescription(outletType, byId.get(c.productId)?.drug_class));
}

export function buildSale({ cart, products, outletType, available, today, payments, discount = null, staffId = null, customer = null, prescription = null, now, newId }) {
  const byId = new Map(products.map((p) => [p.id, p]));
  const left = new Map(available);
  const lines = [];
  let subtotal = 0;
  for (const c of cart) {
    const product = byId.get(c.productId);
    if (productBlock(product, outletType, today, left)) throw new Error(`blocked:${product.id}`);
    const base = times(baseUnitsFor(product, c.pack), c.qty);
    const pick = fefoPick(product.batches.map((b) => ({ ...b, on_hand: left.get(b.id) ?? 0 })), base, today);
    if (pick.shortfall > 0) throw new Error(`short:${product.id}`);
    const price = linePrice(product, c.pack, c.qty);
    const shares = spread(price, pick.allocations);
    pick.allocations.forEach((a, i) => {
      left.set(a.batch_id, left.get(a.batch_id) - a.qty);
      lines.push({ id: newId(), shop_product_id: product.id, batch_id: a.batch_id, qty_base_units: a.qty, unit_price_ugx: product.price_ugx, line_total_ugx: shares[i] });
    });
    subtotal += price;
  }
  const off = Math.min(Math.max(0, discount?.amount_ugx ?? 0), subtotal);
  const total = subtotal - off;
  const pays = payments.map((p) => ({
    id: newId(), method: p.method, amount_ugx: p.amount_ugx ?? total,
    tendered_ugx: p.method === 'cash' ? (p.tendered_ugx ?? null) : null,
    reference: p.method === 'cash' || p.method === 'credit' ? null : (p.reference || null),
  }));
  if (pays.reduce((n, p) => n + p.amount_ugx, 0) !== total) throw new Error('payment_mismatch');
  if (pays.some((p) => p.method === 'credit') && !customer) throw new Error('credit_needs_customer');
  const rx = cartNeedsRx(cart, products, outletType);
  if (rx && !(prescription?.prescriber_name && prescription?.patient_name && prescription?.issued_on)) throw new Error('needs_prescription');
  return {
    id: newId(), occurred_at: new Date(now).toISOString(), staff_id: staffId,
    discount_ugx: off, discount_reason: off > 0 ? (discount.reason || null) : null, customer,
    prescription: rx ? prescription : null,
    lines, payments: pays, subtotal_ugx: subtotal, total_ugx: total,
  };
}

// Accepted sales leave the outbox; rejected ones are kept aside for support, never resent.
export function afterPush(outbox, result) {
  const done = new Set(result.accepted);
  const rejected = new Set(Object.keys(result.rejected ?? {}));
  return {
    keep: outbox.filter((s) => !done.has(s.id) && !rejected.has(s.id)),
    rejected: outbox.filter((s) => rejected.has(s.id)).map((s) => ({ ...s, reason: result.rejected[s.id] })),
  };
}

// Exact, then the next 1,000 / 5,000 / 10,000 above the total.
export function quickAmounts(total) {
  const up = (step) => Math.ceil(total / step) * step;
  return [...new Set([total, up(1000), up(5000), up(10000)])].filter((v) => v >= total).slice(0, 4);
}

// Typo-tolerant local search: every word must appear in name/generic, allowing one wrong letter in words of 4+.
export function search(products, query) {
  const words = query.toLowerCase().trim().split(/\s+/).filter(Boolean);
  if (words.length === 0) return products;
  const close = (w, hay) => {
    if (hay.includes(w)) return true;
    if (w.length < 4) return false;
    return hay.split(/[^a-z0-9]+/).some((t) => t.length >= w.length - 1 && within1(w, t.slice(0, w.length + 1)) );
  };
  return products.filter((p) => {
    const hay = `${p.name} ${p.generic_name ?? ''}`.toLowerCase();
    return words.every((w) => close(w, hay));
  });
}

// Edit distance ≤ 1 between a and the start of b (b may be one longer).
function within1(a, b) {
  const pre = b.slice(0, a.length), extra = b.slice(0, a.length + 1);
  const diff = (x, y) => { let n = 0; for (let i = 0; i < Math.max(x.length, y.length); i++) if (x[i] !== y[i]) n++; return n; };
  if (diff(a, pre) <= 1) return true;
  for (let i = 0; i <= a.length; i++) { // one missing or extra letter
    if (a.slice(0, i) + a.slice(i + 1) === pre.slice(0, a.length - 1)) return true;
    if (a.slice(0, i) + extra[i] + a.slice(i) === extra) return true;
  }
  return false;
}

// A scanner types the code then Enter. Match the whole code exactly, ignoring spaces.
export function findByBarcode(products, code) {
  const c = String(code ?? '').replace(/\s+/g, '');
  if (c.length < 4) return null;
  return products.find((p) => p.barcode && p.barcode === c) ?? null;
}

// Plain-text receipt for WhatsApp. `r` is the snapshot the done screen shows.
export function receiptText(r, t) {
  const lines = r.lines.map((l) => `${l.name}\n  ${l.qtyLabel}  ${formatUgx(l.total)}`);
  const out = [
    r.shop,
    r.when,
    t('sell.receipt_no', { no: r.no }),
    '',
    ...lines,
    '',
    ...(r.discount ? [`${t('sell.discount_line')}: -${formatUgx(r.discount)}`] : []),
    `${t('sell.total')}: ${formatUgx(r.total)}`,
    `${t('sell.paid_by')}: ${r.method}${r.reference ? ` (${r.reference})` : ''}`,
  ];
  if (r.credit) out.push(t('sell.on_credit', { name: r.credit }));
  if (r.change) out.push(`${t('sell.change')}: ${formatUgx(r.change)}`);
  out.push('', t('sell.thanks'));
  return out.join('\n');
}
