// Integer Uganda shillings. Mirrors src/Domain/Money.php.
export function formatUgx(ugx) {
  if (!Number.isSafeInteger(ugx)) throw new TypeError(`Not a whole UGX amount: ${ugx}`);
  const digits = String(Math.abs(ugx)).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
  return `${ugx < 0 ? '-' : ''}UGX ${digits}`;
}

export function times(ugx, quantity) {
  const result = ugx * quantity;
  if (!Number.isSafeInteger(result)) throw new RangeError('Amount too large');
  return result;
}
