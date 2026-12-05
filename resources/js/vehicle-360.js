// معاينة السيارة 360° (TAS-3021 المرحلة 2): دوران خارجي من لقطات متتالية حول السيارة، وبانوراما داخلية كروية من صورة 2:1.
// window.Veh360.spin(box, frames) و window.Veh360.pano(box, url) — كلاهما يُرجع دالة إزالة. بلا مكتبات: الدوران صور، والبانوراما WebGL (وإلا تمرير أفقي).
const t = (s) => (window.__ ? window.__(s) : s);
const ICON = {
    spin: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/></svg>',
    play: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>',
    pause: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5h4v14H7zM13 5h4v14h-4z"/></svg>',
    full: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>',
    prev: '<svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>',
    next: '<svg class="h-4 w-4 rtl:rotate-180" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>',
};
const btn = (k, label) => `<button type="button" data-v360="${k}" class="grid h-9 w-9 place-items-center rounded-full bg-white/90 text-slate-800 shadow ring-1 ring-slate-200 transition hover:bg-white" aria-label="${label}" title="${label}">${ICON[k]}</button>`;

// الإطار المشترك: المسرح، وتلميح السحب، وشريط التحكم، والتحميل، وملء الشاشة
function frame(box, kind, hint) {
    const root = document.createElement('div');
    root.className = 'absolute inset-0 z-10 select-none overflow-hidden bg-white touch-pan-y dark:bg-slate-900';
    root.dataset.v360Root = kind;
    root.tabIndex = 0;
    root.setAttribute('role', 'application');
    root.setAttribute('aria-label', kind === 'spin' ? t('دوران السيارة 360°: اسحب أو استخدم الأسهم') : t('داخل السيارة 360°: اسحب أو استخدم الأسهم'));
    root.innerHTML = `<div data-v360-stage class="absolute inset-0 cursor-grab active:cursor-grabbing"></div>
        <div data-v360-load class="absolute inset-0 grid place-items-center bg-white/80 text-sm font-semibold text-slate-700 dark:bg-slate-900/80 dark:text-slate-200"><span class="inline-flex items-center gap-2"><span class="h-4 w-4 animate-spin rounded-full border-2 border-slate-300 border-t-slate-900 dark:border-slate-600 dark:border-t-white"></span><span data-v360-pct>${t('جارٍ التحميل…')}</span></span></div>
        <div data-v360-hint class="pointer-events-none absolute inset-x-0 bottom-16 flex justify-center opacity-0 transition-opacity duration-500"><span class="inline-flex items-center gap-2 rounded-full bg-slate-900/80 px-3 py-1.5 text-xs font-semibold text-white">${ICON.spin}${hint}</span></div>
        <span class="pointer-events-none absolute start-3 top-3 rounded-full bg-slate-900 px-2.5 py-1 text-xs font-bold text-white dark:bg-white dark:text-slate-900">${kind === 'spin' ? t('360° خارجي') : t('360° داخلي')}</span>
        <div class="absolute bottom-3 end-3 flex gap-1.5">${kind === 'spin' ? btn('prev', t('السابق')) + btn('next', t('التالي')) : ''}${btn('pause', t('إيقاف الدوران'))}${document.fullscreenEnabled ? btn('full', t('ملء الشاشة')) : ''}</div>`;
    box.appendChild(root);
    const $ = (s) => root.querySelector(s);
    const hintEl = $('[data-v360-hint]');
    return {
        root, stage: $('[data-v360-stage]'),
        progress: (p) => { $('[data-v360-pct]').textContent = `${t('جارٍ التحميل…')} ${Math.round(p * 100)}%`; },
        ready: () => { $('[data-v360-load]').remove(); hintEl.classList.replace('opacity-0', 'opacity-100'); setTimeout(() => hintEl.classList.replace('opacity-100', 'opacity-0'), 2600); },
        fail: () => { $('[data-v360-pct]').textContent = t('تعذّر تحميل المعاينة'); root.querySelector('.animate-spin')?.remove(); },
        // زر الإيقاف/التشغيل يعكس حالة الدوران التلقائي
        playing: (on) => { const b = $('[data-v360="pause"]'); b.innerHTML = on ? ICON.pause : ICON.play; b.setAttribute('aria-label', on ? t('إيقاف الدوران') : t('تشغيل الدوران')); b.title = b.getAttribute('aria-label'); },
        on: (k, fn) => $(`[data-v360="${k}"]`)?.addEventListener('click', (e) => { e.stopPropagation(); fn(); }),
        full: () => { if (document.fullscreenElement) document.exitFullscreen(); else root.requestFullscreen?.(); },
    };
}

