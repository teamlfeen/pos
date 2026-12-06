'use strict';
// إعدادات النسخة في مجلد بيانات التطبيق. رمز الترخيص يُشفَّر بمفتاح النظام (Keychain/DPAPI) متى توفر.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const { app, safeStorage } = require('electron');

const DEFAULT_SERVER = 'https://pos.roydigi.com';

function file() {
  return path.join(app.getPath('userData'), 'config.json');
}

function load() {
  let cfg = {};
  try {
    cfg = JSON.parse(fs.readFileSync(file(), 'utf8')) || {};
  } catch {
    cfg = {};
  }
  cfg.server = process.env.LFEEN_POS_SERVER || cfg.server || DEFAULT_SERVER;
  cfg.deviceId ||= crypto.randomUUID();
  cfg.silent ??= true;
  return cfg;
}

function save(cfg) {
  fs.mkdirSync(path.dirname(file()), { recursive: true });
  fs.writeFileSync(file(), JSON.stringify(cfg, null, 2), { mode: 0o600 });
}

function getLicense(cfg) {
  if (cfg.licenseEnc && safeStorage.isEncryptionAvailable()) {
    try {
      return safeStorage.decryptString(Buffer.from(cfg.licenseEnc, 'base64'));
    } catch {
      return null;
    }
  }
  return cfg.license || null;
}

function setLicense(cfg, token) {
  delete cfg.license;
  delete cfg.licenseEnc;
  if (!token) return;
  if (safeStorage.isEncryptionAvailable()) cfg.licenseEnc = safeStorage.encryptString(token).toString('base64');
  else cfg.license = token;
}

module.exports = { load, save, getLicense, setLicense, DEFAULT_SERVER };
