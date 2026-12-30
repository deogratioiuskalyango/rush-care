// Counter sell screen. Works from IndexedDB; the network only syncs in the background.
import { formatUgx } from './money.js';
import { kampalaDate, needsPrescription } from './rules.js';
import { uuid7 } from './uuid7.js';
import { getMeta, setMeta, outboxAll, addSale } from './db.js';
import { checkPin, after as pinAfter, lockedFor, MAX_TRIES } from './pin.js';
import { syncNow } from './sync.js';
import { availableByBatch, productBlock, sellableQty, buildSale, linePrice, baseUnitsFor, quickAmounts, search, findByBarcode, receiptText, cartNeedsRx } from './outbox.js';

const RC = window.RC;
const $ = (sel) => document.querySelector(sel);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);

export function t(key, params = {}) {
  const v = key.split('.').reduce((o, k) => o?.[k], RC.t) ?? key;
  return Object.entries(params).reduce((s, [k, val]) => s.replaceAll(`:${k}`, val), v);
}

const ICON = {
  danger: '<path d="M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18zM5.7 5.7l12.6 12.6"/>',
  warn: '<path d="M12 9v4m0 4h.01M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>',
  info: '<path d="M12 3a9 9 0 1 0 0 18a9 9 0 0 0 0-18zM12 8h.01M11 12h1v4h1"/>',
  ok: '<path d="M5 12l5 5L20 7"/>',
};
const badge = (tone, text) => `<span class="rc-badge rc-badge--${tone}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICON[tone]}</svg>${esc(text)}</span>`;

const state = {
  catalog: null, outbox: [], cart: [], query: '',
  payment: null,
  sync: { state: 'never', at: null }, last: null, held: [],
  staff: null, // device mode: who is selling
};
const DEVICE = RC.mode === 'device';
const freshPayment = () => ({ method: 'cash', tendered: null, reference: '', rest: null, restRef: '', custName: '', custPhone: '', discount: 0, discountReason: '', showDiscount: false, rxPrescriber: '', rxFacility: '', rxPatient: '', rxDate: '' });
state.payment = freshPayment();

// Biggest discount this person may give: null = no limit.
function discountLimit() {
  if (!DEVICE) return RC.discountLimit ?? null;
  if (!state.staff) return 0;
  return state.staff.role === 'owner' ? null : state.staff.discount_limit_ugx;
}

const today = () => kampalaDate();
const products = () => state.catalog?.products ?? [];
const outlet = () => state.catalog?.shop.outlet_type;
const available = () => availableByBatch(products(), state.outbox);
const byId = (id) => products().find((p) => p.id === id);
const cartBase = (productId, cart = state.cart) => cart.filter((c) => c.productId === productId)
  .reduce((n, c) => n + baseUnitsFor(byId(productId), c.pack) * c.qty, 0);
const cartTotal = () => state.cart.reduce((n, c) => n + linePrice(byId(c.productId), c.pack, c.qty), 0);
const unitWord = (p, n) => `${p.base_unit}${n === 1 ? '' : 's'}`;

function reasonText(reason, p) {
  return t(`reasons.${reason}`, { class: p.drug_class });
}

