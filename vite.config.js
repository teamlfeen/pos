import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { transform } from 'lightningcss';
import { checkSyntax } from './resources/js/legacy/es-check.js';

// نسخة CSS للمحركات القديمة (BUG-4064): Tailwind 4 يحتاج Chrome 111، وWebView أجهزة الكاشير قد يكون أقدم (رواء V10 POS: Chrome 97)
// فيتجاهل كتل @layer كلها وتظهر الصفحات بلا تنسيق. هنا تُفك الطبقات بترتيبها وتُخفَّض الصيغ الحديثة (نطاقات media، oklch، التداخل)،
// ويُكتب اسمها في build/legacy-css.json، و@vite يضيفها فقط حين لا يدعم المتصفح @layer (App\Support\LegacyVite)
const LEGACY_TARGETS = { chrome: 69 << 16, safari: 12 << 16, firefox: 68 << 16 };
// يفك كتل @layer (يبقي محتواها بترتيبه، وترتيب Tailwind theme ← base ← components ← utilities هو ترتيبها في الملف) ويحذف تعريفاتها
function unlayer(css) {
    let out = '', i = 0, depth = 0;
    const closers = [];
    while (i < css.length) {
        const c = css[i];
        if (c === '"' || c === "'") {
            let j = i + 1;
            while (j < css.length && css[j] !== c) j += css[j] === '\\' ? 2 : 1;
            out += css.slice(i, j + 1);
            i = j + 1;
            continue;
        }
        if (c === '@' && css.startsWith('@layer', i)) {
            let j = i + 6;
            while (j < css.length && css[j] !== '{' && css[j] !== ';') j++;
            if (css[j] === ';') { i = j + 1; continue; }
            closers.push(depth);
            depth++;
            i = j + 1;
            continue;
        }
        if (c === '{') depth++;
        if (c === '}') {
            depth--;
            if (closers.length && closers[closers.length - 1] === depth) { closers.pop(); i++; continue; }
        }
        out += c;
        i++;
    }
    return out;
}

// gap في flex يحتاج Chrome 84: لكل أداة gap-* هامش بديل يعمل فقط حين يضع سكربت البدائل صنف lf-no-flex-gap على الصفحة
// (resources/js/legacy/polyfills.js). تقريب مقبول: الهامش بعد كل عنصر غير الأخير، ولأسفل في العمودي والملتف.
function flexGapFallback(css) {
    let out = '';
    const seen = new Set();
    for (const [, sel, prop, value] of css.matchAll(/\.((?:gap|gap-x|gap-y)-[\w\\.\/\[\]%-]+)\{(gap|column-gap|row-gap):([^;}]+)\}/g)) {
        if (seen.has(sel)) continue;
        seen.add(sel);
        const c = `.lf-no-flex-gap .${sel}`;
        if (prop !== 'row-gap') out += `${c}.flex:not(.flex-col)>:not(:last-child),${c}.inline-flex:not(.flex-col)>:not(:last-child){margin-inline-end:${value}}`;
        if (prop !== 'column-gap') out += `${c}.flex-col>:not(:last-child){margin-bottom:${value}}${c}.flex-wrap>*{margin-bottom:${value}}`;
    }
    // علامة <summary> الافتراضية: Tailwind يخفيها بـ list-style، وهذا لا يكفي قبل Chrome 89
    return out + 'summary::-webkit-details-marker{display:none}';
}

function legacyCss() {
    return {
        name: 'lfeen-legacy-css',
        apply: 'build',
        enforce: 'post',
        generateBundle(_, bundle) {
            const app = Object.values(bundle).find((a) => a.type === 'asset' && a.fileName.endsWith('.css') && ((a.originalFileNames || []).includes('resources/css/app.css') || (a.names || []).includes('app.css')));
            if (!app) return;
            const { code } = transform({
                filename: 'app.css',
                code: Buffer.from(String(app.source) + flexGapFallback(String(app.source))),
                minify: true,
                targets: LEGACY_TARGETS,
            });
            const ref = this.emitFile({ type: 'asset', name: 'app-legacy.css', source: unlayer(code.toString())
                // قيم متغيرات Tailwind الافتراضية (حدود، ظلال، تحويلات) يعرّفها @property، وقبل Chrome 85 لا يُفهم، وبديلها في Tailwind
                // محصور بشرط لسفاري وفايرفوكس. هذه النسخة لا تُحمَّل إلا لمحرك قديم، فتُطبَّق فيها بلا شرط
                .replace(/@supports \(\(\(-webkit-hyphens:none\)\)[^{]*\{/, '@media all{') });
            this.emitFile({ type: 'asset', fileName: 'legacy-css.json', source: JSON.stringify({ 'resources/css/app.css': this.getFileName(ref) }) });
        },
    };
}

// الحزم بصيغة Chrome 69 (TAS-3483): أجهزة أندرويد 9 و10 غير المحدّثة. التخفيض يكاد لا يغيّر الحجم، والمتصفح الحديث يشغّلها كما هي.
// وبعد البناء يُفحص كل ملف JS، فإن بقيت صيغة لا يفهمها Chrome 69 (من مكتبة أو من كود جديد) يفشل البناء وCI معه.
const LEGACY_JS = ['chrome69', 'firefox68'];
function legacyJsCheck() {
    return {
        name: 'lfeen-legacy-js-check',
        apply: 'build',
        enforce: 'post',
        generateBundle(_, bundle) {
            const errors = Object.values(bundle)
                .filter((c) => c.type === 'chunk')
                .flatMap((c) => checkSyntax(c.code, { module: true }).map((e) => `${c.fileName}: ${e}`));
            if (errors.length) this.error(`صيغة لا يفهمها Chrome 69:\n${errors.slice(0, 10).join('\n')}`);
        },
    };
}

export default defineConfig({
    build: {
        target: LEGACY_JS,
        // التنسيق يبقى بهدفه الحديث، ونسخة المحركات القديمة يكتبها legacyCss
        cssTarget: ['chrome111', 'edge111', 'firefox114', 'safari16.4'],
    },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/menu-map.js', 'resources/js/discount-map.js', 'resources/js/store-scan.js', 'resources/js/card-pay.js', 'resources/js/vehicle-360.js', 'resources/js/lfeen-maps.js'],
            refresh: true,
        }),
        tailwindcss(),
        legacyCss(),
        legacyJsCheck(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
