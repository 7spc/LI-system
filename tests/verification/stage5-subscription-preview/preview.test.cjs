'use strict';

const { test } = require('node:test');
const assert = require('node:assert/strict');
const { initial, approve, activate } = require('./preview.js');
const valid = { licence: true, authority: true, tier: 'gold', term: 'monthly' };
const setup = { password: true, mfa: true };
const time = () => new Date('2026-12-05T15:00:00.000Z');
const noClock = () => { throw new Error('clock must not be touched'); };

test('an unseen request has no selection or clock', () => {
  assert.deepEqual(initial(), { phase: 'review', tier: null, term: null, startsAt: null });
});
test('approval requires independently verified licence and authority', () => {
  for (const field of ['licence', 'authority']) {
    assert.throws(() => approve(initial(), { ...valid, [field]: false }), /التحقق/);
  }
});
test('unknown and prototype plan values fail closed', () => {
  for (const name of ['', 'unknown', 'toString', '__proto__']) {
    assert.throws(() => approve(initial(), { ...valid, tier: name }), /الباقة/);
    assert.throws(() => approve(initial(), { ...valid, term: name }), /المدة/);
  }
});
test('both terms can be approved without starting the clock', () => {
  for (const term of ['monthly', 'yearly']) {
    assert.deepEqual(approve(initial(), { ...valid, term }),
      { phase: 'pending_setup', tier: 'gold', term, startsAt: null });
  }
});
test('no activation before approval, password setup and MFA', () => {
  assert.throws(() => activate(initial(), setup, noClock), /التفعيل/);
  for (const field of ['password', 'mfa']) {
    assert.throws(() => activate(approve(initial(), valid), { ...setup, [field]: false }, noClock), /التفعيل/);
  }
});
test('successful activation starts exactly one clock', () => {
  const start = activate(approve(initial(), valid), setup, time);
  assert.equal(start.phase, 'active');
  assert.equal(start.startsAt, '2026-12-05T15:00:00.000Z');
  assert.strictEqual(activate(start, setup, noClock), start);
});
test('retrying approval does not replace the selected plan or term', () => {
  const pending = approve(initial(), valid);
  assert.strictEqual(approve(pending, { ...valid, tier: 'diamond', term: 'yearly' }), pending);
});
