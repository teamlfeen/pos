'use strict';
// قرارات الطباعة بلا Electron (TAS-3273، تُختبر بـ node --test): أي طابعة تُطبع عليها الإيصالات وتذاكر المطبخ،
// وما مقاس الصفحة المرسل إليها. الإيصال يكتب مقاسه على <html data-print-page="72x183"> (partials/thermal-page)،
// فيُرسل إلى الطابعة صراحة بدل ورق تعريفها (لفة بطول أمتار أو A4)، وما لا مقاس له يُطبع بمقاس الطابعة الافتراضي.

// أسماء الطابعات الحرارية الشائعة (Xprinter وEpson TM وStar وRongta وGprinter وSunmi وطابعات 80/58 ملم)
const THERMAL = /(^|[^a-z])(pos|thermal|receipt|xprinter|xp-?\d|gprinter|gp-?\d|rongta|rp-?\d|sunmi|tm-?[a-z]?\d|tsp\d|star|bixolon|srp-?\d|hprt|munbyn|(80|58)\s?mm)([^a-z]|$)|حرارية|إيصال|ايصال|كاشير/i;
const KITCHEN = /kitchen|مطبخ|kds/i;
// طابعات افتراضية (ملف أو فاكس) لا تُختار تلقائيًا
const VIRTUAL = /pdf|xps|onenote|fax|فاكس/i;

function text(p) {
  const o = p.options || {};
  return [p.name, p.displayName, p.description, o['printer-make-and-model'], o['printer-info']].filter(Boolean).join(' ');
}

const isThermal = (p) => THERMAL.test(text(p)) && !VIRTUAL.test(text(p));

/**
 * الطابعة المستخدمة لدور (receipt|kitchen): اختيار الكاشير إن كانت موجودة، وإلا التلقائي:
 * الإيصال = أول طابعة حرارية، والمطبخ = حرارية باسم المطبخ ثم طابعة الإيصال. undefined = طابعة النظام الافتراضية.
 * @param {{name: string, displayName?: string, description?: string, options?: object}[]} printers
 */
function choosePrinter(printers, role, chosen) {
  const list = Array.isArray(printers) ? printers : [];
  if (chosen && list.some((p) => p.name === chosen)) return chosen;
  if (chosen && !list.length) return chosen; // تعذّرت قراءة الطابعات: يبقى اختيار الكاشير
  const thermal = list.filter(isThermal);
  if (role === 'kitchen') {
    const k = thermal.find((p) => KITCHEN.test(text(p)));
    if (k) return k.name;
  }
  // للإيصال تُفضّل حرارية ليست طابعة المطبخ
  return (thermal.find((p) => !KITCHEN.test(text(p))) || thermal[0])?.name;
}

/**
 * قرار الطباعة لدور (BUG-3716): {name} للطباعة مباشرة، أو {ask: [أسماء]} حين لا تُعرف الطابعة يقينًا، فيسأل التطبيق
 * الكاشير مرة واحدة ويحفظ اختياره. لا يُرسل تلقائيًا إلى طابعة افتراضية (PDF وOneNote والفاكس) ولا إلى «طابعة النظام
 * الافتراضية» المجهولة: كانت الإيصالات تذهب إليها بصمت فيعود الكاشير إلى المتصفح ونافذته في كل فاتورة.
 * fallback = اختيار دور آخر يُستعمل قبل السؤال (المطبخ يأخذ طابعة الإيصالات).
 */
function resolvePrinter(printers, role, chosen, fallback) {
  const list = Array.isArray(printers) ? printers : [];
  const auto = choosePrinter(list, role, chosen);
  if (auto) return { name: auto };
  if (fallback && list.some((p) => p.name === fallback)) return { name: fallback };
  if (!list.length) return { name: undefined }; // تعذّرت قراءة الطابعات: طابعة النظام
  const real = list.filter((p) => !VIRTUAL.test(text(p)));
  if (real.length === 1) return { name: real[0].name };
  // الطابعات الحقيقية أولًا، والافتراضية للنظام أولها، ثم الافتراضية (PDF) آخرًا
  const order = (p) => (VIRTUAL.test(text(p)) ? 2 : p.isDefault ? 0 : 1);
  return { ask: [...list].sort((a, b) => order(a) - order(b)).map((p) => p.name) };
}

/** "72x183" (ملم) → {width, height} بالميكرون، أو null لقيمة غير صالحة */
function pageSize(value) {
  const m = /^(\d{2,3}(?:\.\d+)?)x(\d{1,5}(?:\.\d+)?)$/.exec(String(value || '').trim());
  if (!m) return null;
  const w = Number(m[1]), h = Number(m[2]);
  if (w < 20 || w > 120 || h < 1) return null;
  // Chromium يرفض أقل من 353 ميكرون، والإيصال الطويل جدًا يُقص عند 5 أمتار
  return { width: Math.round(w * 1000), height: Math.round(Math.min(Math.max(h, 20), 5000) * 1000) };
}

/** خيارات webContents.print: مباشرة دون نافذة (ما لم يُطفئها الكاشير)، وبمقاس المستند إن عُرف */
function printOptions({ silent = true, deviceName, page } = {}) {
  const size = pageSize(page);
  return {
    silent: Boolean(silent),
    printBackground: true,
    deviceName: deviceName || undefined,
    margins: { marginType: 'none' },
    ...(size ? { pageSize: size } : { usePrinterDefaultPageSize: true }),
  };
}

module.exports = { choosePrinter, resolvePrinter, pageSize, printOptions, isThermal };