// السحب بالمؤشر (الفأرة واللمس والقلم): cb(dx, dy) لكل حركة، وend(vx) للقصور الذاتي
function drag(el, cb, end) {
    let id = null, x = 0, y = 0, vx = 0, last = 0;
    el.addEventListener('pointerdown', (e) => { id = e.pointerId; x = e.clientX; y = e.clientY; vx = 0; last = performance.now(); el.setPointerCapture(id); cb(0, 0, true); });
    el.addEventListener('pointermove', (e) => {
        if (e.pointerId !== id) return;
        const now = performance.now(), dx = e.clientX - x, dy = e.clientY - y;
        vx = dx / Math.max(1, now - last); x = e.clientX; y = e.clientY; last = now;
        cb(dx, dy, false);
    });
    const up = (e) => { if (e.pointerId !== id) return; id = null; end?.(performance.now() - last < 80 ? vx : 0); };
    el.addEventListener('pointerup', up);
    el.addEventListener('pointercancel', up);
}

/** الدوران الخارجي: اللقطات بترتيب رفعها حول السيارة، والسحب أفقيًا يديرها */
function spin(box, frames) {
    const ui = frame(box, 'spin', t('اسحب لتدوير السيارة'));
    const img = document.createElement('img');
    img.alt = '';
    img.draggable = false;
    img.className = 'pointer-events-none h-full w-full object-contain p-2';
    ui.stage.appendChild(img);
    const n = frames.length, cache = [];
    let at = 0, pos = 0, auto = true, raf = 0, coast = 0, alive = true, loaded = 0;
    const show = (p) => { pos = ((p % n) + n) % n; const i = Math.floor(pos); if (i !== at || !img.src) { at = i; img.src = frames[i]; } };
    // تحميل كل اللقطات أولًا حتى لا يتقطع الدوران
    frames.forEach((u, i) => {
        const im = new Image();
        im.onload = im.onerror = () => { loaded++; ui.progress(loaded / n); if (loaded === n && alive) { ui.ready(); show(0); loop(); } };
        im.src = u;
        cache[i] = im;
    });
    ui.playing(true);
    let lastT = 0;
    function loop(ts = performance.now()) {
        if (!alive) return;
        const dt = lastT ? Math.min(64, ts - lastT) : 16; lastT = ts;
        if (coast) { show(pos + coast * dt); coast *= 0.94; if (Math.abs(coast) < 0.002) coast = 0; }
        else if (auto) show(pos + dt * n / 9000); // دورة كاملة كل 9 ثوانٍ
        raf = requestAnimationFrame(loop);
    }
    const stop = () => { auto = false; ui.playing(false); };
    // عرض المسرح كاملًا = دورة واحدة تقريبًا
    const perPx = () => n / Math.max(200, ui.stage.clientWidth);
    drag(ui.stage, (dx, _dy, start) => { if (start) { stop(); coast = 0; return; } show(pos - dx * perPx()); }, (vx) => { coast = -vx * perPx() * 0.9; });
    ui.on('prev', () => { stop(); show(Math.floor(pos) - 1); });
    ui.on('next', () => { stop(); show(Math.floor(pos) + 1); });
    ui.on('pause', () => { auto = !auto; coast = 0; ui.playing(auto); });
    ui.on('full', ui.full);
    ui.root.addEventListener('keydown', (e) => {
        const d = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
        if (d) { e.preventDefault(); stop(); show(Math.floor(pos) + (document.dir === 'rtl' ? -d : d)); }
    });
    return () => { alive = false; cancelAnimationFrame(raf); ui.root.remove(); };
}

