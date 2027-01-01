#!/usr/bin/env node
// توقيع مثبّت للتحديث التلقائي (TAS-3610): يكتب <الملف>.sig (ed25519، base64) بجانبه، فيرسله الخادم في رأس
// X-Desktop-Signature، ولا تشغّل نسخة Tauri مثبّتًا بلا توقيع صحيح.
// الاستعمال: UPDATE_SIGNING_KEY="$(cat key.pem)" node scripts/sign-update.mjs dist/LFEEN-POS-Setup.exe [ملف آخر…]
import { createPrivateKey, createPublicKey, sign } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const pem = process.env.UPDATE_SIGNING_KEY || (process.env.UPDATE_SIGNING_KEY_FILE && readFileSync(process.env.UPDATE_SIGNING_KEY_FILE, 'utf8'));
if (!pem) throw new Error('UPDATE_SIGNING_KEY (PEM) is required');
const key = createPrivateKey(pem);
// المفتاح يطابق المفتاح العام المضمَّن في التطبيق، وإلا ترفض النسخ المثبتة كل تحديث
const pub = createPublicKey(key).export({ type: 'spki', format: 'der' }).subarray(-32).toString('base64');
const embedded = readFileSync(fileURLToPath(new URL('../src-tauri/update-key.pub', import.meta.url)), 'utf8').trim();
if (pub !== embedded) throw new Error('signing key does not match src-tauri/update-key.pub');

for (const file of process.argv.slice(2)) {
  const sig = sign(null, readFileSync(file), key).toString('base64');
  writeFileSync(`${file}.sig`, sig + '\n');
  console.log(`${file}.sig`);
}
