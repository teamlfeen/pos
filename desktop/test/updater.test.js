'use strict';
const test = require('node:test');
const assert = require('node:assert');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const { download, macBundle, macScript } = require('../src/updater');

const MB = 1024 * 1024;
const reply = (status, bytes, headers = {}) => async (url, init) => {
  reply.last = { url, init };
  return new Response(status === 200 ? new Uint8Array(bytes) : 'no', { status, headers: { 'content-length': String(status === 200 ? bytes : 2), ...headers } });
};

test('downloads the installer with the device token and keeps only the newest file', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'upd-'));
  fs.writeFileSync(path.join(dir, '1.1.0-LFEEN-POS-Setup.exe'), 'old');
  const file = await download(reply(200, 2 * MB, { 'x-desktop-version': '1.2.0' }), { origin: 'https://pos.lfeen.com', token: 'T'.repeat(48), platform: 'win32', version: '1.2.0', dir });
  assert.strictEqual(file, path.join(dir, '1.2.0-LFEEN-POS-Setup.exe'));
  assert.strictEqual(fs.statSync(file).size, 2 * MB);
  assert.deepStrictEqual(fs.readdirSync(dir), ['1.2.0-LFEEN-POS-Setup.exe']);
  assert.strictEqual(reply.last.url, 'https://pos.lfeen.com/api/v1/desktop/update/win32');
  assert.strictEqual(reply.last.init.headers.Authorization, `Bearer ${'T'.repeat(48)}`);
  fs.rmSync(dir, { recursive: true });
});

test('a refused, tiny or different-version reply installs nothing', async () => {
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'upd-'));
  const base = { origin: 'https://x', token: 't', platform: 'darwin', version: '1.2.0', dir };
  assert.strictEqual(await download(reply(403, 0), base), null);
  assert.strictEqual(await download(reply(200, 1000), base), null);
  assert.strictEqual(await download(reply(200, 2 * MB, { 'x-desktop-version': '1.3.0' }), base), null);
  assert.strictEqual(await download(reply(200, 2 * MB), { ...base, platform: 'linux' }), null);
  assert.deepStrictEqual(fs.readdirSync(dir), []);
  fs.rmSync(dir, { recursive: true });
});

test('mac update replaces the running bundle after the app exits, and falls back to opening the dmg', () => {
  assert.strictEqual(macBundle('/Applications/LFEEN POS.app/Contents/MacOS/LFEEN POS'), '/Applications/LFEEN POS.app');
  assert.strictEqual(macBundle('/usr/bin/node'), null);
  const sh = macScript({ dmg: "/u/it's.dmg", bundle: '/Applications/LFEEN POS.app', pid: 42 });
  assert.match(sh, /while kill -0 42/);
  assert.match(sh, /ditto "\$APP" '\/Applications\/LFEEN POS.app'/);
  assert.match(sh, /open '\/u\/it'\\''s.dmg'/); // اقتباس آمن
});