const VS = 'attribute vec2 p;varying vec2 v;void main(){v=p;gl_Position=vec4(p,0.,1.);}';
// كل بكسل شعاع من الكاميرا يُحوَّل إلى خط طول وعرض في الصورة متساوية المستطيلات
const FS = `precision highp float;varying vec2 v;uniform sampler2D tex;uniform float yaw,pitch,fov,aspect;
const float PI=3.14159265;
void main(){
  float f=tan(fov*.5);vec3 d=normalize(vec3(v.x*f*aspect,v.y*f,-1.));
  float cp=cos(pitch),sp=sin(pitch);d=vec3(d.x,d.y*cp-d.z*sp,d.y*sp+d.z*cp);
  float cy=cos(yaw),sy=sin(yaw);d=vec3(d.x*cy+d.z*sy,d.y,-d.x*sy+d.z*cy);
  float u=fract(atan(d.x,-d.z)/(2.*PI)+.5);float w=acos(clamp(d.y,-1.,1.))/PI;
  gl_FragColor=texture2D(tex,vec2(u,w));
}`;

/** البانوراما الداخلية: صورة 2:1 (كاميرا 360°) تُعرض كرويًا، والسحب يلتفت، والعجلة أو القرص يقرّب */
function pano(box, url) {
    const ui = frame(box, 'pano', t('اسحب للتجوّل داخل السيارة'));
    let yaw = 0, pitch = 0, fov = 80 * Math.PI / 180, auto = true, alive = true, raf = 0, coast = 0;
    const canvas = document.createElement('canvas');
    canvas.className = 'pointer-events-none h-full w-full';
    ui.stage.appendChild(canvas);
    const gl = canvas.getContext('webgl', { antialias: false, preserveDrawingBuffer: false });
    const im = new Image();
    im.crossOrigin = 'anonymous';
    let draw = () => {};
    im.onerror = () => ui.fail();
    im.onload = () => {
        if (!alive) return;
        if (gl) draw = glDraw(gl, canvas, im); else draw = flatDraw(ui.stage, canvas, im);
        if (!draw) { ui.fail(); return; }
        ui.ready();
        loop();
    };
    im.src = url;
    ui.playing(true);
    const clampPitch = () => { pitch = Math.max(-1.35, Math.min(1.35, pitch)); };
    let lastT = 0;
    function loop(ts = performance.now()) {
        if (!alive) return;
        const dt = lastT ? Math.min(64, ts - lastT) : 16; lastT = ts;
        if (coast) { yaw += coast * dt; coast *= 0.93; if (Math.abs(coast) < 0.00002) coast = 0; }
        else if (auto) yaw += dt * 0.00006;
        draw(yaw, pitch, fov);
        raf = requestAnimationFrame(loop);
    }
    const stop = () => { auto = false; ui.playing(false); };
    const perPx = () => fov / Math.max(200, ui.stage.clientHeight);
    drag(ui.stage, (dx, dy, start) => { if (start) { stop(); coast = 0; return; } yaw -= dx * perPx(); pitch += dy * perPx(); clampPitch(); }, (vx) => { coast = -vx * perPx(); });
    const zoom = (k) => { fov = Math.max(0.6, Math.min(1.75, fov * k)); };
    ui.stage.addEventListener('wheel', (e) => { e.preventDefault(); stop(); zoom(e.deltaY > 0 ? 1.08 : 1 / 1.08); }, { passive: false });
    // التقريب بإصبعين
    const touches = new Map();
    let pinch = 0;
    ui.stage.addEventListener('pointerdown', (e) => touches.set(e.pointerId, e));
    ui.stage.addEventListener('pointermove', (e) => {
        if (!touches.has(e.pointerId)) return;
        touches.set(e.pointerId, e);
        if (touches.size !== 2) { pinch = 0; return; }
        const [a, b] = [...touches.values()], d = Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
        if (pinch) zoom(pinch / d);
        pinch = d;
    });
    ['pointerup', 'pointercancel'].forEach((ev) => ui.stage.addEventListener(ev, (e) => { touches.delete(e.pointerId); pinch = 0; }));
    ui.on('pause', () => { auto = !auto; coast = 0; ui.playing(auto); });
    ui.on('full', ui.full);
    ui.root.addEventListener('keydown', (e) => {
        const k = { ArrowLeft: [-0.12, 0], ArrowRight: [0.12, 0], ArrowUp: [0, 0.1], ArrowDown: [0, -0.1] }[e.key];
        if (k) { e.preventDefault(); stop(); yaw += k[0]; pitch += k[1]; clampPitch(); }
        if (e.key === '+' || e.key === '=') zoom(1 / 1.1);
        if (e.key === '-') zoom(1.1);
    });
    return () => { alive = false; cancelAnimationFrame(raf); ui.root.remove(); };
}

