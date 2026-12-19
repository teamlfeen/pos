// :is() و:where() يحتاجان Chrome 88، وTailwind 4 يبني بهما الوضع الداكن (dark:) وspace-y وdivide وغيرها، وقبله تسقط القاعدة كلها
// (TAS-3483). هنا تُفك في نسخة CSS القديمة (ومعها :-webkit-any الذي يكتبه lightningcss) إلى محددات عادية بالمعنى نفسه، كل محدد
// في قاعدة وحده حتى لا يُسقط ما لا يفهمه المحرك (:has، :popover-open) بقية المحددات. ثمن ذلك أن خصوصية :where لم تعد صفرًا، وهذا مقبول هنا.

const COMBINATORS = ' >+~';
const BLOCK_DECLS = /^@(font-face|page|property|counter-style|font-feature-values|viewport)\b/;
const MAX_EXPANSION = 64;

// يقسم على الحرف عند العمق صفر، متجاهلًا ما بين الأقواس وعلامات الاقتباس
function splitTop(s, ch) {
    const parts = [];
    let depth = 0, start = 0;
    for (let i = 0; i < s.length; i++) {
        const c = s[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(s, i); continue; }
        if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (c === ch && depth === 0) { parts.push(s.slice(start, i)); start = i + 1; }
    }
    parts.push(s.slice(start));
    return parts;
}

function closeQuote(s, i) {
    const q = s[i];
    let j = i + 1;
    while (j < s.length && s[j] !== q) j += s[j] === '\\' ? 2 : 1;
    return j;
}

function matchParen(s, open) {
    let depth = 0;
    for (let i = open; i < s.length; i++) {
        const c = s[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(s, i); continue; }
        if (c === '(') depth++;
        else if (c === ')' && --depth === 0) return i;
    }
    return -1;
}

