import { test } from 'node:test';
import assert from 'node:assert/strict';
import { uuid7 } from '../../resources/counter/uuid7.js';

test('has v7 shape, version and variant', () => {
  const id = uuid7();
  assert.match(id, /^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
});

test('encodes the timestamp and sorts by time', () => {
  const zero = new Uint8Array(10);
  assert.equal(uuid7(0x0189abcdef01, zero).slice(0, 13), '0189abcd-ef01');
  const ids = [uuid7(1000), uuid7(2000), uuid7(3000)];
  assert.deepEqual([...ids].sort(), ids);
});

test('ids are unique', () => {
  const ids = new Set(Array.from({ length: 1000 }, () => uuid7()));
  assert.equal(ids.size, 1000);
});