function glDraw(gl, canvas, im) {
    const sh = (type, src) => { const s = gl.createShader(type); gl.shaderSource(s, src); gl.compileShader(s); return gl.getShaderParameter(s, gl.COMPILE_STATUS) ? s : null; };
    const vs = sh(gl.VERTEX_SHADER, VS), fs = sh(gl.FRAGMENT_SHADER, FS);
    if (!vs || !fs) return null;
    const prog = gl.createProgram();
    gl.attachShader(prog, vs); gl.attachShader(prog, fs); gl.linkProgram(prog);
    if (!gl.getProgramParameter(prog, gl.LINK_STATUS)) return null;
    gl.useProgram(prog);
    gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
    gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
    const loc = gl.getAttribLocation(prog, 'p');
    gl.enableVertexAttribArray(loc);
    gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
    // صور الجوال قد تتجاوز حد البطاقة: تُصغَّر على لوحة رسم أولًا
    const max = gl.getParameter(gl.MAX_TEXTURE_SIZE);
    let src = im;
    if (im.naturalWidth > max) {
        const c = document.createElement('canvas'), k = max / im.naturalWidth;
        c.width = max; c.height = Math.round(im.naturalHeight * k);
        c.getContext('2d').drawImage(im, 0, 0, c.width, c.height);
        src = c;
    }
    gl.bindTexture(gl.TEXTURE_2D, gl.createTexture());
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
    try { gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGB, gl.RGB, gl.UNSIGNED_BYTE, src); } catch { return null; }
    const u = (n) => gl.getUniformLocation(prog, n);
    const U = { yaw: u('yaw'), pitch: u('pitch'), fov: u('fov'), aspect: u('aspect') };
    return (yaw, pitch, fov) => {
        const r = Math.min(2, window.devicePixelRatio || 1), w = Math.round(canvas.clientWidth * r), h = Math.round(canvas.clientHeight * r);
        if (canvas.width !== w || canvas.height !== h) { canvas.width = w; canvas.height = h; gl.viewport(0, 0, w, h); }
        gl.uniform1f(U.yaw, yaw); gl.uniform1f(U.pitch, pitch); gl.uniform1f(U.fov, fov); gl.uniform1f(U.aspect, w / Math.max(1, h));
        gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    };
}

// بلا WebGL: الصورة أسطوانة تمرّ أفقيًا
function flatDraw(stage, canvas, im) {
    canvas.remove();
    stage.style.backgroundImage = `url("${im.src}")`;
    stage.style.backgroundRepeat = 'repeat-x';
    return (yaw, pitch, fov) => {
        const h = stage.clientHeight * (1.75 / fov) * 1.6, w = h * im.naturalWidth / im.naturalHeight;
        stage.style.backgroundSize = `${w}px ${h}px`;
        stage.style.backgroundPosition = `${-(yaw / (2 * Math.PI)) * w}px ${(stage.clientHeight - h) / 2 + pitch * h / Math.PI}px`;
    };
}

window.Veh360 = { spin, pano };