// ---------- sell view ----------
function renderResults() {
  const list = $('#rc-results');
  if (!state.catalog) { list.innerHTML = ''; return; }
  if (products().length === 0) { list.innerHTML = `<li class="rc-empty">${esc(t('sell.empty_catalog'))}</li>`; return; }
  const found = search(products(), state.query);
  if (found.length === 0) { list.innerHTML = `<li class="rc-empty">${esc(t('sell.no_results', { q: state.query }))}</li>`; return; }
  const avail = available();
  // Sellable first, blocked after; each group keeps name order.
  const rows = found.map((p) => ({ p, block: productBlock(p, outlet(), today(), avail) }))
    .sort((a, b) => (a.block === null) === (b.block === null) ? 0 : a.block === null ? -1 : 1);
  list.innerHTML = rows.slice(0, 60).map(({ p, block }) => {
    const left = block ? 0 : sellableQty(p, today(), avail) - cartBase(p.id);
    const pack = p.packs[0];
    const price = pack ? `${esc(pack.name)} of ${pack.base_units} · ${formatUgx(linePrice(p, pack.name, 1))}` : `${formatUgx(p.price_ugx)} each`;
    const detail = [p.strength, p.form].filter(Boolean).join(' · ');
    const badges = [
      block ? badge('danger', t(`badges.${block === 'out_of_stock' ? 'out' : block}`, { class: p.drug_class })) : '',
      p.is_antimicrobial ? badge('info', t('badges.antibiotic')) : '',
      needsPrescription(outlet(), p.drug_class) ? badge('info', t('badges.needs_rx')) : '',
    ].join('');
    return `<li><button type="button" class="rc-prow${block ? ' rc-prow--blocked' : ''}" data-add="${esc(p.id)}">
      <span class="rc-prow__main"><span class="rc-prow__name">${esc(p.name)}</span>
      <span class="rc-prow__meta">${detail ? `${esc(detail)} · ` : ''}${price}</span>
      ${badges ? `<span class="rc-prow__badges">${badges}</span>` : ''}
      ${block ? `<span class="rc-prow__reason">${esc(reasonText(block, p))}</span>` : ''}</span>
      ${block ? '' : `<span class="rc-prow__side"><span class="rc-prow__qty rc-num">${Math.max(0, left)}</span><span class="rc-prow__left">${esc(t('sell.left'))}</span></span>
      <span class="rc-prow__add" aria-hidden="true"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg></span>`}</button></li>`;
  }).join('');
}

function renderCart() {
  const n = state.cart.length;
  $('#rc-cart').innerHTML = n === 0 ? `<li class="rc-cart__empty rc-muted">${esc(t('sell.cart_empty'))}</li>` : state.cart.map((c, i) => {
    const p = byId(c.productId);
    const options = [["unit", p.base_unit], ...p.packs.map((x) => [x.name, x.name])]
      .map(([v, label]) => `<option value="${esc(v)}"${v === c.pack ? ' selected' : ''}>${esc(label)}</option>`).join('');
    const base = baseUnitsFor(p, c.pack) * c.qty;
    return `<li class="rc-line">
      <div class="rc-line__head"><span class="rc-line__name">${esc(p.name)}</span>
        <button type="button" class="rc-icon-btn" data-remove="${i}" aria-label="${esc(t('sell.remove'))}: ${esc(p.name)}"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></div>
      <div class="rc-line__row">
        <div class="rc-stepper"><button type="button" data-step="${i}" data-by="-1" aria-label="−1">−</button><output class="rc-num" aria-live="polite">${c.qty}</output><button type="button" data-step="${i}" data-by="1" aria-label="+1">+</button></div>
        <label class="rc-visually-hidden" for="rc-pack-${i}">${esc(t('stock_in.pack'))}</label>
        <select id="rc-pack-${i}" class="rc-input rc-line__pack" data-pack="${i}">${options}</select>
        <span class="rc-line__total rc-num">${formatUgx(linePrice(p, c.pack, c.qty))}</span></div>
      ${c.pack !== 'unit' ? `<div class="rc-line__units rc-muted">${base} ${esc(unitWord(p, base))}</div>` : ''}
    </li>`;
  }).join('');
  $('#rc-count').textContent = n === 1 ? t('sell.item') : t('sell.items', { count: n });
  $('#rc-total').textContent = formatUgx(cartTotal());
  $('#rc-take').disabled = n === 0;
  $('#rc-hold').disabled = n === 0;
}

function setCartOpen(open) {
  $('#rc-cartbox').dataset.open = String(open);
  $('#rc-cart-toggle').setAttribute('aria-expanded', String(open));
}

// ---------- held sales: parked on this phone only ----------
async function saveHeld() { await setMeta('held', state.held); renderHeld(); }

function renderHeld() {
  $('#rc-held-count').textContent = String(state.held.length);
  const time = (at) => new Date(at).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Kampala' });
  $('#rc-held-list').innerHTML = state.held.length === 0 ? `<li class="rc-muted">${esc(t('sell.held_none'))}</li>` : state.held.map((h, i) => {
    const names = h.cart.map((c) => byId(c.productId)?.name).filter(Boolean);
    const total = h.cart.reduce((n, c) => n + (byId(c.productId) ? linePrice(byId(c.productId), c.pack, c.qty) : 0), 0);
    return `<li><div><strong class="rc-num">${formatUgx(total)}</strong><span>${esc(t('sell.held_at', { time: time(h.at) }))} · ${esc(names.join(', '))}</span></div>
      <button type="button" class="rc-btn rc-btn--inline rc-btn--sm" data-resume="${i}">${esc(t('sell.resume'))}</button>
      <button type="button" class="rc-icon-btn" data-discard="${i}" aria-label="${esc(t('sell.discard'))}"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></li>`;
  }).join('');
}

