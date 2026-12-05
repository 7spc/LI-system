/**
 * Product acceptance model only. No Laravel imports, HTTP endpoints, credentials,
 * patient data, messaging, runtime schema/grants, or production toggles.
 * Run: node --test tests/verification/stage4-first-lab-contract.test.mjs
 */
import assert from 'node:assert/strict';
import test from 'node:test';

const catalog = new Map([
  ['sub-a', { district: 'district-a', governorate: 'governorate-a', current: true }],
  ['sub-b', { district: 'district-b', governorate: 'governorate-b', current: true }],
  ['sub-retired', { district: 'district-a', governorate: 'governorate-a', current: false }],
]);
const input = Object.freeze({
  id: 'LAB-FIXTURE-1',
  lab: 'مختبر تجريبي',
  contact: 'مقدّم الطلب التجريبي',
  email: 'applicant@example.test',
  governorate: 'governorate-a',
  district: 'district-a',
  subdistrict: 'sub-a',
});
const operator = Object.freeze({ scope: 'platform', canReviewLabs: true, mfa: true });

function submit(candidate) {
  for (const field of ['id','lab','contact','email','governorate','district','subdistrict']) {
    assert.equal(typeof candidate[field], 'string');
    assert.ok(candidate[field].trim());
  }
  const allowed = Object.keys(input);
  assert.ok(Object.keys(candidate).every(field => allowed.includes(field)), 'unexpected intake field');
  const place = catalog.get(candidate.subdistrict);
  assert.ok(place?.current && place.district === candidate.district && place.governorate === candidate.governorate,
    'location must resolve to an active parent chain');
  return { ...candidate, state: 'awaiting_email' };
}

// The marker models the outcome of a separate email-proof service. It is not a
// token implementation and may never be supplied as a runtime client claim.
function applyVerifiedProof(record, proofServiceOutcome) {
  if (record.state !== 'awaiting_email' || proofServiceOutcome !== 'verified') return record;
  return { ...record, state: 'pending_review' };
}

function reviewQueue(caller, records) {
  if (caller.scope !== 'platform' || !caller.canReviewLabs || !caller.mfa) throw new Error('forbidden');
  return records.filter(record => record.state === 'pending_review').map(record => ({
    id: record.id,
    lab: record.lab,
    governorate: record.governorate,
    status: 'بانتظار المراجعة',
  }));
}

test('unconfirmed application is absent from the protected review queue', () => {
  const pending = submit(input);
  assert.equal(pending.state, 'awaiting_email');
  assert.deepEqual(reviewQueue(operator, [pending]), []);
});
test('confirmed email makes a single private application visible without enabling access', () => {
  const confirmed = applyVerifiedProof(submit(input), 'verified');
  const replay = applyVerifiedProof(confirmed, 'verified');
  assert.equal(replay, confirmed);
  assert.deepEqual(reviewQueue(operator, [replay]), [{
    id: input.id, lab: input.lab, governorate: input.governorate, status: 'بانتظار المراجعة',
  }]);
  for (const field of ['account', 'user', 'organization', 'membership', 'subscription', 'license']) {
    assert.ok(!(field in confirmed));
  }
});
test('missing, retired or mismatched geography cannot become a valid intake', () => {
  for (const geo of [{ subdistrict: 'missing' }, { subdistrict: 'sub-retired' },
    { subdistrict: 'sub-b' }, { governorate: 'governorate-b' }, { district: 'district-b' }]) {
    assert.throws(() => submit({ ...input, ...geo }), /active parent chain/);
  }
});
test('failed/expired verification stays private and out of the queue', () => {
  const accepted = submit(input);
  for (const result of ['invalid', 'expired']) {
    assert.equal(applyVerifiedProof(accepted, result), accepted);
    assert.deepEqual(reviewQueue(operator, [accepted]), []);
  }
});
test('ordinary, non-reviewer and password-only roles cannot read the queue', () => {
  for (const unauthorized of [{ ...operator, scope: 'organization' }, { ...operator, canReviewLabs: false },
    { ...operator, mfa: false }]) {
    assert.throws(() => reviewQueue(unauthorized, []), /forbidden/);
  }
});
test('intake excludes attachments, identity data and client-supplied decisions', () => {
  for (const extra of [{ approved: true }, { role: 'super_admin' }, { nationalId: 'synthetic' }, { licenseScan: 'synthetic' }]) {
    assert.throws(() => submit({ ...input, ...extra }), /unexpected intake field/);
  }
});
