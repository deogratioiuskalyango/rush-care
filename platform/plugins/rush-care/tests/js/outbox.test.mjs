import { test } from 'node:test';
import assert from 'node:assert/strict';
import { availableByBatch, productBlock, buildSale, afterPush, quickAmounts, linePrice, search, sellableQty, spread, cartNeedsRx } from '../../resources/counter/outbox.js';

const today = '2027-03-12';
const pcm = {
  id: 'p-pcm', name: 'Paracetamol 500 mg tablets', generic_name: 'Paracetamol', drug_class: 'C', price_ugx: 100,
  packs: [{ name: 'strip', base_units: 10 }, { name: 'box', base_units: 100 }],
  batches: [
    { id: 'b-late', expiry_date: '2028-01-01', on_hand: 300, blocked_reason: null },
    { id: 'b-soon', expiry_date: '2027-04-21', on_hand: 15, blocked_reason: null },
    { id: 'b-old', expiry_date: '2027-03-12', on_hand: 50, blocked_reason: null },
  ],
};
const amx = { id: 'p-amx', name: 'Amoxicillin 500 mg capsules', drug_class: 'UNCLASSIFIED', price_ugx: 300, packs: [], batches: [{ id: 'b-amx', expiry_date: '2029-01-01', on_hand: 10, blocked_reason: null }] };
const ors = { id: 'p-ors', name: 'ORS sachet', drug_class: 'C', price_ugx: 1000, packs: [], batches: [{ id: 'b-rec', expiry_date: '2029-01-01', on_hand: 30, blocked_reason: 'recalled' }] };
const products = [pcm, amx, ors];
let n = 0;
const newId = () => `id-${++n}`;

test('pack prices are whole shillings', () => {
  assert.equal(linePrice(pcm, 'strip', 2), 2000);
  assert.equal(linePrice(pcm, 'unit', 3), 300);
});

test('blocks say why', () => {
  const avail = availableByBatch(products, []);
  assert.equal(productBlock(pcm, 'drug_shop', today, avail), null);
  assert.equal(productBlock(amx, 'drug_shop', today, avail), 'unclassified');
  assert.equal(productBlock(amx, 'retail_pharmacy', today, avail), null);
  assert.equal(productBlock(ors, 'drug_shop', today, avail), 'recalled');
  assert.equal(productBlock({ ...pcm, batches: [] }, 'drug_shop', today, avail), 'out_of_stock');
});

test('unsent sales reduce what the phone thinks is left', () => {
  const avail = availableByBatch(products, [{ lines: [{ batch_id: 'b-soon', qty_base_units: 15 }] }]);
  assert.equal(avail.get('b-soon'), 0);
  assert.equal(sellableQty(pcm, today, avail), 300);
});

test('sale picks FEFO, splits batches, keeps UUIDs and totals', () => {
  const sale = buildSale({
    cart: [{ productId: 'p-pcm', pack: 'strip', qty: 2 }], products, outletType: 'drug_shop',
    available: availableByBatch(products, []), today, now: Date.UTC(2027, 2, 12, 9), newId,
    payments: [{ method: 'cash', tendered_ugx: 5000 }],
  });
  assert.deepEqual(sale.lines.map((l) => [l.batch_id, l.qty_base_units, l.unit_price_ugx]), [['b-soon', 15, 100], ['b-late', 5, 100]]);
  assert.equal(sale.total_ugx, 2000);
  assert.deepEqual(sale.payments[0], { id: sale.payments[0].id, method: 'cash', amount_ugx: 2000, tendered_ugx: 5000, reference: null });
  assert.equal(sale.occurred_at, '2027-03-12T09:00:00.000Z');
  assert.equal(new Set([sale.id, ...sale.lines.map((l) => l.id), sale.payments[0].id]).size, 4);
});

test('blocked or short items never make a sale', () => {
  const available = availableByBatch(products, []);
  const base = { products, outletType: 'drug_shop', available, today, now: 0, newId, payments: [{ method: 'mtn_momo', reference: 'X' }] };
  assert.throws(() => buildSale({ ...base, cart: [{ productId: 'p-amx', pack: 'unit', qty: 1 }] }), /blocked/);
  assert.throws(() => buildSale({ ...base, cart: [{ productId: 'p-pcm', pack: 'box', qty: 4 }] }), /short/);
});

