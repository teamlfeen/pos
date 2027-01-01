/* بدائل الدوال الحديثة للمحركات القديمة (TAS-3483، App\Support\LegacyScripts). ES5 فقط، وكل بديل يُعرَّف إن غاب. */
(function () {
    function def(o, k, f) { if (o && !o[k]) Object.defineProperty(o, k, { value: f, writable: true, configurable: true }); }
    function at(i) { var n = this.length; i = Math.trunc(i) || 0; if (i < 0) i += n; return i < 0 || i >= n ? undefined : this[i]; }
    def(Array.prototype, 'at', at);
    def(String.prototype, 'at', at);
    if (typeof Int8Array !== 'undefined') def(Object.getPrototypeOf(Int8Array.prototype), 'at', at);
    def(Array.prototype, 'findLast', function (f, t) { for (var i = this.length - 1; i >= 0; i--) if (f.call(t, this[i], i, this)) return this[i]; });
    def(Array.prototype, 'findLastIndex', function (f, t) { for (var i = this.length - 1; i >= 0; i--) if (f.call(t, this[i], i, this)) return i; return -1; });
    def(Array.prototype, 'flat', function flat(d) { d = d === undefined ? 1 : Math.trunc(d); return Array.prototype.reduce.call(this, function (a, v) { return a.concat(Array.isArray(v) && d > 0 ? flat.call(v, d - 1) : [v]); }, []); });
    def(Array.prototype, 'flatMap', function (f, t) { return Array.prototype.map.call(this, f, t).flat(); });
    def(String.prototype, 'replaceAll', function (s, r) {
        if (s instanceof RegExp) { if (!s.global) throw new TypeError('replaceAll must be called with a global RegExp'); return this.replace(s, r); }
        return this.split(String(s)).join(typeof r === 'function' ? String(r(s)) : String(r).replace(/\$\$/g, '$'));
    });
    def(String.prototype, 'matchAll', function (re) {
        var r = new RegExp(re, re.flags !== undefined ? (re.flags.indexOf('g') < 0 ? re.flags + 'g' : re.flags) : 'g'), out = [], m, s = String(this);
        while ((m = r.exec(s)) !== null) { out.push(m); if (m[0] === '') r.lastIndex++; }
        return out[Symbol.iterator]();
    });
    def(String.prototype, 'trimStart', String.prototype.trimLeft);
    def(String.prototype, 'trimEnd', String.prototype.trimRight);
    def(Object, 'fromEntries', function (it) { var o = {}; Array.from(it, function (e) { o[e[0]] = e[1]; }); return o; });
    def(Object, 'hasOwn', function (o, k) { return Object.prototype.hasOwnProperty.call(o, k); });
    def(Promise, 'allSettled', function (ps) {
        return Promise.all(Array.from(ps, function (p) { return Promise.resolve(p).then(function (v) { return { status: 'fulfilled', value: v }; }, function (e) { return { status: 'rejected', reason: e }; }); }));
    });
    if (typeof window.globalThis === 'undefined') window.globalThis = window;
    def(window, 'queueMicrotask', function (f) { Promise.resolve().then(f).catch(function (e) { setTimeout(function () { throw e; }); }); });
    def(window, 'structuredClone', function (v) { return v === undefined ? v : JSON.parse(JSON.stringify(v)); });
    if (window.crypto) def(window.crypto, 'randomUUID', function () {
        var b = window.crypto.getRandomValues(new Uint8Array(16)); b[6] = (b[6] & 15) | 64; b[8] = (b[8] & 63) | 128;
        var h = Array.prototype.map.call(b, function (x) { return (x + 256).toString(16).slice(1); }).join('');
        return h.slice(0, 8) + '-' + h.slice(8, 12) + '-' + h.slice(12, 16) + '-' + h.slice(16, 20) + '-' + h.slice(20);
    });
    if (window.AbortController) def(AbortSignal, 'timeout', function (ms) { var c = new AbortController(); setTimeout(function () { c.abort(); }, ms); return c.signal; });
    function nodes(args) { var f = document.createDocumentFragment(); for (var i = 0; i < args.length; i++) f.appendChild(args[i] instanceof Node ? args[i] : document.createTextNode(String(args[i]))); return f; }
    [Element.prototype, Document.prototype, DocumentFragment.prototype].forEach(function (p) {
        def(p, 'replaceChildren', function () { while (this.lastChild) this.removeChild(this.lastChild); this.appendChild(nodes(arguments)); });
        def(p, 'append', function () { this.appendChild(nodes(arguments)); });
        def(p, 'prepend', function () { this.insertBefore(nodes(arguments), this.firstChild); });
    });
    [Element.prototype, CharacterData.prototype].forEach(function (p) {
        def(p, 'remove', function () { if (this.parentNode) this.parentNode.removeChild(this); });
        def(p, 'replaceWith', function () { if (this.parentNode) this.parentNode.replaceChild(nodes(arguments), this); });
        def(p, 'before', function () { if (this.parentNode) this.parentNode.insertBefore(nodes(arguments), this); });
        def(p, 'after', function () { if (this.parentNode) this.parentNode.insertBefore(nodes(arguments), this.nextSibling); });
    });
    // قبل Chrome 72 كان fetch يرسل الطلب بلا كوكيز افتراضيًا (credentials: omit)، فتعود طلبات الجلسة بـ 401
    if (window.fetch && !window.fetch.lfeenCredentials) {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            init = init || {};
            if (!init.credentials && !(input instanceof Request)) init = Object.assign({}, init, { credentials: 'same-origin' });
            return nativeFetch.call(this, input, init);
        };
        window.fetch.lfeenCredentials = true;
    }
    def(HTMLFormElement.prototype, 'requestSubmit', function (by) {
        if (by) { by.click(); return; }
        var b = document.createElement('input'); b.type = 'submit'; b.hidden = true; this.appendChild(b); b.click(); this.removeChild(b);
    });
    def(Element.prototype, 'toggleAttribute', function (n, f) { var on = f === undefined ? !this.hasAttribute(n) : !!f; if (on) this.setAttribute(n, ''); else this.removeAttribute(n); return on; });
    // gap في flex (Chrome 84): بدونه تستعمل نسخة CSS القديمة هوامش بديلة (vite.config.js ← flexGapFallback)
    var g = document.createElement('div');
    g.style.cssText = 'display:flex;flex-direction:column;row-gap:1px;position:absolute;visibility:hidden';
    g.appendChild(document.createElement('div')); g.appendChild(document.createElement('div'));
    document.documentElement.appendChild(g);
    if (g.scrollHeight !== 1) document.documentElement.className += ' lf-no-flex-gap';
    document.documentElement.removeChild(g);
})();
