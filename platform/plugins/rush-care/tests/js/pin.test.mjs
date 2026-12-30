import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { weakReason, after, lockedFor, hashPin, checkPin } from '../../resources/counter/pin.js';

const v = JSON.parse(readFileSync(new URL('../fixtures/rules/pin.json', import.meta.url)));

for (const c of v.hash) test(`pin hash: ${c.name}`, async () => assert.equal(await hashPin(c.input.pin, c.input.salt, c.input.iterations), c.expected));
for (const c of v.weak) test(`pin weak: ${c.name}`, () => assert.equal(weakReason(c.input), c.expected));
for (const c of v.lockout) {
  test(`pin lockout: ${c.name}`, () => {
    const s = c.input.tries.reduce((st, ok) => after(st, ok, c.input.now), c.input.start);
    assert.deepEqual(s, c.expected.state);
    assert.equal(lockedFor(s, c.input.now), c.expected.locked_ms);
  });
}

test('checkPin accepts the right PIN only', async () => {
  const staff = { pin_salt: v.hash[0].input.salt, pin_iterations: 1000, pin_hash: v.hash[0].expected };
  assert.equal(await checkPin('4821', staff), true);
  assert.equal(await checkPin('4822', staff), false);
});