test('outbox keeps only what the server has not taken', () => {
  const outbox = [{ id: 'a' }, { id: 'b' }, { id: 'c' }];
  const r = afterPush(outbox, { accepted: ['a'], flagged: {}, rejected: { c: 'unknown_batch' } });
  assert.deepEqual(r.keep, [{ id: 'b' }]);
  assert.deepEqual(r.rejected, [{ id: 'c', reason: 'unknown_batch' }]);
});

test('quick cash amounts', () => {
  assert.deepEqual(quickAmounts(14500), [14500, 15000, 20000]);
  assert.deepEqual(quickAmounts(5000), [5000, 10000]);
  assert.deepEqual(quickAmounts(9999999), [9999999, 10000000]);
});

test('search tolerates one wrong letter', () => {
  assert.deepEqual(search(products, 'paracetamol').map((p) => p.id), ['p-pcm']);
  assert.deepEqual(search(products, 'paracetmol').map((p) => p.id), ['p-pcm']);
  assert.deepEqual(search(products, 'amoxicilin').map((p) => p.id), ['p-amx']);
  assert.deepEqual(search(products, 'pcm 500').map((p) => p.id), []);
  assert.equal(search(products, '').length, 3);
});

test('barcode: exact match only, spaces ignored, short codes ignored', async () => {
  const { findByBarcode } = await import('../../resources/counter/outbox.js');
  const products = [{ id: 'a', barcode: '6001234567890' }, { id: 'b', barcode: null }];
  assert.equal(findByBarcode(products, '6001234567890')?.id, 'a');
  assert.equal(findByBarcode(products, ' 600 1234567890 ')?.id, 'a');
  assert.equal(findByBarcode(products, '600123456789'), null);
  assert.equal(findByBarcode(products, '123'), null);
  assert.equal(findByBarcode(products, ''), null);
});

test('receipt text: totals, change and mobile reference', async () => {
  const { receiptText } = await import('../../resources/counter/outbox.js');
  const t = (k, p = {}) => ({ 'sell.receipt_no': `Receipt ${p.no}`, 'sell.total': 'Total', 'sell.paid_by': 'Paid by', 'sell.change': 'Change', 'sell.thanks': 'Thanks' }[k]);
  const base = { shop: 'Shop', when: '15 Dec 2026 18:05', no: 'AB12CD', total: 12500, lines: [{ name: 'Panadol', qtyLabel: '1 strip', total: 12500 }] };
  const cash = receiptText({ ...base, method: 'Cash', reference: '', change: 7500 }, t);
  assert.match(cash, /Total: UGX 12,500/);
  assert.match(cash, /Change: UGX 7,500/);
  const momo = receiptText({ ...base, method: 'MTN MoMo', reference: 'TX99', change: null }, t);
  assert.match(momo, /Paid by: MTN MoMo \(TX99\)/);
  assert.doesNotMatch(momo, /Change/);
});

test('pack price is used when set, and shared over batches without passing list price', () => {
  const boxed = { ...pcm, packs: [{ name: 'strip', base_units: 10, price_ugx: 900 }, { name: 'box', base_units: 100, price_ugx: null }] };
  assert.equal(linePrice(boxed, 'strip', 2), 1800);
  assert.equal(linePrice(boxed, 'box', 1), 10000);
  assert.deepEqual(spread(1800, [{ qty: 15 }, { qty: 5 }]), [1350, 450]);
  assert.deepEqual(spread(1000, [{ qty: 1 }, { qty: 1 }, { qty: 1 }]), [333, 333, 334]);

  const sale = buildSale({
    cart: [{ productId: 'p-pcm', pack: 'strip', qty: 2 }], products: [boxed], outletType: 'drug_shop',
    available: availableByBatch([boxed], []), today, now: 0, newId,
    payments: [{ method: 'cash', amount_ugx: 1000, tendered_ugx: 1000 }, { method: 'mtn_momo', amount_ugx: 600, reference: 'MP1234' }],
    discount: { amount_ugx: 200, reason: 'Regular customer' }, staffId: 's-1',
  });
  assert.deepEqual(sale.lines.map((l) => l.line_total_ugx), [1350, 450]);
  assert.ok(sale.lines.every((l) => l.line_total_ugx <= l.qty_base_units * l.unit_price_ugx));
  assert.deepEqual([sale.subtotal_ugx, sale.discount_ugx, sale.total_ugx, sale.discount_reason, sale.staff_id], [1800, 200, 1600, 'Regular customer', 's-1']);
  assert.deepEqual(sale.payments.map((p) => [p.method, p.amount_ugx, p.reference]), [['cash', 1000, null], ['mtn_momo', 600, 'MP1234']]);
});

