import { test } from 'node:test';
import assert from 'node:assert/strict';
import { formatUgx, times } from '../../resources/counter/money.js';

test('formats like Money.php', () => {
  assert.equal(formatUgx(0), 'UGX 0');
  assert.equal(formatUgx(12500), 'UGX 12,500');
  assert.equal(formatUgx(9999999), 'UGX 9,999,999');
  assert.equal(formatUgx(-7000), '-UGX 7,000');
});

test('refuses fractions and unsafe totals', () => {
  assert.throws(() => formatUgx(10.5));
  assert.throws(() => times(Number.MAX_SAFE_INTEGER, 2));
  assert.equal(times(1000, 3), 3000);
});
