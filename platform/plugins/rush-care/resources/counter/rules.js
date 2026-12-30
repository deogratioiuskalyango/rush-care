// Offline copy of src/Domain/{DrugClassPolicy,BatchRules,Fefo}.php.
// Both pass tests/fixtures/rules/*.json. Change a rule = change a vector.
export const CLASSES = ['A', 'B1', 'B2', 'C', 'EXEMPT', 'NON_MEDICINE', 'UNCLASSIFIED'];
const DRUG_SHOP_ALLOWED = ['C', 'EXEMPT', 'NON_MEDICINE'];

export function classBlockReason(outletType, drugClass) {
  if (!CLASSES.includes(drugClass)) return 'unclassified';
  if (outletType === 'retail_pharmacy') return null;
  if (outletType === 'drug_shop') {
    if (DRUG_SHOP_ALLOWED.includes(drugClass)) return null;
    return drugClass === 'UNCLASSIFIED' ? 'unclassified' : 'class_not_allowed';
  }
  return 'class_not_allowed';
}

export function needsPrescription(outletType, drugClass) {
  return outletType === 'retail_pharmacy' && (drugClass === 'A' || drugClass === 'B1');
}

// Dates are 'YYYY-MM-DD' business dates (Africa/Kampala); string order = date order.
export function checkBatch({ outlet_type, drug_class, expiry_date, blocked_reason, today }) {
  let reason;
  if (blocked_reason === 'recalled') reason = 'recalled';
  else if (blocked_reason !== null) reason = 'blocked';
  else if (expiry_date <= today) reason = 'expired';
  else reason = classBlockReason(outlet_type, drug_class);
  return { allowed: reason === null, reason, needs_prescription: needsPrescription(outlet_type, drug_class) };
}

export function fefoPick(batches, qty, today) {
  const usable = batches
    .filter((b) => b.blocked_reason === null && b.expiry_date > today && b.on_hand > 0)
    .sort((a, b) => (a.expiry_date === b.expiry_date ? (a.id < b.id ? -1 : a.id > b.id ? 1 : 0) : a.expiry_date < b.expiry_date ? -1 : 1));
  const allocations = [];
  let left = qty;
  for (const b of usable) {
    if (left <= 0) break;
    const take = Math.min(left, b.on_hand);
    allocations.push({ batch_id: b.id, qty: take });
    left -= take;
  }
  return { allocations, shortfall: Math.max(0, left) };
}

// Business date in Kampala (UTC+3, no DST) for an instant.
export function kampalaDate(now = new Date()) {
  return new Date(now.getTime() + 3 * 3600 * 1000).toISOString().slice(0, 10);
}