// أول :is( أو :where( خارج أي دالة أخرى
function findTopPseudo(sel) {
    let depth = 0;
    for (let i = 0; i < sel.length; i++) {
        const c = sel[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(sel, i); continue; }
        if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (c === ':' && depth === 0) {
            const m = /^:(is|where|-webkit-any|-moz-any)\(/.exec(sel.slice(i, i + 13));
            if (m) return { at: i, open: i + m[0].length - 1 };
        }
    }
    return null;
}

// بداية المركّب الذي فيه الموضع: بعد آخر رابط (مسافة أو > + ~) عند العمق صفر
function compoundStart(sel, pos) {
    let depth = 0, start = 0;
    for (let i = 0; i < pos; i++) {
        const c = sel[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(sel, i); continue; }
        if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (depth === 0 && COMBINATORS.includes(c)) start = i + 1;
    }
    return start;
}

function firstCombinator(s) {
    let depth = 0;
    for (let i = 0; i < s.length; i++) {
        const c = s[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(s, i); continue; }
        if (c === '(' || c === '[') depth++;
        else if (c === ')' || c === ']') depth--;
        else if (depth === 0 && COMBINATORS.includes(c)) return i;
    }
    return s.length;
}

// يدمج مركّبين في عنصر واحد: الوسم أولًا، ثم بقية الشروط، والعنصر الزائف (::placeholder) آخرًا
function mergeCompound(a, b) {
    const tag = (s) => /^(\*|[a-zA-Z][\w-]*)/.exec(s)?.[0] ?? '';
    const pseudoEl = (s) => { const k = s.indexOf('::'); return k < 0 ? '' : s.slice(k); };
    const ta = tag(a), tb = tag(b), pa = pseudoEl(a), pb = pseudoEl(b);
    const t = [ta, tb].find((x) => x && x !== '*') ?? '';
    const body = a.slice(ta.length, a.length - pa.length) + b.slice(tb.length, b.length - pb.length);
    return (t + body || '*') + pa + pb;
}

// آخر مركّب في محدد معقّد، وما قبله بروابطه
function lastCompound(arg) {
    const start = compoundStart(arg, arg.length);
    return [arg.slice(0, start), arg.slice(start)];
}

function expandOne(sel, out) {
    if (out.length > MAX_EXPANSION) return out.push(sel);
    const hit = findTopPseudo(sel);
    if (!hit) return out.push(sel);
    const close = matchParen(sel, hit.open);
    if (close < 0) return out.push(sel);
    const cStart = compoundStart(sel, hit.at);
    const before = sel.slice(0, cStart);
    const rest = sel.slice(cStart, hit.at);
    // بقية المركّب بعد القوس (مثل :hover) تبقى معه
    const after = sel.slice(close + 1);
    const tailEnd = firstCombinator(after);
    const own = rest + after.slice(0, tailEnd);
    const tail = after.slice(tailEnd);
    for (const raw of splitTop(sel.slice(hit.open + 1, close), ',')) {
        const arg = raw.trim();
        if (!arg) continue;
        const [prefix, last] = lastCompound(arg);
        // سلف بمسافة (.dark *) قد يكون فوق المحدد كله، وهو كذلك في الوضع الداكن (html.dark)، فيوضع في أوله
        const ancestor = prefix && prefix.endsWith(' ');
        expandOne(ancestor ? prefix + before + mergeCompound(own, last) + tail : before + prefix + mergeCompound(own, last) + tail, out);
    }
}

export function lowerSelector(list) {
    const out = [];
    for (const sel of splitTop(list, ',')) expandOne(sel.trim(), out);
    return [...new Set(out)];
}

// متغير dark: في Tailwind (‎@custom-variant dark (&:where(.dark, .dark *))‎). خصوصية :where صفر، فالقاعدة الداكنة تتساوى مع غيرها
// ويحكم الترتيب. وفكّها إلى ‎.dark X‎ يرفع خصوصيتها فتغلب ما بعدها (مثل inv-tab-on بعد inv-tab). لذلك تُبنى نسختان: الفاتحة بلا قواعد
// dark: والداكنة تكتبها بلا الشرط في مكانها، فيبقى الترتيب والخصوصية كما في النسخة الحديثة، ويختار LegacyVite إحداهما حسب html.dark.
const DARK = /:(?:where|is|-webkit-any|-moz-any)\(\.dark,\s*\.dark \*\)/g;

function applyMode(list, mode) {
    if (!mode) return list;
    const sels = splitTop(list, ',').map((s) => s.trim())
        .filter((s) => mode === 'dark' || !s.match(DARK))
        .map((s) => s.replace(DARK, ''))
        .filter(Boolean);
    return sels.join(',');
}

// يمرّ على CSS مضغوط (بعد lightningcss وفك الطبقات) ويعيد كتابة محددات القواعد العادية؛ mode = light|dark (انظر DARK)
export function lowerIsWhere(css, mode) {
    let out = '', i = 0;
    // نسخ :is و:-webkit-any و:-moz-any المتتالية للقاعدة نفسها تتكرر بعد الفك، فتُكتب مرة واحدة
    const emitted = new Set();
    const readTo = (stops) => {
        let j = i;
        while (j < css.length && !stops.includes(css[j])) {
            if (css[j] === '\\') j++;
            else if (css[j] === '"' || css[j] === "'") j = closeQuote(css, j);
            j++;
        }
        return j;
    };
    const readBlock = () => {
        // من '{' حتى '}' المقابلة (الكتل الداخلية مسموحة)
        let depth = 0, j = i;
        for (; j < css.length; j++) {
            const c = css[j];
            if (c === '\\') { j++; continue; }
            if (c === '"' || c === "'") { j = closeQuote(css, j); continue; }
            if (c === '{') depth++;
            else if (c === '}' && --depth === 0) break;
        }
        return j;
    };
    while (i < css.length) {
        if (css[i] === '}') { out += '}'; i++; emitted.clear(); continue; }
        const isAt = css[i] === '@';
        const j = readTo(isAt ? '{;}' : '{}');
        const prelude = css.slice(i, j);
        if (j >= css.length || css[j] !== '{') { out += css.slice(i, j + 1); i = j + 1; continue; }
        if (isAt && !BLOCK_DECLS.test(prelude)) { out += prelude + '{'; i = j + 1; emitted.clear(); continue; }
        i = j;
        const end = readBlock();
        const body = css.slice(j, end + 1);
        i = end + 1;
        const list = isAt ? prelude : applyMode(prelude, mode);
        if (!list) { emitted.clear(); continue; }
        if (isAt || !/:(is|where|-webkit-any|-moz-any)\(/.test(list)) { out += list + body; emitted.clear(); continue; }
        // كل محدد في قاعدة وحده: صنف زائف لا يعرفه المحرك (مثل :popover-open) يُسقط قاعدته فقط
        for (const s of lowerSelector(list)) if (!emitted.has(s + body)) { emitted.add(s + body); out += s + body; }
    }
    return out;
}

// الخاصيات المنطقية المختصرة (padding-inline وpadding-block وmargin-inline وinset…) تحتاج Chrome 87 ولا يخفّضها lightningcss،
// فتسقط ويفقد الصفحة حشوها وهوامشها. تُكتب بجهاتها الفعلية؛ والقيمتان المختلفتان (نادرتان) تؤخذان باتجاه اليسار إلى اليمين.
const LOGICAL = {
    'padding-inline': ['padding-left', 'padding-right'],
    'padding-block': ['padding-top', 'padding-bottom'],
    'margin-inline': ['margin-left', 'margin-right'],
    'margin-block': ['margin-top', 'margin-bottom'],
    'inset-inline': ['left', 'right'],
    'inset-block': ['top', 'bottom'],
    'border-inline-style': ['border-left-style', 'border-right-style'],
    'border-block-style': ['border-top-style', 'border-bottom-style'],
    'border-inline-width': ['border-left-width', 'border-right-width'],
    'border-block-width': ['border-top-width', 'border-bottom-width'],
    'border-inline-color': ['border-left-color', 'border-right-color'],
    'border-block-color': ['border-top-color', 'border-bottom-color'],
};

export function lowerLogical(css) {
    return css.replace(/([{;])(padding-inline|padding-block|margin-inline|margin-block|inset-inline|inset-block|inset|border-(?:inline|block)-(?:style|width|color)):([^;{}]+)(?=[;}])/g, (m, lead, prop, raw) => {
        const imp = /!important$/.test(raw) ? '!important' : '';
        const vals = splitTop(raw.replace(/!important$/, '').trim(), ' ').filter(Boolean);
        if (prop === 'inset') {
            const [t, r = t, b = t, l = r] = vals;
            return `${lead}top:${t}${imp};right:${r}${imp};bottom:${b}${imp};left:${l}${imp}`;
        }
        const [a, z] = LOGICAL[prop];
        return `${lead}${a}:${vals[0]}${imp};${z}:${vals[1] ?? vals[0]}${imp}`;
    });
}

// عدد الأقواس } الزائدة وما بقي مفتوحًا: قوس زائد في أعلى الملف يجعل المحرك يُسقط القاعدة التي بعده (كما أُسقط .dark من قبل)
export function braceBalance(css) {
    let depth = 0, stray = 0;
    for (let i = 0; i < css.length; i++) {
        const c = css[i];
        if (c === '\\') { i++; continue; }
        if (c === '"' || c === "'") { i = closeQuote(css, i); continue; }
        if (c === '{') depth++;
        else if (c === '}') { if (depth) depth--; else stray++; }
    }
    return { stray, open: depth };
}
