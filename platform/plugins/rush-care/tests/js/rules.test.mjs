import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { checkBatch, fefoPick, kampalaDate } from '../../resources/counter/rules.js';

const load = (f) => JSON.parse(readFileSync(new URL(`../fixtures/rules/${f}`, import.meta.url)));

for (const v of load('batch-rules.json')) {
  test(`batch rules: ${v.name}`, () => assert.deepEqual(checkBatch(v.input), v.expected));
}

for (const v of load('fefo.json')) {
  test(`fefo: ${v.name}`, () => assert.deepEqual(fefoPick(v.input.batches, v.input.qty, v.input.today), v.expected));
}

test('Kampala business date crosses midnight at 21:00 UTC', () => {
  assert.equal(kampalaDate(new Date('2027-03-12T20:59:59Z')), '2027-03-12');
  assert.equal(kampalaDate(new Date('2027-03-12T21:00:00Z')), '2027-03-13');
});