test('credit needs a customer and payments must add up', () => {
  const base = { cart: [{ productId: 'p-pcm', pack: 'unit', qty: 1 }], products, outletType: 'drug_shop', available: availableByBatch(products, []), today, now: 0, newId };
  assert.throws(() => buildSale({ ...base, payments: [{ method: 'credit' }] }), /credit_needs_customer/);
  assert.throws(() => buildSale({ ...base, payments: [{ method: 'cash', amount_ugx: 50 }] }), /payment_mismatch/);
  const sale = buildSale({ ...base, payments: [{ method: 'credit' }], customer: { id: 'c-1', name: 'Akiiki', phone: null } });
  assert.equal(sale.payments[0].amount_ugx, 100);
  assert.equal(sale.customer.name, 'Akiiki');
});

test('recalled or expired stock never makes a sale offline, even when it is the only batch', () => {
  const expired = { id: 'p-exp', name: 'Old syrup', drug_class: 'C', price_ugx: 500, packs: [], batches: [{ id: 'b-exp', expiry_date: today, on_hand: 9, blocked_reason: null }] };
  const all = [...products, expired];
  const base = { products: all, outletType: 'drug_shop', available: availableByBatch(all, []), today, now: 0, newId, payments: [{ method: 'cash', tendered_ugx: 5000 }] };
  assert.throws(() => buildSale({ ...base, cart: [{ productId: 'p-ors', pack: 'unit', qty: 1 }] }), /blocked/);
  assert.throws(() => buildSale({ ...base, cart: [{ productId: 'p-exp', pack: 'unit', qty: 1 }] }), /blocked/);
});

test('Class B1 in a pharmacy needs the prescription before the sale is made', () => {
  const b1 = { id: 'p-b1', name: 'Ciprofloxacin 500 mg', drug_class: 'B1', price_ugx: 400, packs: [], batches: [{ id: 'b-b1', expiry_date: '2029-01-01', on_hand: 20, blocked_reason: null }] };
  const all = [pcm, b1];
  const cart = [{ productId: 'p-b1', pack: 'unit', qty: 2 }];
  assert.equal(cartNeedsRx(cart, all, 'retail_pharmacy'), true);
  assert.equal(cartNeedsRx([{ productId: 'p-pcm', pack: 'unit', qty: 1 }], all, 'retail_pharmacy'), false);
  const base = { cart, products: all, outletType: 'retail_pharmacy', available: availableByBatch(all, []), today, now: 0, newId, payments: [{ method: 'cash', tendered_ugx: 800 }] };
  assert.throws(() => buildSale(base), /needs_prescription/);
  assert.throws(() => buildSale({ ...base, prescription: { prescriber_name: 'Dr Atuhaire', patient_name: '', issued_on: today } }), /needs_prescription/);
  const rx = { prescriber_name: 'Dr Atuhaire', prescriber_facility: null, patient_name: 'Kato Joseph', issued_on: today };
  assert.deepEqual(buildSale({ ...base, prescription: rx }).prescription, rx);
  // A sale with nothing that needs one never carries a prescription.
  assert.equal(buildSale({ ...base, cart: [{ productId: 'p-pcm', pack: 'unit', qty: 1 }], payments: [{ method: 'cash', tendered_ugx: 100 }], prescription: rx }).prescription, null);
});
