// فحص الصيغة لأقدم محرك ندعمه، Chrome 69 (TAS-3483). يُستعمل في بناء Vite (vite.config.js ← legacyJsCheck) وفي
// الاختبارات (tests/Feature/LegacyBrowserScriptsTest) عبر سطر الأوامر: node es-check.js < [{code, module?, handler?}]
// acorn بإصدار 2020 يرفض ما بعده (حقول الأصناف، و||=، والفواصل الرقمية…)، ثم يُرفض من 2020 ما أتى بعد Chrome 69: ?. و??.
import { Parser } from 'acorn';

const LATE_2020 = { ChainExpression: 'optional chaining ?. (Chrome 80)' };

function walk(node, found) {
    if (!node || typeof node.type !== 'string') return;
    if (LATE_2020[node.type]) found.push({ at: node.start, what: LATE_2020[node.type] });
    if (node.type === 'LogicalExpression' && node.operator === '??') found.push({ at: node.start, what: 'nullish ?? (Chrome 80)' });
    for (const key in node) {
        const v = node[key];
        if (Array.isArray(v)) v.forEach((n) => walk(n, found));
        else if (v && typeof v === 'object' && typeof v.type === 'string') walk(v, found);
    }
}

/** @returns {string[]} المخالفات (فارغة = صالح لـ Chrome 69) */
export function checkSyntax(code, { module = false, handler = false } = {}) {
    const src = handler ? `(function (event) {\n${code}\n})` : code;
    let ast;
    try {
        ast = Parser.parse(src, { ecmaVersion: 2020, sourceType: module ? 'module' : 'script', allowReturnOutsideFunction: false, allowHashBang: true });
    } catch (e) {
        return [`${e.message} near: ${src.slice(Math.max(0, (e.pos ?? 0) - 40), (e.pos ?? 0) + 40).replace(/\s+/g, ' ')}`];
    }
    const found = [];
    walk(ast, found);
    return found.map((f) => `${f.what} near: ${src.slice(Math.max(0, f.at - 20), f.at + 60).replace(/\s+/g, ' ')}`);
}

if (process.argv[1] && import.meta.url.endsWith(process.argv[1].split('/').pop())) {
    let input = '';
    process.stdin.on('data', (d) => (input += d));
    process.stdin.on('end', () => {
        const items = JSON.parse(input);
        const errors = items.flatMap((it, i) => checkSyntax(it.code, it).map((e) => `#${i}${it.name ? ' ' + it.name : ''}: ${e}`));
        process.stdout.write(JSON.stringify(errors));
    });
}
