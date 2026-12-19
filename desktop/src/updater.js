'use strict';
// التحديث التلقائي (TAS-3273): حين يرد الخادم بإصدار أحدث تُنزّل النسخة ملف التثبيت برمز ترخيصها
// (GET /api/v1/desktop/update/{platform}) وتثبّته فوق نفسها بعد موافقة الكاشير، فتبقى بيانات الجهاز وربطه كما هي.
// ويندوز: المثبّت بصمت (/S) ثم يعيد فتح التطبيق (--force-run). ماك: يُفتح ملف dmg ويُنسخ التطبيق فوق النسخة الحالية
// بعد إغلاقها ثم يُفتح من جديد. ما لا يمكن تثبيته وحده (مجلد بلا صلاحية كتابة) يُفتح ملفه ليثبّته الكاشير.
const fs = require('node:fs');
const path = require('node:path');
const { spawn } = require('node:child_process');
const { Readable } = require('node:stream');
const { pipeline } = require('node:stream/promises');

const FILES = { win32: 'LFEEN-POS-Setup.exe', darwin: 'LFEEN-POS.dmg' };
const MIN_BYTES = 1024 * 1024; // أصغر من ميغابايت = رد خطأ لا مثبّت

/**
 * ينزّل المثبّت إلى dir ويعيد مساره، أو null إن رفض الخادم أو انقطع التنزيل.
 * @param {(url: string, init: object) => Promise<Response>} fetchFn  net.fetch
 */
async function download(fetchFn, { origin, token, platform, version, dir }) {
  const name = FILES[platform];
  if (!name) return null;
  const res = await fetchFn(`${origin}/api/v1/desktop/update/${platform}`, {
    headers: { Authorization: `Bearer ${token}` }, cache: 'no-store', signal: AbortSignal.timeout(10 * 60 * 1000),
  });
  if (res.status !== 200) return null;
  const served = res.headers.get('x-desktop-version');
  if (served && version && served !== version) return null; // الخادم نُشر عليه إصدار آخر أثناء التنزيل: يُعاد في الفحص التالي
  fs.mkdirSync(dir, { recursive: true });
  const file = path.join(dir, `${version || 'latest'}-${name}`);
  await pipeline(Readable.fromWeb(res.body), fs.createWriteStream(`${file}.part`));
  const size = fs.statSync(`${file}.part`).size;
  const expected = Number(res.headers.get('content-length')) || size;
  if (size < MIN_BYTES || size !== expected) {
    fs.rmSync(`${file}.part`, { force: true });
    return null;
  }
  fs.renameSync(`${file}.part`, file);
  // ملفات الإصدارات السابقة لا تبقى
  for (const f of fs.readdirSync(dir)) if (path.join(dir, f) !== file) fs.rmSync(path.join(dir, f), { force: true, recursive: true });
  return file;
}

/** حزمة التطبيق الحالية في ماك (…/LFEEN POS.app) من مسار الملف التنفيذي، أو null */
function macBundle(execPath) {
  const m = /^(.+?\.app)\/Contents\/MacOS\//.exec(String(execPath || ''));
  return m ? m[1] : null;
}

/** سكربت ماك: ينتظر خروج التطبيق، ثم يفتح dmg وينسخ التطبيق فوق الحالي ويفتحه */
function macScript({ dmg, bundle, pid }) {
  const q = (v) => `'${String(v).replace(/'/g, "'\\''")}'`;
  return [
    '#!/bin/sh',
    `while kill -0 ${Number(pid)} 2>/dev/null; do sleep 0.5; done`,
    'MNT=$(mktemp -d /tmp/lfeen-pos.XXXXXX)',
    `hdiutil attach -nobrowse -quiet -mountpoint "$MNT" ${q(dmg)} || { open ${q(dmg)}; exit 1; }`,
    'APP=$(ls -d "$MNT"/*.app | head -n 1)',
    `if [ -n "$APP" ] && rm -rf ${q(bundle)} && ditto "$APP" ${q(bundle)}; then`,
    `  xattr -dr com.apple.quarantine ${q(bundle)} 2>/dev/null`,
    '  hdiutil detach -quiet "$MNT"',
    `  rm -f ${q(dmg)}`,
    `  open ${q(bundle)}`,
    'else',
    '  hdiutil detach -quiet "$MNT"',
    `  open ${q(dmg)}`,
    'fi',
    'rm -f "$0"',
    '',
  ].join('\n');
}

/**
 * يبدأ التثبيت في عملية منفصلة تعمل بعد خروج التطبيق. يعيد 'silent' (سيُفتح التطبيق المحدّث وحده) أو 'manual'
 * (فُتح الملف ليثبّته الكاشير). على المستدعي إغلاق التطبيق بعد 'silent'.
 */
function install({ platform, file, execPath, pid, openPath }) {
  if (platform === 'win32') {
    spawn(file, ['/S', '--updated', '--force-run'], { detached: true, stdio: 'ignore' }).unref();
    return 'silent';
  }
  const bundle = macBundle(execPath);
  let writable = false;
  try {
    fs.accessSync(path.dirname(bundle || '/nonexistent'), fs.constants.W_OK);
    fs.accessSync(bundle, fs.constants.W_OK);
    writable = Boolean(bundle);
  } catch {}
  if (!writable) {
    openPath(file);
    return 'manual';
  }
  const script = path.join(path.dirname(file), 'install.sh');
  fs.writeFileSync(script, macScript({ dmg: file, bundle, pid }), { mode: 0o700 });
  spawn('/bin/sh', [script], { detached: true, stdio: 'ignore' }).unref();
  return 'silent';
}

module.exports = { download, install, macBundle, macScript, FILES };
