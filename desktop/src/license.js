'use strict';
// قرار الترخيص بلا Electron (يُختبر بـ node --test): نتيجة فحص الخادم + آخر نجاح → ما تعرضه النسخة.
// 200 active → التطبيق، 402 locked → شاشة القفل (دون مسح)، 410 revoked → مسح البيانات وشاشة الإلغاء،
// تعذّر الاتصال → التطبيق ما دامت المهلة دون اتصال لم تنته، ثم شاشة «تحقق من الاتصال».

const DEFAULT_OFFLINE_HOURS = 72;
const DEFAULT_CHECK_MINUTES = 30;

/** يحوّل رد الخادم (أو خطأ الشبكة) إلى نتيجة موحّدة */
function classify(status, body) {
  if (status === 200 && body && body.status === 'active') return { kind: 'ok', body };
  if (status === 402) return { kind: 'locked', body: body || {} };
  if (status === 410) return { kind: 'revoked', body: body || {} };
  return { kind: 'network', body: null }; // 5xx أو رد غير مفهوم: لا يُبطل النسخة
}

/**
 * @param {{lastOk?: number|null, offlineHours?: number}} state
 * @param {{kind: string, body: object|null}} result
 * @returns {{screen: 'app'|'locked'|'revoked'|'offline', wipe: boolean, lastOk: number|null, offlineHours: number, checkMinutes: number, message: string|null}}
 */
function evaluate(state, result, now = Date.now()) {
  const body = result.body || {};
  const offlineHours = Number(body.offline_hours) || state.offlineHours || DEFAULT_OFFLINE_HOURS;
  const checkMinutes = Number(body.check_minutes) || DEFAULT_CHECK_MINUTES;
  const base = { offlineHours, checkMinutes, message: body.message || null };
  switch (result.kind) {
    case 'ok':
      return { ...base, screen: 'app', wipe: false, lastOk: now };
    case 'locked':
      return { ...base, screen: 'locked', wipe: false, lastOk: state.lastOk ?? null };
    case 'revoked':
      return { ...base, screen: 'revoked', wipe: true, lastOk: null };
    default: {
      const left = offlineLeftMs(state.lastOk, offlineHours, now);
      return { ...base, screen: left > 0 ? 'app' : 'offline', wipe: false, lastOk: state.lastOk ?? null };
    }
  }
}

/** ما بقي من المهلة دون اتصال بالمللي ثانية (0 إن انتهت أو لم يُتحقق قط) */
function offlineLeftMs(lastOk, offlineHours = DEFAULT_OFFLINE_HOURS, now = Date.now()) {
  if (!lastOk || lastOk > now + 5 * 60 * 1000) return 0; // ساعة الجهاز أُرجعت للخلف: لا يُوثق بالمهلة
  return Math.max(0, lastOk + offlineHours * 3600 * 1000 - now);
}

/**
 * انتقال الخادم إلى نطاق جديد: تحويل من أصل الخادم الحالي إلى أصل https آخر بالمسار نفسه
 * (مثل pos.roydigi.com/pos ← pos.lfeen.com/pos). يُعاد الأصل الجديد، وإلا null.
 */
function domainMove(serverOrigin, fromUrl, toUrl) {
  try {
    const from = new URL(fromUrl), to = new URL(toUrl);
    if (from.origin !== serverOrigin || to.origin === serverOrigin || to.protocol !== 'https:') return null;
    return from.pathname === to.pathname ? to.origin : null;
  } catch {
    return null;
  }
}

/** إصدار أحدث من الحالي (أرقام مفصولة بنقاط) */
function newer(latest, current) {
  const a = String(latest || '').split('.').map(Number), b = String(current || '').split('.').map(Number);
  if (!a.length || a.some(Number.isNaN)) return false;
  for (let i = 0; i < Math.max(a.length, b.length); i++) {
    const x = a[i] || 0, y = b[i] || 0;
    if (x !== y) return x > y;
  }
  return false;
}

module.exports = { newer, classify, evaluate, offlineLeftMs, domainMove, DEFAULT_OFFLINE_HOURS, DEFAULT_CHECK_MINUTES };