async function hold() {
  if (state.cart.length === 0) return;
  state.held = [...state.held, { at: Date.now(), cart: state.cart }];
  state.cart = [];
  await saveHeld();
  render();
  toast(t('sell.held_ok'));
  $('#rc-search').focus();
}

async function resume(i) {
  const h = state.held[i];
  // A held sale goes back on top of whatever is in the cart now; lines that no longer fit are dropped by fits().
  const parked = state.cart.length ? [{ at: Date.now(), cart: state.cart }] : [];
  state.cart = [];
  for (const line of h.cart.filter((c) => byId(c.productId))) {
    const next = [...state.cart, line];
    if (fits(line.productId, next)) state.cart = next;
  }
  state.held = [...state.held.filter((_, j) => j !== i), ...parked];
  await saveHeld();
  $('#rc-held').close();
  setCartOpen(true);
  render();
}

// ---------- barcode: a scanner types the code and presses Enter ----------
function tryBarcode(code) {
  const p = findByBarcode(products(), code);
  if (!p) return false;
  add(p.id);
  state.query = '';
  $('#rc-search').value = '';
  renderResults();
  toast(t('sell.scanned', { name: p.name }));
  return true;
}

function renderSync() {
  const pill = $('#rc-sync');
  const unsent = state.outbox.length;
  let tone = 'ok', text;
  if (state.sync.state === 'signed_out') { tone = 'danger'; text = t('sync.signed_out'); }
  else if (state.sync.state === 'revoked') { tone = 'danger'; text = t('sync.revoked'); }
  else if (!navigator.onLine || state.sync.state === 'offline') { tone = 'warn'; text = t('sync.offline'); }
  else if (unsent > 0) { tone = 'warn'; text = t('sync.unsent', { count: unsent }); }
  else if (state.sync.state === 'failed') { tone = 'warn'; text = t('sync.failed'); }
  else if (state.sync.at) text = t('sync.synced', { time: new Date(state.sync.at).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Kampala' }) });
  else { tone = 'warn'; text = t('sync.never'); }
  pill.className = `rc-pill rc-pill--${tone}`;
  pill.textContent = text;
}

function render() { renderResults(); renderCart(); renderSync(); }

function toast(text) {
  const el = $('#rc-toast');
  el.textContent = text;
  el.hidden = false;
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => { el.hidden = true; }, 3000);
}

function showReason(p, reason) {
  $('#rc-reason-title').textContent = p.name;
  $('#rc-reason-text').textContent = reasonText(reason, p);
  $('#rc-reason').showModal();
}

function add(productId) {
  const p = byId(productId);
  const block = productBlock(p, outlet(), today(), available());
  if (block) { showReason(p, block); return; }
  // Default to the first pack that still fits; fall back to single units.
  const left = sellableQty(p, today(), available()) - cartBase(productId);
  const pack = p.packs.find((x) => x.base_units <= left)?.name ?? 'unit';
  const line = state.cart.find((c) => c.productId === productId && c.pack === pack);
  const next = state.cart.map((c) => (c === line ? { ...c, qty: c.qty + 1 } : c));
  if (!line) next.push({ productId, pack, qty: 1 });
  if (!fits(productId, next)) return;
  state.cart = next;
  render();
}

function fits(productId, cart) {
  const p = byId(productId);
  const left = sellableQty(p, today(), available());
  if (cartBase(productId, cart) <= left) return true;
  toast(t('sell.not_enough', { qty: `${left} ${unitWord(p, left)}` }));
  return false;
}

// ---------- payment ----------
function openPayment() {
  state.payment = freshPayment();
  for (const id of ['#rc-given', '#rc-ref', '#rc-cust-name', '#rc-cust-phone', '#rc-disc-amount', '#rc-disc-reason', '#rc-rx-prescriber', '#rc-rx-facility', '#rc-rx-patient', '#rc-rx-date']) $(id).value = '';
  $('#rc-rx-date').max = today();
  $('#rc-cust-list').innerHTML = (state.catalog?.customers ?? []).map((c) => `<option value="${esc(c.name)}">${esc(c.phone ?? '')}</option>`).join('');
  $('#rc-sell').hidden = true;
  $('#rc-pay').hidden = false;
  renderPayment();
  $('#rc-pay-back').focus();
}

// What the screen adds up to right now.
function payTotals() {
  const pay = state.payment;
  const subtotal = cartTotal();
  const discount = Math.min(pay.discount, subtotal);
  return { subtotal, discount, total: subtotal - discount };
}

const needsCustomer = (pay) => pay.method === 'credit' || (pay.method === 'cash' && pay.rest === 'credit');

function renderPayment() {
  const pay = state.payment;
  const { subtotal, discount, total } = payTotals();
  const limit = discountLimit();
  $('#rc-pay-total').textContent = formatUgx(total);
  $('#rc-pay-sub').hidden = discount === 0;
  $('#rc-pay-sub').textContent = t('sell.subtotal', { amount: formatUgx(subtotal) });
  $('#rc-disc-open').hidden = limit === 0;
  $('#rc-disc-open').setAttribute('aria-expanded', String(pay.showDiscount));
  $('#rc-disc').hidden = !pay.showDiscount;
  document.querySelectorAll('[data-method]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.method === pay.method)));
  $('#rc-cash').hidden = pay.method !== 'cash';
  $('#rc-quick').innerHTML = quickAmounts(total).map((v, i) => `<button type="button" class="rc-chip rc-num" data-quick="${v}">${i === 0 ? esc(t('sell.exact')) : v.toLocaleString('en-US')}</button>`).join('');

  const given = pay.tendered;
  const short = pay.method === 'cash' && given !== null && given > 0 && given < total;
  if (!short) pay.rest = null;
  $('#rc-split').hidden = !short;
  $('#rc-split-label').textContent = short ? t('sell.rest_by', { amount: formatUgx(total - given) }) : '';
  document.querySelectorAll('[data-rest]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.rest === pay.rest)));

  const refMethod = pay.method === 'mtn_momo' || pay.method === 'airtel_money' || (pay.method === 'cash' && (pay.rest === 'mtn_momo' || pay.rest === 'airtel_money'));
  $('#rc-mobile').hidden = !refMethod;
  $('#rc-customer').hidden = !needsCustomer(pay);
  const rx = cartNeedsRx(state.cart, products(), outlet());
  $('#rc-rx').hidden = !rx;
  // Shown only once a pharmacist has signed off the wording (RC.amrPrompt), see docs/clinical-content.md.
  $('#rc-amr').hidden = !(RC.amrPrompt && state.cart.some((c) => byId(c.productId)?.is_antimicrobial));

  let why = '';
  // Checked top to bottom, the order the fields sit on screen.
  if (limit !== null && pay.discount > limit) why = t('sell.over_limit', { amount: formatUgx(limit) });
  else if (discount > 0 && pay.discountReason.trim().length < 3) why = t('sell.enter_discount_reason');
  if (pay.method === 'cash') {
    const change = given === null ? null : given - total;
    $('#rc-change-label').textContent = change !== null && change < 0 ? t('sell.short_by', { amount: '' }).trim() : t('sell.change_due');
    $('#rc-change').textContent = change === null ? '—' : formatUgx(Math.abs(change));
    $('#rc-change').classList.toggle('rc-danger-text', change !== null && change < 0 && !pay.rest);
    if (why) { /* discount first */ } else if (given === null) why = t('sell.enter_given');
    else if (given < total && !pay.rest) why = t('sell.short_by', { amount: formatUgx(total - given) });
  }
  const ref = (pay.method === 'cash' ? pay.restRef : pay.reference).trim();
  if (!why && refMethod && ref.length < 4) why = t('sell.enter_reference');
  if (!why && needsCustomer(pay) && pay.custName.trim().length < 2) why = t('sell.enter_customer');
  if (!why && rx && (pay.rxPrescriber.trim().length < 2 || pay.rxPatient.trim().length < 2 || !pay.rxDate || pay.rxDate > today())) why = t('sell.enter_rx');
  $('#rc-complete').disabled = why !== '';
  $('#rc-complete-why').textContent = why;
}

function paymentsFor(pay, total) {
  if (pay.method === 'cash' && pay.tendered >= total) return [{ method: 'cash', amount_ugx: total, tendered_ugx: pay.tendered }];
  if (pay.method === 'cash') return [{ method: 'cash', amount_ugx: pay.tendered, tendered_ugx: pay.tendered }, { method: pay.rest, amount_ugx: total - pay.tendered, reference: pay.restRef.trim() }];
  return [{ method: pay.method, reference: pay.reference.trim() }];
}

// Reuse a known customer when name (and phone, if given) match; otherwise a new one made here.
function customerFor(pay) {
  if (!needsCustomer(pay)) return null;
  const name = pay.custName.trim().replace(/\s+/g, ' ');
  const phone = pay.custPhone.trim() || null;
  const known = (state.catalog?.customers ?? []).find((c) => c.name.toLowerCase() === name.toLowerCase() && (!phone || c.phone === phone));
  return known ? { id: known.id, name: known.name, phone: known.phone ?? null } : { id: uuid7(), name, phone };
}

function prescriptionFor(pay) {
  if (!cartNeedsRx(state.cart, products(), outlet())) return null;
  return { prescriber_name: pay.rxPrescriber.trim(), prescriber_facility: pay.rxFacility.trim() || null, patient_name: pay.rxPatient.trim(), issued_on: pay.rxDate };
}

async function complete() {
  const pay = state.payment;
  const { total, discount } = payTotals();
  let sale;
  try {
    sale = buildSale({
      cart: state.cart, products: products(), outletType: outlet(), available: available(), today: today(),
      payments: paymentsFor(pay, total), discount: discount > 0 ? { amount_ugx: discount, reason: pay.discountReason.trim() } : null,
      staffId: state.staff?.id ?? null, customer: customerFor(pay), prescription: prescriptionFor(pay), now: Date.now(), newId: () => uuid7(),
    });
  } catch {
    // Stock changed under us (another sale or a sync): go back and show it.
    backToSell();
    toast(t('sell.not_enough', { qty: '' }));
    return;
  }
  await addSale(sale);
  if (sale.customer && state.catalog && !state.catalog.customers?.some((c) => c.id === sale.customer.id)) {
    state.catalog.customers = [...(state.catalog.customers ?? []), sale.customer];
    await setMeta('catalog', state.catalog);
  }
  state.outbox = await outboxAll();
  state.last = receiptFor(sale);
  state.cart = [];
  $('#rc-pay').hidden = true;
  $('#rc-done').hidden = false;
  $('#rc-done-change-row').hidden = !state.last.change;
  $('#rc-done-change').textContent = formatUgx(state.last.change ?? 0);
  $('#rc-receipt').innerHTML = receiptHtml(state.last);
  $('#rc-wa').href = `https://wa.me/?text=${encodeURIComponent(receiptText(state.last, t))}`;
  $('#rc-new').focus();
  renderSync();
  sync();
}

// Receipt snapshot taken before the cart is cleared, so it works offline and survives a sync.
function receiptFor(sale) {
  const cash = sale.payments.find((p) => p.method === 'cash');
  const paid = sale.payments.map((p) => (p.reference ? `${t(`sell.${p.method}`)} · ${p.reference}` : t(`sell.${p.method}`))).join(' + ');
  return {
    shop: state.catalog?.shop.name ?? '',
    when: new Date(sale.occurred_at ?? Date.now()).toLocaleString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Kampala' }),
    no: sale.id.replace(/-/g, '').slice(-6).toUpperCase(),
    lines: state.cart.map((c) => {
      const p = byId(c.productId);
      return { name: p.name, qtyLabel: `${c.qty} ${c.pack === 'unit' ? unitWord(p, c.qty) : c.pack}`, total: linePrice(p, c.pack, c.qty) };
    }),
    discount: sale.discount_ugx,
    total: sale.total_ugx,
    method: paid,
    reference: '',
    credit: sale.customer && sale.payments.some((p) => p.method === 'credit') ? sale.customer.name : null,
    change: cash?.tendered_ugx != null ? cash.tendered_ugx - cash.amount_ugx : null,
    staff: state.staff?.name ?? null,
  };
}

function receiptHtml(r) {
  const row = (label, value, cls = '') => `<div class="rc-receipt__row ${cls}"><span>${esc(label)}</span><span class="rc-num">${esc(value)}</span></div>`;
  return `<article class="rc-receipt" aria-label="${esc(t('sell.receipt'))}">
    <header class="rc-receipt__head"><img src="/brand/logo.png" alt="Rush Care" width="113" height="28"><strong>${esc(r.shop)}</strong><span>${esc(r.when)} · ${esc(t('sell.receipt_no', { no: r.no }))}${r.staff ? ` · ${esc(r.staff)}` : ''}</span></header>
    <ul class="rc-receipt__lines">${r.lines.map((l) => `<li><span>${esc(l.name)}</span><span class="rc-num">${formatUgx(l.total)}</span><small>${esc(l.qtyLabel)}</small></li>`).join('')}</ul>
    ${r.discount ? row(t('sell.discount_line'), `−${formatUgx(r.discount)}`) : ''}
    ${row(t('sell.total'), formatUgx(r.total), 'rc-receipt__row--total')}
    ${row(t('sell.paid_by'), r.method)}
    ${r.credit ? row(t('sell.on_credit', { name: r.credit }), '') : ''}
    ${r.change ? row(t('sell.change'), formatUgx(r.change)) : ''}
    <p class="rc-receipt__foot">${esc(t('sell.thanks'))}</p></article>`;
}

function backToSell() {
  $('#rc-pay').hidden = true;
  $('#rc-done').hidden = true;
  $('#rc-sell').hidden = false;
  render();
}

// ---------- sync ----------
let syncing = false;
async function sync() {
  if (syncing) return;
  syncing = true;
  const r = await syncNow(RC.urls);
  syncing = false;
  state.sync = { state: r.state, at: r.at ?? state.sync.at };
  if (r.catalog) state.catalog = r.catalog;
  state.outbox = await outboxAll();
  if (DEVICE && r.state === 'revoked') {
    // Unsent sales stay in the outbox and go up if this phone is paired to the same shop again.
    await setMeta('device', null);
    show('#rc-pair');
    $('#rc-pair-error').textContent = t('device.revoked');
  }
  if (!$('#rc-sell').hidden) render(); else renderSync();
}

// ---------- events ----------
function bind() {
  $('#rc-search').addEventListener('input', (e) => { state.query = e.target.value; renderResults(); });
  $('#rc-search').addEventListener('keydown', (e) => {
    if (e.key !== 'Enter') return;
    e.preventDefault();
    const q = e.target.value.trim();
    if (/^[0-9A-Za-z-]{4,}$/.test(q) && tryBarcode(q)) return;
    if (/^\d{8,}$/.test(q)) { toast(t('sell.no_barcode', { code: q })); return; }
    const first = $('#rc-results [data-add]:not(.rc-prow--blocked)');
    if (first) add(first.dataset.add);
  });
  $('#rc-clear').addEventListener('click', () => { state.query = ''; $('#rc-search').value = ''; renderResults(); $('#rc-search').focus(); });
  $('#rc-results').addEventListener('click', (e) => { const b = e.target.closest('[data-add]'); if (b) add(b.dataset.add); });
  $('#rc-cart').addEventListener('click', (e) => {
    const rm = e.target.closest('[data-remove]');
    if (rm) { state.cart.splice(Number(rm.dataset.remove), 1); render(); return; }
    const st = e.target.closest('[data-step]');
    if (!st) return;
    const i = Number(st.dataset.step);
    const qty = state.cart[i].qty + Number(st.dataset.by);
    if (qty < 1) { state.cart.splice(i, 1); render(); return; }
    const next = state.cart.map((c, j) => (j === i ? { ...c, qty } : c));
    if (fits(state.cart[i].productId, next)) { state.cart = next; render(); }
  });
  $('#rc-cart').addEventListener('change', (e) => {
    const sel = e.target.closest('[data-pack]');
    if (!sel) return;
    const i = Number(sel.dataset.pack);
    const next = state.cart.map((c, j) => (j === i ? { ...c, pack: sel.value } : c));
    if (fits(state.cart[i].productId, next)) state.cart = next;
    render();
  });
  $('#rc-take').addEventListener('click', openPayment);
  $('#rc-hold').addEventListener('click', hold);
  $('#rc-cart-toggle').addEventListener('click', () => setCartOpen($('#rc-cartbox').dataset.open !== 'true'));
  $('#rc-held-open').addEventListener('click', () => { renderHeld(); $('#rc-held').showModal(); });
  $('#rc-held-close').addEventListener('click', () => $('#rc-held').close());
  $('#rc-held-list').addEventListener('click', async (e) => {
    const r = e.target.closest('[data-resume]');
    if (r) { await resume(Number(r.dataset.resume)); return; }
    const d = e.target.closest('[data-discard]');
    if (d) { state.held = state.held.filter((_, j) => j !== Number(d.dataset.discard)); await saveHeld(); }
  });
  $('#rc-print').addEventListener('click', () => window.print());
  $('#rc-pay-back').addEventListener('click', backToSell);
  document.querySelectorAll('[data-method]').forEach((b) => b.addEventListener('click', () => {
    state.payment.method = b.dataset.method;
    $('#rc-ref').value = b.dataset.method === 'cash' ? state.payment.restRef : state.payment.reference;
    renderPayment();
  }));
  $('#rc-given').addEventListener('input', (e) => {
    const v = e.target.value.replace(/\D/g, '');
    state.payment.tendered = v === '' ? null : Number(v);
    renderPayment();
  });
  $('#rc-quick').addEventListener('click', (e) => {
    const b = e.target.closest('[data-quick]');
    if (!b) return;
    state.payment.tendered = Number(b.dataset.quick);
    $('#rc-given').value = b.dataset.quick;
    renderPayment();
  });
  $('#rc-ref').addEventListener('input', (e) => {
    if (state.payment.method === 'cash') state.payment.restRef = e.target.value; else state.payment.reference = e.target.value;
    renderPayment();
  });
  $('#rc-split').addEventListener('click', (e) => { const b = e.target.closest('[data-rest]'); if (b) { state.payment.rest = b.dataset.rest; renderPayment(); } });
  $('#rc-cust-name').addEventListener('input', (e) => {
    state.payment.custName = e.target.value;
    const known = (state.catalog?.customers ?? []).find((c) => c.name === e.target.value);
    if (known?.phone && !state.payment.custPhone) { state.payment.custPhone = known.phone; $('#rc-cust-phone').value = known.phone; }
    renderPayment();
  });
  $('#rc-cust-phone').addEventListener('input', (e) => { state.payment.custPhone = e.target.value; renderPayment(); });
  for (const [id, key] of [['#rc-rx-prescriber', 'rxPrescriber'], ['#rc-rx-facility', 'rxFacility'], ['#rc-rx-patient', 'rxPatient'], ['#rc-rx-date', 'rxDate']]) {
    $(id).addEventListener('input', (e) => { state.payment[key] = e.target.value; renderPayment(); });
  }
  $('#rc-disc-open').addEventListener('click', () => { state.payment.showDiscount = !state.payment.showDiscount; renderPayment(); if (state.payment.showDiscount) $('#rc-disc-amount').focus(); });
  $('#rc-disc-amount').addEventListener('input', (e) => { const v = e.target.value.replace(/\D/g, ''); state.payment.discount = v === '' ? 0 : Number(v); renderPayment(); });
  $('#rc-disc-reason').addEventListener('input', (e) => { state.payment.discountReason = e.target.value; renderPayment(); });
  $('#rc-complete').addEventListener('click', complete);
  $('#rc-new').addEventListener('click', () => { backToSell(); $('#rc-search').value = ''; state.query = ''; renderResults(); $('#rc-search').focus(); });
  $('#rc-reason-close').addEventListener('click', () => $('#rc-reason').close());
  $('#rc-sync').addEventListener('click', sync);
  window.addEventListener('online', sync);
  window.addEventListener('offline', renderSync);
  document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') sync(); });
  setInterval(sync, 60_000);
}

// ---------- paired phone: pairing and who is selling ----------
function show(view) {
  for (const id of ['#rc-pair', '#rc-who', '#rc-app']) $(id).hidden = id !== view;
  $('#rc-switch').hidden = view !== '#rc-app';
}

async function pair(e) {
  e.preventDefault();
  const code = $('#rc-pair-code').value.replace(/\D/g, '');
  $('#rc-pair-error').textContent = '';
  if (!navigator.onLine) { $('#rc-pair-error').textContent = t('device.offline'); return; }
  try {
    const res = await fetch(RC.urls.pair, { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ code }) });
    const body = await res.json();
    if (res.status === 429) { $('#rc-pair-error').textContent = t('device.too_many'); return; }
    if (!res.ok) { $('#rc-pair-error').textContent = body.message ?? t('device.bad_code'); return; }
    await setMeta('device', { token: body.token, id: body.device_id, shop: body.shop, label: body.label });
    $('#rc-shop-name').textContent = body.shop?.name ?? '';
    await sync();
    showWho();
  } catch {
    $('#rc-pair-error').textContent = t('device.offline');
  }
}

let picked = null;
function showWho() {
  state.staff = null;
  picked = null;
  state.cart = [];
  $('#rc-who-title').textContent = t('nav.sell');
  $('#rc-shop-name').hidden = false;
  const staff = state.catalog?.staff ?? [];
  $('#rc-who-list').innerHTML = staff.length === 0 ? `<p class="rc-muted">${esc(t('device.no_staff'))}</p>`
    : staff.map((s) => `<button type="button" class="rc-btn rc-btn--secondary" data-staff="${esc(s.id)}">${esc(s.name)} <span class="rc-muted">· ${esc(t(`roles.${s.role}`))}</span></button>`).join('');
  $('#rc-pin-form').hidden = true;
  show('#rc-who');
}

async function signIn(e) {
  e.preventDefault();
  if (!picked) return;
  const locks = (await getMeta('pinlocks')) ?? {};
  const now = Date.now();
  const st = locks[picked.id] ?? { failures: 0, locked_until: null };
  const wait = lockedFor(st, now);
  if (wait > 0) { $('#rc-pin-error').textContent = t('device.locked', { min: Math.ceil(wait / 60000) }); return; }
  const ok = await checkPin($('#rc-pin').value, picked);
  const next = pinAfter(st, ok, now);
  locks[picked.id] = next;
  await setMeta('pinlocks', locks);
  $('#rc-pin').value = '';
  if (!ok) {
    $('#rc-pin-error').textContent = next.locked_until ? t('device.locked', { min: Math.ceil(lockedFor(next, now) / 60000) }) : t('device.wrong_pin', { left: MAX_TRIES - next.failures });
    return;
  }
  state.staff = picked;
  $('#rc-who-title').textContent = picked.name;
  $('#rc-shop-name').hidden = true; // the name needs the room on a 360 px phone
  show('#rc-app');
  render();
  $('#rc-search').focus();
}

function bindDevice() {
  $('#rc-pair-form').addEventListener('submit', pair);
  $('#rc-pin-form').addEventListener('submit', signIn);
  $('#rc-who-list').addEventListener('click', (e) => {
    const b = e.target.closest('[data-staff]');
    if (!b) return;
    picked = (state.catalog?.staff ?? []).find((s) => s.id === b.dataset.staff) ?? null;
    $('#rc-pin-label').textContent = t('device.enter_pin', { name: picked?.name ?? '' });
    $('#rc-pin-error').textContent = '';
    $('#rc-pin-form').hidden = !picked;
    $('#rc-pin').focus();
  });
  $('#rc-switch').addEventListener('click', showWho);
}

async function start() {
  bind();
  if (DEVICE) bindDevice();
  state.catalog = (await getMeta('catalog')) ?? null;
  state.sync.at = (await getMeta('lastSync')) ?? null;
  state.outbox = await outboxAll();
  state.held = (await getMeta('held')) ?? [];
  if (DEVICE) {
    const device = await getMeta('device');
    $('#rc-shop-name').textContent = device?.shop?.name ?? state.catalog?.shop.name ?? '';
    if (!device) show('#rc-pair'); else showWho();
  }
  render();
  renderHeld();
  sync();
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(RC.urls.sw, { scope: RC.urls.scope }).catch(() => {});
}

start();
