import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import { transform } from 'lightningcss';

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
                code: Buffer.from(app.source),
                minify: true,
                targets: LEGACY_TARGETS,
            });
            const ref = this.emitFile({ type: 'asset', name: 'app-legacy.css', source: unlayer(code.toString()) });
            this.emitFile({ type: 'asset', fileName: 'legacy-css.json', source: JSON.stringify({ 'resources/css/app.css': this.getFileName(ref) }) });
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/menu-map.js', 'resources/js/discount-map.js', 'resources/js/store-scan.js', 'resources/js/card-pay.js', 'resources/js/vehicle-360.js', 'resources/js/lfeen-maps.js'],
            refresh: true,
        }),
        tailwindcss(),
        legacyCss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
