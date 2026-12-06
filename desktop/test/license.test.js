'use strict';
const test = require('node:test');
const assert = require('node:assert');
const { classify, evaluate, offlineLeftMs, domainMove } = require('../src/license');

const H = 3600 * 1000;
const now = Date.UTC(2026, 11, 6, 9, 0);

test('active license opens the app and records the check time', () => {
  const d = evaluate({ lastOk: null }, classify(200, { status: 'active', check_minutes: 30, offline_hours: 72 }), now);
  assert.deepStrictEqual([d.screen, d.wipe, d.lastOk, d.checkMinutes, d.offlineHours], ['app', false, now, 30, 72]);
});

test('revoked license (cancelled subscription) wipes the copy', () => {
  const d = evaluate({ lastOk: now - H }, classify(410, { status: 'revoked', reason: 'subscription_cancelled', message: 'x' }), now);
  assert.deepStrictEqual([d.screen, d.wipe, d.lastOk, d.message], ['revoked', true, null, 'x']);
});

test('expired or suspended store locks without wiping', () => {
  const d = evaluate({ lastOk: now - H }, classify(402, { status: 'locked', state: 'expired' }), now);
  assert.deepStrictEqual([d.screen, d.wipe, d.lastOk], ['locked', false, now - H]);
});

test('offline keeps working within the grace window, then stops', () => {
  const net = classify(0, null);
  assert.strictEqual(evaluate({ lastOk: now - 71 * H, offlineHours: 72 }, net, now).screen, 'app');
  assert.strictEqual(evaluate({ lastOk: now - 73 * H, offlineHours: 72 }, net, now).screen, 'offline');
  assert.strictEqual(evaluate({ lastOk: null }, net, now).screen, 'offline');
  // خطأ الخادم لا يُبطل النسخة
  assert.strictEqual(classify(500, { message: 'x' }).kind, 'network');
});

test('a clock moved backwards does not extend the offline window', () => {
  assert.strictEqual(offlineLeftMs(now + 2 * H, 72, now), 0);
  assert.strictEqual(offlineLeftMs(now - 2 * H, 72, now), 70 * H);
});

test('a same-path redirect from the server to another https domain is a domain move', () => {
  const o = 'https://pos.roydigi.com';
  assert.strictEqual(domainMove(o, 'https://pos.roydigi.com/pos', 'https://pos.lfeen.com/pos'), 'https://pos.lfeen.com');
  assert.strictEqual(domainMove(o, 'https://pos.roydigi.com/pos', 'https://pos.lfeen.com/login'), null);
  assert.strictEqual(domainMove(o, 'https://evil.test/pos', 'https://pos.lfeen.com/pos'), null);
  assert.strictEqual(domainMove(o, 'https://pos.roydigi.com/pos', 'http://pos.lfeen.com/pos'), null);
  assert.strictEqual(domainMove(o, 'https://pos.roydigi.com/login', 'https://pos.roydigi.com/pos'), null);
});
