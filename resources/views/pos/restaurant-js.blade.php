        // ===== وضع المطعم: الطلب على الخادم (يراه كل جهاز في الفرع والمطبخ)، والإرسال للمطبخ بالفرق فقط =====
        RST = (() => {
            const CFG = {{ \Illuminate\Support\Js::from($restaurant) }};
            const PK = 'pos.rest.print.' + register;
            const CONTACT = ['pickup', 'delivery']; // أنواع تحمل بيانات الزبون (والعنوان للتوصيل، والوقت للاستلام)
            const SVC0 = Object.keys(CFG.services)[0]; // الفرع السحابي يبدأ بالتوصيل (TAS-2997)
            let st = {service: SVC0, table: null, guests: null, delivery: null, order: null}; // order = آخر نسخة محفوظة من الطلب المحمّل
            let data = {tables: [], orders: [], requests: []};
            let opening = false; // فتح طلب محفوظ يضبط عميله برمجيًا: لا يستبدل جوال الطلب واسمه بما في ملف العميل
            // حقل العميل نفسه (بحثه و«+ عميل جديد») ينتقل إلى لوحة الطلب (TAS-3699)، في الأنواع التي لم يُخفه فيها التاجر
            $('rCust').append($('partyBox')); $('partyBox').classList.remove('hidden');
            const custOn = () => (CFG.customer || Object.keys(CFG.services)).includes(st.service);
            // «الدفع قبل التحضير» لنوع الطلب: الحفظ لا يرسل للمطبخ، والدفع يرسله (وما وصل المطبخ قبلها يبقى بلا حجز)
            const holds = () => (CFG.payFirst || []).includes(st.service) && (!st.order || st.order.held);
            let seenReq = null; // أرقام الطلبات المعروفة: الجديد منها ينبّه الكاشير
            const keyOf = l => `${l.id}|${l.unit_id ?? ''}|${(l.kn || '').trim()}${l.mods?.length ? '|m' + modsKey(l.mods) : ''}`; // مثل مفتاح الخادم
            const sentOf = () => Object.fromEntries((st.order?.items || []).map(i => [i.key, +i.sent || 0]));
            const lines = () => cart.map(l => ({product_id: l.id, unit_id: l.unit_id, quantity: +l.qty, price: l.manual ? +l.price : undefined, discount: +l.discount || undefined, note: (l.kn || '').trim() || undefined, modifiers: l.mods ? l.mods.map(o => o.id) : undefined, free: l.free?.length ? l.free.map(f => ({product_id: f.id, quantity: +f.qty})) : undefined}));
            // تغييرات لم تصل المطبخ: سطر جديد أو كمية زادت أو نقصت أو سطر حُذف
            function dirty() {
                const sent = sentOf(), now = {};
                cart.forEach(l => { const k = keyOf(l); now[k] = (now[k] || 0) + (+l.qty || 0); });
                return Object.keys({...sent, ...now}).some(k => Math.abs((now[k] || 0) - (sent[k] || 0)) > 0.0005);
            }
            const printOn = () => localStorage.getItem(PK) !== 'off';
            // تذكرة لكل قسم مطبخ: تُطبع واحدة بعد الأخرى (نافذة الطباعة لا تقبل أكثر من مستند في وقت واحد)
            // how = طريقة الفرع (TAS-2969): always = الطباعة الواحدة تُطبع دائمًا، device = حسب خيار هذا الجهاز، none = تطبعها أجهزة الأقسام
            // تذاكر الأقسام التي تستلم على طابعة لا تصل هنا (في طابور الفرع، TAS-2886)، والباقي بإعداد «تذكرة المطبخ» في الصندوق
            const printAll = async (urls, how = 'device') => { urls = (urls || []).filter(Boolean); if (how === 'none' || (how !== 'always' && !printOn()) || !urls.length) return; const st = await lfeenPrint('kitchen', urls[0], {fallback: 'frame'}); if (urls.length > 1) setTimeout(() => printAll(urls.slice(1), how), st === 'sent' ? 2500 : 300); };
            // ملصقات الإرسال للمطبخ (TAS-3948): بعد التذاكر، ومتى اختار التاجر طباعتها تلقائيًا
            const printLabels = d => { if (d.labels_auto) setTimeout(() => lfeenPrint('label', d.labels_auto, {fallback: 'frame'}), 2600); };
            $('rPrint').checked = printOn();
            $('rPrint').closest('label').hidden = CFG.flow === 'single' || CFG.flow === 'printer';
            $('rPrint').addEventListener('change', e => localStorage.setItem(PK, e.target.checked ? 'on' : 'off'));
            const ago = m => m < 1 ? __('الآن') : m < 60 ? __(':m د').replace(':m', m) : m < 1440 ? __(':h س :m د').replace(':h', Math.floor(m / 60)).replace(':m', m % 60) : __(':d يوم').replace(':d', Math.floor(m / 1440));

            function paint() {
                document.querySelectorAll('[data-svc]').forEach(b => b.setAttribute('aria-checked', b.dataset.svc === st.service));
                $('rDine').classList.toggle('hidden', st.service !== 'dine_in');
                $('rTableTxt').textContent = st.table ? st.table.name : CFG.pick;
                $('rGuests').value = st.guests || '';
                const contact = CONTACT.includes(st.service);
                $('rDel').classList.toggle('hidden', !contact); $('rDel').classList.toggle('grid', contact);
                const del = st.service === 'delivery';
                $('rDelGeo').classList.toggle('hidden', !del); $('rDelMark').classList.toggle('hidden', !del); $('rDelTimeL').classList.toggle('hidden', st.service !== 'pickup');
                $('rDelMark').value = st.delivery?.landmark || '';
                paintLoc();
                // الجوال من العميل المختار، والحقل يظهر فقط لعميل بلا جوال، أو لطلب فيه جوال بلا عميل، أو حين أخفى التاجر حقل العميل لهذا النوع
                const pty = $('party').selectedOptions[0], chosen = !!pty?.value, cust = custOn();
                $('rCust').classList.toggle('hidden', !cust);
                const askPhone = contact && (!cust || (chosen ? !pty.dataset.phone : !!st.delivery?.phone));
                $('rDelPhone').classList.toggle('hidden', !askPhone);
                $('rDelPhone').placeholder = st.service === 'pickup' ? __('جوال العميل (مطلوب للاستلام)') : __('جوال العميل');
                // في نافذة البحث الخيار الفارغ «بدون عميل»، وفي الحقل نفسه دعوة للبحث أو الإضافة
                $('party').options[0].textContent = __('بدون عميل');
                const pkl = $('party-pk')?.querySelector('[data-pk-label]'); if (pkl && !chosen) pkl.textContent = __('ابحث عن العميل أو أضفه');
                if (typeof sideMeta === 'function') sideMeta();
                $('rDelPhone').value = st.delivery?.phone || ''; $('rDelName').value = st.delivery?.name || ''; $('rDelAddr').value = st.delivery?.address || ''; $('rDelTime').value = st.delivery?.time || '';
                const o = st.order;
                const hold = holds();
                $('rSendTxt').textContent = hold ? __('حفظ الطلب') : CFG.flow === 'single' ? __('طباعة الطلب') : __('إرسال للمطبخ');
                $('rSend').title = hold ? __('الدفع قبل التحضير: يصل المطبخ بعد الدفع') + ' (Alt+K)' : 'Alt+K';
                $('rOrder').classList.toggle('hidden', !o); $('rOrder').classList.toggle('flex', !!o);
                if (o) { $('rOrderNo').textContent = __('طلب رقم :n').replace(':n', o.number); $('rOrderMeta').textContent = [o.place, o.user, ago(o.minutes), o.paid > 0 ? __('دُفع منه :x').replace(':x', money(o.paid)) : '', o.scheduled ? __('مجدول: :t').replace(':t', o.scheduled) : o.held ? __('يصل المطبخ بعد الدفع') : '', o.waiting ? __('فيه أصناف لم تُرسل للمطبخ') : ''].filter(Boolean).join(' · '); }
                $('rSplitBtn').classList.toggle('hidden', !o || !!split); $('rBillBtn').classList.toggle('hidden', !o || !!split); $('rPagerBtn').classList.toggle('hidden', !o?.pager_url || !!split); $('rLabelsBtn').classList.toggle('hidden', !o?.labels_url || !!split);
                $('rSplitBar').classList.toggle('hidden', !split); $('rSplitBar').classList.toggle('flex', !!split);
                if (split) $('rSplitTxt').textContent = split.mode === 'equal' ? __('حصة واحدة من :n من الطلب رقم :o').replace(':n', split.n).replace(':o', o?.number) : __('أصناف مختارة من الطلب رقم :o').replace(':o', o?.number);
                const reqs = (data.requests || []).length;
                document.querySelectorAll('[data-rest-count]').forEach(b => { b.textContent = reqs ? `${data.orders.length} · ${reqs} ${__('جديد')}` : data.orders.length; b.classList.toggle('badge-warn', data.orders.length > 0 || reqs > 0); b.title = reqs ? __(':n طلب من الطاولات بانتظارك').replace(':n', reqs) : ''; });
                if (typeof reqTotal === 'function') reqTotal();
            }
            document.querySelectorAll('[data-svc]').forEach(b => b.addEventListener('click', () => {
                st.service = b.dataset.svc; if (st.service !== 'dine_in') st.table = null;
                if (CONTACT.includes(st.service) && !st.delivery?.phone) { const ph = $('party').selectedOptions[0]?.dataset.phone; if (ph) st.delivery = {...(st.delivery || {}), phone: ph}; }
                paint(); if (CONTACT.includes(st.service) && !st.delivery?.phone) (custOn() && !$('party').value ? $('party-pk') : $('rDelPhone'))?.focus();
            }));
            $('rGuests').addEventListener('input', e => st.guests = +e.target.value || null);
            // بيانات التوصيل: الجوال من ملف العميل المختار، وجوال معروف يختار عميله (ما يُترك فارغًا يكمله الخادم من ملف العميل)
            const delOf = () => {
                const pick = st.service === 'pickup', g = st.delivery || {};
                const d = {phone: $('rDelPhone').value.trim() || null, name: $('rDelName').value.trim() || null, address: pick ? null : $('rDelAddr').value.trim() || null, time: pick ? $('rDelTime').value || null : null,
                    landmark: pick ? null : $('rDelMark').value.trim() || null, lat: pick ? null : g.lat ?? null, lng: pick ? null : g.lng ?? null, zone: pick ? null : g.zone ?? null};
                Object.keys(d).forEach(k => d[k] === null && delete d[k]);
                return Object.keys(d).length ? d : null;
            };
            ['rDelPhone', 'rDelName', 'rDelAddr', 'rDelTime', 'rDelMark'].forEach(id => $(id).addEventListener('input', () => st.delivery = delOf()));

            // ===== موقع التوصيل من الخريطة (TAS-2997): Leaflet وOSM كما في المنيو، والعنوان من Nominatim، والمنطقة بنفس حساب الخادم =====
            const MAP = CFG.map || {}, NOMI = 'https://nominatim.openstreetmap.org', LANG = document.documentElement.lang || 'ar';
            const zoneOf = (lat, lng) => window.menuZone ? window.menuZone(MAP.shop, MAP.zones, lat, lng) : null;
            function paintLoc() {
                const g = st.service === 'delivery' ? st.delivery : null, box = $('rDelLoc');
                const on = g?.lat != null;
                box.classList.toggle('hidden', !on); box.classList.toggle('flex', on);
                $('rMapBtn').classList.toggle('!border-slate-900', on); $('rMapBtn').classList.toggle('dark:!border-white', on);
                if (!on) return;
                const out = (MAP.zones || []).length && !zoneOf(g.lat, g.lng);
                box.innerHTML = `<svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21z"/></svg>`
                    + `<span class="min-w-0 flex-1 truncate">${esc(out ? __('الموقع خارج مناطق التوصيل') : g.zone ? __('منطقة :z').replace(':z', g.zone) : __('حُدد الموقع على الخريطة'))}</span>`
                    + `<button type="button" class="shrink-0 underline underline-offset-4" data-loc-clear>${__('إزالة')}</button>`;
                box.classList.toggle('font-semibold', !!out);
            }
            $('rDelLoc').addEventListener('click', e => { if (e.target.closest('[data-loc-clear]')) { const {lat, lng, zone, map, ...rest} = st.delivery || {}; st.delivery = Object.keys(rest).length ? rest : null; paintLoc(); } });
            let mapUi = null, pin = null, autoAddr = null;
            async function reverse(lat, lng) {
                $('rMapInfo').textContent = __('جارٍ جلب العنوان…');
                const z = zoneOf(lat, lng), out = (MAP.zones || []).length && !z;
                let addr = '';
                try {
                    const a = (await (await fetch(`${NOMI}/reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=${LANG}&lat=${lat}&lon=${lng}`)).json()).address || {};
                    addr = [a.suburb || a.neighbourhood || a.quarter || a.city_district, a.road, a.house_number, a.city || a.town || a.village].filter(Boolean).join(LANG === 'ar' ? '، ' : ', ');
                } catch { /* بلا اتصال بخدمة العناوين يبقى الموقع ويُكتب العنوان يدويًا */ }
                if (pin?.lat !== lat || pin?.lng !== lng) return; // موقع أحدث اختير أثناء الجلب
                pin.addr = addr; pin.zone = z?.name || null;
                $('rMapInfo').innerHTML = `<b class="block">${esc(addr || __('لم يُعثر على اسم الشارع، اكتبه في العنوان.'))}</b>`
                    + `<span class="${out ? 'font-semibold text-slate-900 dark:text-white' : 'text-slate-500'}">${esc(out ? __('الموقع خارج مناطق توصيل الفرع.') : z ? __('منطقة :z').replace(':z', z.name) + (z.fee ? ' · ' + __('رسوم التوصيل :x').replace(':x', money(z.fee)) : '') : '')}</span>`;
                $('rMapOk').disabled = !!out;
            }
            function openMap() {
                if (!window.menuMap) return flash(__('تعذّر تحميل الخريطة. حدّث الصفحة وحاول مرة أخرى.'), 'error');
                const g = st.delivery?.lat != null ? [st.delivery.lat, st.delivery.lng] : null;
                pin = g ? {lat: g[0], lng: g[1]} : null; $('rMapOk').disabled = !pin;
                $('rMapInfo').textContent = __('انقر موقع العميل على الخريطة أو اسحب العلامة.');
                $('rMapDlg').showModal();
                const onPick = (lat, lng) => { pin = {lat: +lat.toFixed(6), lng: +lng.toFixed(6)}; $('rMapOk').disabled = true; reverse(pin.lat, pin.lng); };
                if (!mapUi) mapUi = window.menuMap($('rMapBox'), {shop: MAP.shop, zones: MAP.zones, start: g}, onPick);
                else if (g) mapUi.go(g[0], g[1]);
                setTimeout(() => mapUi.resize(), 60);
                if (g) reverse(g[0], g[1]);
            }
            $('rMapFind').addEventListener('submit', async e => {
                e.preventDefault(); const q = $('rMapQ').value.trim(); if (!q) return;
                $('rMapInfo').textContent = __('جارٍ البحث…');
                try {
                    const r = (await (await fetch(`${NOMI}/search?format=jsonv2&limit=1&countrycodes=sa&accept-language=${LANG}&q=${encodeURIComponent(q)}`)).json())[0];
                    r ? mapUi.go(+r.lat, +r.lon) : $('rMapInfo').textContent = __('لا نتائج. جرّب اسم الحي أو انقر الموقع على الخريطة.');
                } catch { $('rMapInfo').textContent = __('تعذّر البحث الآن. انقر الموقع على الخريطة.'); }
            });
            $('rMapMe').addEventListener('click', () => navigator.geolocation ? navigator.geolocation.getCurrentPosition(p => mapUi.go(p.coords.latitude, p.coords.longitude), () => flash(__('لم يُسمح بتحديد موقع الجهاز.'), 'warning'), {enableHighAccuracy: true, timeout: 10000}) : null);
            $('rMapOk').addEventListener('click', () => {
                if (!pin) return;
                // العنوان المجلوب يملأ الحقل إن كان فارغًا أو مجلوبًا من قبل، ولا يمسح ما كتبه الكاشير
                if (pin.addr && (!$('rDelAddr').value.trim() || $('rDelAddr').value === autoAddr)) { $('rDelAddr').value = pin.addr; autoAddr = pin.addr; }
                st.delivery = {...(delOf() || {}), lat: pin.lat, lng: pin.lng, zone: pin.zone};
                paintLoc(); $('rMapDlg').close(); $('rDelMark').focus();
            });
            const digits = v => (v || '').replace(/\D/g, '').replace(/^(00966|966|0)/, '');
            $('rDelPhone').addEventListener('change', () => {
                const n = digits($('rDelPhone').value);
                if (n.length < 9 || $('party').value) return;
                const opt = [...$('party').options].find(o => o.value && digits(o.dataset.phone) === n);
                if (opt) { $('party').value = opt.value; $('party').dispatchEvent(new Event('change')); flash(__('العميل: :name').replace(':name', opt.textContent.trim())); }
            });
            // اختيار عميل آخر يأخذ جواله واسمه (الاسم يكمله الخادم من ملفه)، وإزالته تمسحهما
            $('party').addEventListener('change', () => {
                if (opening || !CONTACT.includes(st.service)) return;
                const ph = $('party').selectedOptions[0]?.dataset.phone || '';
                $('rDelPhone').value = ph; $('rDelName').value = '';
                st.delivery = delOf(); paint();
                if ($('party').value && !ph) $('rDelPhone').focus();
            });

            async function refresh() {
                try {
                    const r = await fetch(CFG.orders, {headers: {Accept: 'application/json'}, cache: 'no-store'});
                    if (r.ok) data = await r.json();
                } catch {}
                const ids = (data.requests || []).map(x => x.id), fresh = seenReq ? data.requests.filter(x => !seenReq.has(x.id)) : [];
                seenReq = new Set(ids);
                if (fresh.length) {
                    const x = fresh[fresh.length - 1];
                    window.toast?.(`${x.table}: ${x.kind_label}${fresh.length > 1 ? ' (+' + (fresh.length - 1) + ')' : ''}`, 'warning');
                    if (SOUNDS) try { const a = new AudioContext(), o = a.createOscillator(), g = a.createGain(); o.frequency.value = 880; g.gain.value = 0.08; o.connect(g).connect(a.destination); o.start(); o.stop(a.currentTime + 0.25); } catch {}
                }
                markOut();
                paint();
                if ($('rTablesDlg').open) paintTables();
            }
            function paintReqs() {
                const list = data.requests || [];
                $('rReqWrap').classList.toggle('hidden', !list.length);
                // بطاقة مرتبة (BUG-3557): نوع الطلب ووقت وصوله، ثم الموعد محسوبًا الآن (والفائت بلون التنبيه)، ثم العميل وجواله، ثم تفاصيل الاستلام
                $('rReqs').innerHTML = list.map(x => `<div class="flex flex-col rounded-xl border-2 ${x.when?.late ? 'border-rose-500' : 'border-slate-900 dark:border-white'} p-3" data-req="${x.id}">
                    <div class="flex items-start justify-between gap-2"><span class="min-w-0"><b class="block truncate">${esc(x.table)}</b><span class="text-xs text-slate-500">${esc(x.service ? __('من المنيو') : x.kind_label)}</span></span>
                        <span class="shrink-0 text-xs text-slate-500" title="${esc(__('وصل الطلب'))}">${x.minutes < 1 ? __('الآن') : __('قبل :t').replace(':t', ago(x.minutes))}</span></div>
                    ${x.when ? `<div class="mt-2"><span class="badge ${x.when.late ? 'badge-bad' : 'badge-warn'}" data-req-when="${x.when.late ? 'late' : 'due'}">${esc((x.when.late ? __('فات موعده: :t') : __('مجدول: :t')).replace(':t', x.when.label))}</span></div>` : ''}
                    ${x.paid ? `<div class="mt-2"><span class="badge badge-success" data-req-paid>${esc(x.paid_label || __('مدفوع'))}</span></div>` : ''}
                    ${x.name || x.phone ? `<div class="mt-2 flex flex-wrap items-center gap-x-2 text-sm"><b>${esc(x.name || '')}</b>${x.phone ? `<a href="tel:${esc(x.phone)}" class="tabular-nums text-slate-600 underline-offset-2 hover:underline dark:text-slate-300" dir="ltr">${esc(x.phone)}</a>` : ''}</div>` : ''}
                    ${x.details ? `<div class="mt-0.5 text-xs leading-relaxed text-slate-600 dark:text-slate-300">${esc(x.details)}${x.map ? ` · <a href="${esc(x.map)}" target="_blank" rel="noopener" class="underline">${__('الموقع')}</a>` : ''}</div>` : (x.map ? `<a href="${esc(x.map)}" target="_blank" rel="noopener" class="mt-0.5 text-xs underline">${__('الموقع')}</a>` : '')}
                    ${x.kind === 'order' ? `<ul class="mt-1.5 space-y-0.5 text-sm">${x.items.map(i => `<li>${+i.quantity} × ${esc(i.name)}${i.mods ? ` <span class="text-xs text-slate-500">(${esc(i.mods)})</span>` : ''}${i.note ? ` <span class="text-xs text-slate-500">— ${esc(i.note)}</span>` : ''}</li>`).join('')}</ul>
                        <div class="mt-1 text-xs text-slate-500">${[x.guests ? __(':n أشخاص').replace(':n', x.guests) : '', x.notes ? esc(x.notes) : '', (x.paid ? __('المدفوع') : __('الإجمالي التقديري')) + ' ' + money(x.total)].filter(Boolean).join(' · ')}</div>` : ''}
                    <div class="mt-auto flex gap-2 pt-2">
                        <button type="button" data-rq-ok="${x.id}" class="btn btn-primary flex-1 !py-1.5 text-sm">${x.kind === 'order' ? (x.scheduled ? __('تأكيد (يصل المطبخ في وقت تحضيره)') : __('تأكيد وإرسال للمطبخ')) : __('تم')}</button>
                        ${x.kind === 'order' ? `<button type="button" data-rq-no="${x.id}" class="btn btn-ghost !py-1.5 text-sm">${__('رفض')}</button>` : ''}
                    </div></div>`).join('');
            }
            // رفض طلب المنيو (طلب حسن، TAS-3657): نافذة تطلب السبب ثم تأكيدًا صريحًا، فلا يُرفض طلب بضغطة خاطئة، ويرى الضيف السبب
            const REJECT_WHY = [__('نفدت بعض الأصناف'), __('الطلبات كثيرة الآن'), __('خارج منطقة التوصيل'), __('خارج ساعات العمل')];
            function askReason(x) {
                return new Promise(done => {
                    const d = document.createElement('dialog');
                    d.className = 'w-[min(28rem,calc(100vw-2rem))] rounded-2xl border border-slate-200 bg-white p-0 text-slate-900 shadow-xl backdrop:bg-black/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100';
                    d.setAttribute('data-reject-dlg', '');
                    d.innerHTML = `<form method="dialog" class="flex max-h-[85dvh] flex-col">
                        <div class="border-b border-slate-200 px-4 py-3 dark:border-slate-800"><b class="block">${esc(__('رفض طلب «:t»').replace(':t', x.table))}</b>
                            <span class="mt-0.5 block text-xs text-slate-500">${esc(x.paid ? __('يُرد المبلغ إلى وسيلة الدفع نفسها، ويرى الضيف سبب الرفض.') : __('يرى الضيف سبب الرفض في حالة طلبه.'))}</span></div>
                        <div class="space-y-2 overflow-y-auto px-4 py-3">
                            <p class="text-sm font-semibold">${esc(__('سبب الرفض'))}</p>
                            ${REJECT_WHY.map((w, i) => `<label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="why" value="${esc(w)}"> ${esc(w)}</label>`).join('')}
                            <label class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 px-3 py-2 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="why" value=""> ${esc(__('سبب آخر'))}</label>
                            <input name="other" class="input hidden" maxlength="200" placeholder="${esc(__('اكتب السبب'))}" data-reject-other>
                            <p class="hidden text-sm text-rose-600" data-reject-err>${esc(__('اختر سبب الرفض أو اكتبه.'))}</p>
                        </div>
                        <div class="flex gap-2 border-t border-slate-200 px-4 py-3 dark:border-slate-800">
                            <button type="submit" value="ok" class="btn flex-1 !bg-rose-600 !text-white hover:!bg-rose-700" data-reject-confirm>${esc(__('تأكيد الرفض'))}</button>
                            <button type="submit" value="cancel" class="btn btn-ghost" formnovalidate>${esc(__('تراجع'))}</button></div></form>`;
                    document.body.append(d);
                    const f = d.querySelector('form'), other = f.other;
                    f.addEventListener('change', () => { const on = f.querySelector('[name=why]:checked')?.value === ''; other.classList.toggle('hidden', !on); if (on) other.focus(); });
                    f.addEventListener('submit', e => {
                        if (e.submitter?.value !== 'ok') return;
                        const pick = f.querySelector('[name=why]:checked'), why = pick ? (pick.value || other.value.trim()) : '';
                        if (!why) { e.preventDefault(); f.querySelector('[data-reject-err]').classList.remove('hidden'); return; }
                        d.dataset.why = why;
                    });
                    d.addEventListener('close', () => { done(d.returnValue === 'ok' ? d.dataset.why || null : null); d.remove(); });
                    d.showModal();
                });
            }
            async function handleReq(id, ok) {
                const x = (data.requests || []).find(r => r.id === id);
                if (!x) return;
                const reason = ok ? null : await askReason(x);
                if (!ok && !reason) return;
                document.querySelectorAll(`[data-rq-ok="${id}"],[data-rq-no="${id}"]`).forEach(b => b.disabled = true);
                try {
                    const r = await fetch(ok ? x.accept_url : x.reject_url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(ok ? {register} : {register, reason})});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(d.errors ? Object.values(d.errors).flat()[0] : (d.message || __('تعذّر الحفظ.')));
                    if (d.order) {
                        printAll(d.ticket_urls || [d.ticket_url], d.kitchen_print); printLabels(d);
                        window.toast?.((d.order.scheduled ? __('أُكّد طلب «:t» (الطلب رقم :n)، ويصل المطبخ قبل موعده :s بمدة التحضير.').replace(':s', d.order.scheduled) : d.order.held ? __('حُفظ طلب «:t» (الطلب رقم :n)، ويصل المطبخ بعد الدفع.') : __('أُرسل طلب «:t» إلى المطبخ (الطلب رقم :n).')).replace(':t', x.table).replace(':n', d.order.number), 'success');
                    }
                    const loaded = d.order && st.order?.id === d.order.id;
                    await refresh();
                    if (loaded) { // الطلب نفسه مفتوح على هذه الشاشة: يُعاد تحميله بأصنافه الجديدة
                        if (dirty()) flash(__('أُضيفت أصناف الطاولة إلى الطلب. افتحه من «الطاولات» ليظهر كاملًا.'));
                        else { const o = data.orders.find(y => y.id === d.order.id); st.order = null; clear(); if (o) open(o); }
                    }
                } catch (e) { window.toast?.(e.message, 'error'); refresh(); }
            }

            // مخطط الطاولات (TAS-3616): تبويب لكل طابق، ومجموعات حسب القسم بشارة نوعه، والطاولة بسعتها ونوعها،
            // وتصفية بالنوع (عائلات، أفراد؛ والمختلط يظهر مع كل نوع)، والطاولة التي لا تسع عدد الأشخاص باهتة
            const KINDS = {families: __('عائلات'), individuals: __('أفراد'), mixed: __('مختلط')};
            let mapFloor = null, mapKind = '', mapType = '';
            // طريقة الجلوس (TAS-3703): الطرق المفعّلة، والحرة يكتب الكاشير رقمها، والمنظمة وحداتها في المخطط
            const SEAT = Object.fromEntries((CFG.seating || []).map(x => [x.key, x]));
            const freeSeat = (type, label) => ({id: null, free: true, seat_type: type, seat_label: label, name: /^[\p{N}A-Za-z#\-\s]{1,8}$/u.test(label) ? `${SEAT[type]?.unit || ''} ${label}`.trim() : label});
            // منطقة الجلوس بلا ترقيم (TAS-3937): لا تُشغل بطلب، وكل طلب عليها بوصف مكانه («الجلسات الخارجية · قرب النافذة»)
            const areaSeat = (t, label) => ({...t, seat_label: label || null, name: label ? `${t.name} · ${label}` : t.name});
            let mapArea = null;
            const seatOf = o => { const t = o.table_id && data.tables.find(x => x.id === o.table_id); return o.table_id ? (t?.open ? areaSeat(t, o.seat_label) : t || {id: o.table_id, name: o.place}) : o.seat_label ? freeSeat(o.seat_type, o.seat_label) : null; };
            const needSeat = () => data.tables.length > 0 || (CFG.seating || []).some(x => x.mode === 'free');
            document.querySelectorAll('[data-rfree]').forEach(f => f.addEventListener('submit', e => {
                e.preventDefault();
                const v = f.elements.label.value.trim(); if (!v) return f.elements.label.focus();
                const taken = data.orders.find(o => o.service === 'dine_in' && !o.table_id && o.seat_type === f.dataset.rfree && (o.seat_label || '').toLowerCase() === v.toLowerCase() && o.id !== st.order?.id);
                if (taken) return open(taken); // الرقم عليه طلب مفتوح: يُفتح لتضيف إليه
                st.service = 'dine_in'; st.table = freeSeat(f.dataset.rfree, v); f.reset(); paint(); $('rTablesDlg').close();
                if (st.order) flash(__('نُقل الطلب إلى «:t». اضغط «إرسال للمطبخ» ليُحفظ النقل.').replace(':t', st.table.name));
                focusScan();
            }));
            // «طلب جديد هنا» في المنطقة بلا ترقيم: الوصف اختياري
            $('rTablesDlg').addEventListener('submit', e => {
                const f = e.target.closest('[data-rarea]'); if (!f) return;
                e.preventDefault();
                const t = data.tables.find(x => x.id === +f.dataset.rarea); if (!t) return;
                st.service = 'dine_in'; st.table = areaSeat(t, f.elements.label.value.trim()); mapArea = null; paint(); $('rTablesDlg').close();
                if (st.order) flash(__('نُقل الطلب إلى «:t». اضغط «إرسال للمطبخ» ليُحفظ النقل.').replace(':t', st.table.name));
                focusScan();
            });
            function areaPanel(t, byId) {
                const list = (t.orders || []).map(id => byId[id]).filter(Boolean);
                return `<div class="col-span-full rounded-xl border border-slate-900 p-3 dark:border-white" data-rarea-panel="${t.id}">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2"><b>${esc(t.name)}</b><span class="text-xs text-slate-500">${__('منطقة بلا ترقيم: لكل طلب وصف مكانه')}</span></div>
                    ${list.length ? `<div class="mb-3 grid gap-2 sm:grid-cols-2">${list.map(o => `<button type="button" data-ro="${o.id}" class="flex items-center justify-between gap-3 rounded-lg border border-slate-200 p-2 text-start hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 ${st.order?.id === o.id ? 'ring-2 ring-slate-900 dark:ring-white' : ''}"><span class="min-w-0"><span class="block truncate font-semibold">#${o.number} · ${esc(o.seat_label || __('بلا وصف'))}</span><span class="block text-xs text-slate-500">${o.items.length} ${__('صنف')} · ${ago(o.minutes)}${o.waiting ? ' · ' + __('لم يُرسل') : ''}</span></span><b class="shrink-0 tabular-nums">${money(o.total)}</b></button>`).join('')}</div>` : `<p class="mb-3 text-sm text-slate-500">${__('لا طلبات مفتوحة في هذه المنطقة.')}</p>`}
                    <form data-rarea="${t.id}" class="flex flex-wrap items-end gap-2"><label class="min-w-0 flex-1"><span class="label">${__('وصف المكان (اختياري)')}</span><input name="label" class="input" maxlength="50" placeholder="${esc(__('اسم الزبون، أو «قرب النافذة»، أو رقم بطاقة الطلب'))}"></label><button class="btn btn-primary">${__('طلب جديد هنا')}</button></form></div>`;
            }
            function paintMap(byId, asked) {
                const floors = [...new Map(data.tables.map(t => [t.floor_id, t.floor])).entries()];
                if (!floors.some(([id]) => id === mapFloor)) mapFloor = (st.table && floors.some(([id]) => id === st.table.floor_id) ? st.table.floor_id : floors[0]?.[0]) ?? null;
                const kinds = [...new Set(data.tables.map(t => t.kind))].filter(k => k !== 'mixed');
                if (!kinds.includes(mapKind)) mapKind = '';
                const chip = (on, attr, label, n) => `<button type="button" ${attr} aria-pressed="${on}" class="rounded-full border px-3 py-1 text-sm ${on ? 'border-slate-900 bg-slate-900 font-semibold text-white dark:border-white dark:bg-white dark:text-slate-900' : 'border-slate-300 hover:border-slate-500 dark:border-slate-600'}">${esc(label)}${n !== undefined ? ` <span class="tabular-nums opacity-70">${n}</span>` : ''}</button>`;
                const free = f => data.tables.filter(t => t.floor_id === f && !t.order_id).length;
                $('rFloorBar').innerHTML = (floors.length > 1 ? `<div class="flex flex-wrap gap-1.5" role="tablist" aria-label="${esc(__('الطوابق'))}">${floors.map(([id, name]) => chip(id === mapFloor, `data-rfloor="${id}" role="tab"`, name || __('بدون طابق'), free(id))).join('')}</div>` : '')
                    + (kinds.length ? `<div class="ms-auto flex flex-wrap items-center gap-1.5"><span class="text-xs text-slate-500">${__('النوع')}</span>${chip(!mapKind, 'data-rkind=""', __('الكل'))}${kinds.map(k => chip(mapKind === k, `data-rkind="${k}"`, KINDS[k])).join('')}</div>` : '');
                $('rFloorBar').classList.toggle('hidden', floors.length < 2 && !kinds.length);
                const types = [...new Set(data.tables.map(t => t.unit_type || 'table'))];
                if (!types.includes(mapType)) mapType = '';
                if (types.length > 1) $('rFloorBar').insertAdjacentHTML('afterbegin', `<div class="flex w-full flex-wrap gap-1.5" aria-label="${esc(__('طريقة الجلوس'))}">${chip(!mapType, 'data-rtype=""', __('الكل'))}${types.map(k => chip(mapType === k, `data-rtype="${k}"`, SEAT[k]?.label || k, data.tables.filter(t => (t.unit_type || 'table') === k && !t.order_id).length)).join('')}</div>`), $('rFloorBar').classList.remove('hidden');
                const list = data.tables.filter(t => t.floor_id === mapFloor && (!mapType || (t.unit_type || 'table') === mapType) && (!mapKind || t.kind === mapKind || t.kind === 'mixed'));
                const sections = [...new Map(list.map(t => [t.section_id, {name: t.section, kind: t.section_kind, list: []}])).entries()];
                const bySec = Object.fromEntries(sections);
                list.forEach(t => bySec[t.section_id].list.push(t));
                const cap = t => t.min_seats && t.min_seats < t.seats ? `${t.min_seats}–${t.seats}` : `${t.seats}`;
                $('rTables').innerHTML = !data.tables.length && !(CFG.seating || []).some(x => x.mode === 'list') ? ''
                    : !data.tables.length
                    ? `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${__('لا توجد طاولات في هذا الفرع.')} ${CFG.tables ? `<a class="font-semibold underline" href="${CFG.tables}">${__('أضف الطاولات')}</a>` : ''}</p>`
                    : !list.length ? `<p class="rounded-xl border border-dashed border-slate-200 p-6 text-center text-sm text-slate-500 dark:border-slate-700">${__('لا توجد طاولات من هذا النوع في هذا الطابق.')}</p>`
                    : sections.map(([, s]) => `
                    <h4 class="mb-2 mt-4 flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-500 first:mt-0">${esc(s.name || '')} <span class="badge">${KINDS[s.kind]}</span> <span class="text-xs font-normal tabular-nums">${__(':n متاحة من :m').replace(':n', s.list.filter(t => !t.order_id).length).replace(':m', s.list.length)}</span></h4>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-6">${s.list.map(t => {
                        if (t.open) { // المنطقة بلا ترقيم: عدد طلباتها، والضغط يفتح لوحتها تحت المجموعة
                            const n = (t.orders || []).length, on = mapArea === t.id;
                            return `<button type="button" data-rt="${t.id}" aria-expanded="${on}" class="flex min-h-20 flex-col items-start justify-between gap-1 rounded-xl border border-dashed p-2.5 text-start ${on || st.table?.id === t.id ? 'border-slate-900 ring-2 ring-offset-2 ring-slate-900 dark:border-white dark:ring-white dark:ring-offset-slate-900' : 'border-slate-400 hover:border-slate-600 dark:border-slate-500'}">
                                <span class="flex w-full items-start gap-1"><span class="min-w-0 flex-1 break-words font-bold leading-snug">${asked[t.id] ? '● ' : ''}${esc(t.name)}</span>${t.seats ? `<span class="shrink-0 text-xs tabular-nums text-slate-500" title="${esc(__('السعة'))}" dir="ltr">${t.seats}</span>` : ''}</span>
                                <span class="text-xs text-slate-500">${__('بلا ترقيم')}</span><span class="text-xs font-semibold">${n ? (n === 1 ? __('طلب مفتوح') : n === 2 ? __('طلبان مفتوحان') : (n <= 10 ? __(':n طلبات مفتوحة') : __(':n طلبًا مفتوحًا')).replace(':n', n)) : __('متاحة')}</span></button>`;
                        }
                        const o = t.order_id ? byId[t.order_id] : null, mine = st.table?.id === t.id;
                        const off = !o && st.guests && (st.guests > t.seats || st.guests < (t.min_seats || 1));
                        return `<button type="button" data-rt="${t.id}" class="flex min-h-20 flex-col items-start justify-between gap-1 rounded-xl border p-2.5 text-start ${o ? 'border-brand-600 bg-brand-600 text-on-brand' : 'border-slate-300 hover:border-slate-500 dark:border-slate-600'} ${off ? 'opacity-50' : ''} ${mine ? 'ring-2 ring-offset-2 ring-slate-900 dark:ring-white dark:ring-offset-slate-900' : ''}" ${off ? `title="${esc(__('لا تناسب عدد الأشخاص'))}"` : ''}>
                            <span class="flex w-full items-center gap-1"><span class="min-w-0 flex-1 truncate font-bold">${asked[t.id] ? '● ' : ''}${esc(t.name)}</span><span class="shrink-0 text-xs tabular-nums ${o ? 'opacity-90' : 'text-slate-500'}" title="${esc(__('السعة'))}"><svg class="me-0.5 inline size-3.5 align-[-2px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg><span dir="ltr">${cap(t)}</span></span></span>
                            ${o ? `<span class="text-xs tabular-nums opacity-90">#${o.number} · ${money(o.total)}${o.prepaid ? ' · ' + __('مدفوع — بانتظار التسليم') : ''}${o.scheduled ? ' · ' + __('مجدول: :t').replace(':t', o.scheduled) : o.held ? ' · ' + __('غير مدفوع') : ''}${o.waiting ? ' · ' + __('لم يُرسل') : ''}</span><span class="text-xs opacity-80">${ago(o.minutes)}</span>`
                                : `<span class="flex flex-wrap items-center gap-1 text-xs text-slate-500">${types.length > 1 && t.unit && !t.name.includes(t.unit) ? `<span class="badge !px-1.5 !py-0" data-unit>${esc(t.unit)}</span>` : ''}${t.kind !== s.kind ? `<span class="badge !px-1.5 !py-0">${KINDS[t.kind]}</span>` : ''}${__('متاحة')}</span>`}
                        </button>`;
                    }).join('')}${s.list.some(t => t.open && t.id === mapArea) ? areaPanel(s.list.find(t => t.id === mapArea), byId) : ''}</div>`).join('');
            }
            function paintTables() {
                paintReqs();
                const asked = Object.fromEntries((data.requests || []).map(x => [x.table_id, true]));
                const byId = Object.fromEntries(data.orders.map(o => [o.id, o]));
                if ($('rTables')) paintMap(byId, asked);
                // المحلي بلا طاولة من القائمة (جلسة أو غرفة بالإدخال الحر، TAS-3703) في قسمه باسم مكانه، والسفري والتوصيل وحدهما
                const seats = $('rSeats') ? data.orders.filter(o => o.service === 'dine_in' && !o.table_id) : [];
                const others = data.orders.filter(o => o.service !== 'dine_in' || (!o.table_id && !$('rSeats')));
                const place = o => o.service === 'dine_in' && !o.table_id ? (seatOf(o)?.name || o.place || o.service_label) : o.service_label;
                if ($('rSeats')) { $('rSeatsWrap').classList.toggle('hidden', !seats.length); $('rSeats').innerHTML = seats.map(orderRow).join(''); }
                $('rOthers').innerHTML = others.length ? others.map(orderRow).join('')
                    : `<p class="text-sm text-slate-500 sm:col-span-2">${__('لا توجد طلبات سفري أو توصيل مفتوحة.')}</p>`;
                function orderRow(o) { return o.prepaid ? prepaidRow(o) : (o.menu_change ? `<div class="flex flex-col gap-2">` : '') + `<button type="button" data-ro="${o.id}" class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 p-3 text-start hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800 ${st.order?.id === o.id ? 'ring-2 ring-slate-900 dark:ring-white' : ''}">
                        <span class="min-w-0"><span class="block font-semibold">#${o.number} · ${esc(place(o))}${o.scheduled ? ` <span class="badge badge-warn">${esc(__('مجدول: :t').replace(':t', o.scheduled))}</span>` : o.held ? ` <span class="badge">${__('بانتظار الدفع')}</span>` : ''}${o.waiting ? ` <span class="badge badge-warn">${__('بانتظار الإرسال')}</span>` : ''}</span><span class="block truncate text-xs text-slate-500">${esc([o.delivery?.name || o.party || (o.delivery?.phone ? '' : __('بدون عميل')), o.delivery?.phone].filter(Boolean).join(' · '))} · ${o.items.length} ${__('صنف')} · ${ago(o.minutes)}</span></span>
                        <b class="shrink-0 tabular-nums">${money(o.total)}</b></button>` + (o.menu_change ? changeStrip(o) + '</div>' : ''); }
            }
            // مدفوع من المنيو بانتظار التسليم (TAS-3398): لا يُفتح في السلة، والتسليم يصدر فاتورته بالدفعة الإلكترونية
            function prepaidRow(o) {
                return `<div class="flex flex-col gap-2 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                    <div class="flex items-center justify-between gap-3"><span class="min-w-0"><span class="block font-semibold">#${o.number} · ${esc(o.service_label)} <span class="badge badge-good">${esc(__('مدفوع — بانتظار التسليم'))}</span>${o.scheduled ? ` <span class="badge badge-warn">${esc(__('مجدول: :t').replace(':t', o.scheduled))}</span>` : ''}</span><span class="block truncate text-xs text-slate-500" title="${esc(o.prepaid)}">${esc([o.delivery?.name || o.party, o.delivery?.phone].filter(Boolean).join(' · '))} · ${o.items.length} ${__('صنف')} · ${ago(o.minutes)}</span></span>
                    <b class="shrink-0 tabular-nums">${money(o.total)}</b></div>
                    <div class="flex gap-2"><button type="button" data-rdeliver="${o.id}" class="btn btn-primary flex-1 !py-1.5 text-sm" ${o.scheduled ? 'disabled' : ''}>${__('تسليم وإصدار الفاتورة')}</button><button type="button" data-rrefund="${o.id}" class="btn btn-ghost !py-1.5 text-sm">${__('إلغاء واسترداد')}</button></div>${o.menu_change ? changeStrip(o) : ''}</div>`;
            }
            // تعديل المجدول من المنيو (TAS-3403): «اقتراح تعديل»، أو عرض التاجر بانتظار العميل، أو طلب العميل بقبول ورفض
            function changeStrip(o) {
                const c = o.menu_change, x = c.open;
                if (!x) return `<button type="button" data-chg-new="${o.id}" class="btn btn-ghost !py-1.5 text-sm">${__('اقتراح تعديل')}</button>`;
                // بعد قبول تعديل فيه زيادة على طلب مدفوع: ينتظر دفع العميل للفرق حتى المهلة، فلا قبول ولا رفض مرة أخرى
                const mine = x.by === 'merchant', paying = x.status === 'awaiting_payment';
                const until = new Date(x.expires_at).toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'});
                return `<div class="rounded-lg border border-slate-900 p-2 text-sm dark:border-white" data-chg="${o.id}" data-chg-status="${esc(x.status)}">
                    <div class="flex items-center justify-between gap-2"><b>${paying ? __('بانتظار دفع العميل للفرق حتى :t').replace(':t', until) : mine ? __('اقتراحك بانتظار موافقة العميل') : __('طلب تعديل من العميل')}</b>
                    <span class="badge tabular-nums">${x.diff > 0 ? '+' : ''}${money(x.diff)}</span></div>
                    <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">${esc(x.summary)}${x.reason ? ' — ' + esc(x.reason) : ''}</p>
                    <div class="mt-2 flex gap-2">${paying && !mine ? '' : mine ? `<button type="button" data-chg-act="cancel" class="btn btn-ghost !py-1 text-sm">${__('سحب الاقتراح')}</button>`
                        : `<button type="button" data-chg-act="accept" class="btn btn-primary flex-1 !py-1 text-sm">${__('قبول التعديل')}</button><button type="button" data-chg-act="reject" class="btn btn-ghost !py-1 text-sm">${__('رفض')}</button>`}</div></div>`;
            }
            async function changeAct(o, act) {
                if (act === 'reject' && !confirm(__('رفض طلب العميل؟ يبقى الطلب الأصلي كما هو.'))) return;
                if (act === 'cancel' && !confirm(__('سحب اقتراح التعديل؟ يبقى الطلب الأصلي كما هو.'))) return;
                try {
                    const r = await post(o.menu_change.decide_url.replace('ACTION', act), {register});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    window.toast?.(act === 'accept' ? __('قُبل تعديل العميل على الطلب رقم :n.').replace(':n', o.number) : act === 'reject' ? __('رُفض طلب التعديل، ويبقى الطلب الأصلي.') : __('سُحب اقتراح التعديل.'), 'success');
                    refresh();
                } catch (e) { window.toast?.(e.message, 'error'); }
            }
            const chg = {o: null, lines: [], products: [], from: 0};
            function chgPaint() {
                $('rChgItems').innerHTML = chg.lines.map((l, i) => `<li class="flex items-center gap-3 px-3 py-2 ${l.quantity ? '' : 'opacity-50'}"><span class="min-w-0 flex-1 truncate">${esc(l.name)}${l.mods ? `<span class="block truncate text-xs text-slate-500">${esc(l.mods)}</span>` : ''}</span>
                    <span class="inline-flex items-center rounded-full border border-slate-300 dark:border-slate-700"><button type="button" class="size-8" data-cq="${i}" data-d="-1" aria-label="${__('إنقاص')}">−</button><b class="w-8 text-center tabular-nums">${l.quantity}</b><button type="button" class="size-8" data-cq="${i}" data-d="1" aria-label="${__('زيادة')}">+</button></span></li>`).join('');
                const to = chg.lines.reduce((t, l) => t + l.unit * l.quantity, 0) + chg.fee;
                $('rChgFrom').textContent = money(chg.from); $('rChgTo').textContent = money(to);
            }
            async function changeNew(o) {
                try {
                    const r = await fetch(o.menu_change.form_url + '?register=' + register, {headers: {Accept: 'application/json'}});
                    const d = await r.json();
                    if (!r.ok) throw new Error(errText(d));
                    if (d.blocker) throw new Error(d.blocker);
                    chg.o = o; chg.from = d.current.total; chg.fee = d.current.fee || 0; chg.products = d.products;
                    chg.lines = d.current.items.map(i => ({product_id: i.product_id, name: i.name, mods: i.mods || '', modifiers: i.modifiers || [], note: i.note || null, quantity: +i.quantity, unit: i.total / Math.max(0.001, +i.quantity)}));
                    $('rChgTitle').textContent = __('اقتراح تعديل على الطلب رقم :n').replace(':n', o.number);
                    $('rChgAdd').innerHTML = d.products.map(p => `<option value="${p.id}">${esc(p.name)} — ${money(p.price)}</option>`).join('');
                    const at = d.current.at, slots = d.slots.flatMap(g => g.slots.map(s => ({at: s.at, label: g.label + ' ' + s.time})));
                    if (!slots.some(s => s.at === at)) slots.unshift({at, label: d.current.time || at});
                    $('rChgAt').innerHTML = slots.map(s => `<option value="${s.at}" ${s.at === at ? 'selected' : ''}>${esc(s.label)}</option>`).join('');
                    $('rChgNotes').value = d.current.notes || ''; $('rChgReason').value = '';
                    chgPaint(); $('rChgDlg').showModal();
                } catch (e) { window.toast?.(e.message, 'error'); }
            }
            $('rChgItems').addEventListener('click', e => {
                const b = e.target.closest('[data-cq]'); if (!b) return;
                const l = chg.lines[+b.dataset.cq]; l.quantity = Math.max(0, Math.min(500, l.quantity + +b.dataset.d)); chgPaint();
            });
            $('rChgAddBtn').addEventListener('click', () => {
                const p = chg.products.find(x => x.id === +$('rChgAdd').value); if (!p) return;
                const l = chg.lines.find(x => x.product_id === p.id && !x.modifiers.length);
                l ? l.quantity++ : chg.lines.push({product_id: p.id, name: p.name, mods: '', modifiers: [], note: null, quantity: 1, unit: p.price});
                chgPaint();
            });
            $('rChgForm').addEventListener('submit', async e => {
                e.preventDefault();
                const items = chg.lines.filter(l => l.quantity > 0).map(l => ({product_id: l.product_id, quantity: l.quantity, modifiers: l.modifiers, note: l.note}));
                if (!items.length) return window.toast?.(__('أبقِ صنفًا واحدًا على الأقل، أو ألغِ الطلب.'), 'warning');
                try {
                    const r = await post(chg.o.menu_change.propose_url, {register, items, at: $('rChgAt').value, notes: $('rChgNotes').value, reason: $('rChgReason').value});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    $('rChgDlg').close();
                    window.toast?.(__('أُرسل اقتراح التعديل إلى العميل، ويبقى الطلب الأصلي حتى يرد.'), 'success');
                    refresh();
                } catch (e2) { window.toast?.(e2.message, 'error'); }
            });
            async function deliver(o) {
                if (!confirm(__('تسليم الطلب رقم :n؟ تصدر فاتورته الآن بالدفعة الإلكترونية.').replace(':n', o.number))) return;
                try {
                    const r = await post(o.deliver_url, {register, revision: o.revision});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    window.toast?.(__('سُلّم الطلب رقم :n وصدرت الفاتورة :i.').replace(':n', o.number).replace(':i', d.invoice.number), 'success');
                    refresh();
                } catch (e) { window.toast?.(e.message, 'error'); }
            }
            async function refundOrder(o) {
                if (!confirm(__('إلغاء الطلب رقم :n؟ يُرد المبلغ إلى وسيلة دفع الزبون بلا فاتورة، ويُبلَّغ المطبخ.').replace(':n', o.number))) return;
                try {
                    const r = await post(o.cancel_url, {revision: o.revision});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    printAll(d.ticket_urls || [d.ticket_url], d.kitchen_print); printLabels(d);
                    window.toast?.(__('أُلغي الطلب رقم :n، ويُرد المبلغ إلى الزبون.').replace(':n', o.number), 'success');
                    refresh();
                } catch (e) { window.toast?.(e.message, 'error'); }
            }
            async function tables(reload = false, hint = '') {
                $('rHint').textContent = hint; $('rHint').classList.toggle('hidden', !hint);
                if (!$('rTablesDlg').open) $('rTablesDlg').showModal();
                paintTables();
                refresh();
            }
            $('rTablesDlg').addEventListener('click', e => {
                const ok = e.target.closest('[data-rq-ok]'), no = e.target.closest('[data-rq-no]');
                if (ok || no) return handleReq(+(ok || no).dataset[ok ? 'rqOk' : 'rqNo'], !!ok);
                const cn = e.target.closest('[data-chg-new]'), ca = e.target.closest('[data-chg-act]');
                if (cn) { const o = data.orders.find(x => x.id === +cn.dataset.chgNew); return o && changeNew(o); }
                if (ca) { const o = data.orders.find(x => x.id === +ca.closest('[data-chg]').dataset.chg); return o && changeAct(o, ca.dataset.chgAct); }
                const dv = e.target.closest('[data-rdeliver]'), rf = e.target.closest('[data-rrefund]');
                if (dv || rf) { const o = data.orders.find(x => x.id === +(dv || rf).dataset[dv ? 'rdeliver' : 'rrefund']); return o && (dv ? deliver(o) : refundOrder(o)); }
                const fl = e.target.closest('[data-rfloor]'), kd = e.target.closest('[data-rkind]'), ty = e.target.closest('[data-rtype]');
                if (ty) { mapType = ty.dataset.rtype; return paintTables(); }
                if (fl || kd) { fl ? mapFloor = +fl.dataset.rfloor || null : mapKind = kd.dataset.rkind; return paintTables(); }
                const t = e.target.closest('[data-rt]'), o = e.target.closest('[data-ro]');
                if (t) {
                    const table = data.tables.find(x => x.id === +t.dataset.rt), order = table?.order_id && data.orders.find(x => x.id === table.order_id);
                    if (table?.open) { mapArea = mapArea === table.id ? null : table.id; paintTables(); return document.querySelector(`[data-rarea="${table.id}"] input`)?.focus(); }
                    if (order) return order.prepaid ? deliver(order) : open(order);
                    st.service = 'dine_in'; st.table = table; paint(); $('rTablesDlg').close();
                    if (st.order) flash(__('نُقل الطلب إلى «:t». اضغط «إرسال للمطبخ» ليُحفظ النقل.').replace(':t', table.name));
                    focusScan();
                }
                if (o) open(data.orders.find(x => x.id === +o.dataset.ro));
            });

            // فتح طلب مفتوح في السلة: الفاتورة الحالية (إن كان فيها ما لم يُرسل) تُعلَّق على الجهاز أولًا
            function open(o) {
                if (!o) return;
                splitOff();
                if (st.order?.id === o.id) { $('rTablesDlg').close(); return; }
                if (cart.length && (st.order ? dirty() : true)) {
                    if (!confirm(__('في الفاتورة الحالية أصناف لم تُرسل إلى المطبخ. تُعلَّق على هذا الجهاز وتفتح الطلب رقم :n؟').replace(':n', o.number))) return;
                    park(true);
                }
                clear();
                const lost = [];
                cart = o.items.map(i => {
                    const p = products.find(x => x.id === i.product_id);
                    if (!p) { lost.push(i.name); return null; }
                    const u = i.unit_id ? p.units.find(x => x.id === i.unit_id) : null, base = u?.price ?? p.price, manual = i.price !== undefined && i.price !== null;
                    const mods = p.mods?.length ? (i.modifiers || []).flatMap(m => Array.from({length: m.qty || 1}, () => ({id: m.id, name: m.name, price: Math.round(+m.price / (m.qty || 1) * 100) / 100}))) : null, mx = modsExtra(mods);
                    return {id: p.id, name: p.name, unit_id: u?.id ?? null, unit: u?.name ?? p.unit, factor: u?.factor ?? 1, price: manual ? +i.price : base + mx, base, fixed: manual, manual, qty: +i.quantity, discount: +i.discount || 0, vat: p.vat, warranty: p.warranty, serial: '', kn: i.note || undefined, mods, mx, free: i.free?.length ? i.free.map(f => ({id: f.id, name: f.name, unit: f.unit, qty: +f.qty})) : undefined};
                }).filter(Boolean);
                st = {service: o.service, table: o.service === 'dine_in' ? seatOf(o) : null, guests: o.guests, delivery: o.delivery || null, order: o};
                opening = true; $('party').value = o.party_id || ''; $('party').dispatchEvent(new Event('change')); opening = false;
                $('note').value = o.notes || '';
                render(); paint(); $('rTablesDlg').close(); focusScan();
                if (lost.length) flash(__('أصناف لم تعد متاحة للبيع: ') + lost.join(__('، ')));
            }

            const seatBody = () => st.service === 'dine_in' && st.table?.free ? {seat_type: st.table.seat_type, seat_label: st.table.seat_label} : st.service === 'dine_in' && st.table?.open ? {seat_label: st.table.seat_label || null} : {};
            // مسح رمز QR الوحدة في خانة البحث يختارها للطلب (TAS-3703)، والمشغولة يُفتح طلبها
            function scanSeat(v) {
                const m = /\/t\/([A-Za-z0-9]{32})(?:[/?#]|$)/.exec(v || ''); if (!m) return false;
                const t = data.tables.find(x => x.qr === m[1]);
                if (!t) { flash(__('رمز الطاولة لا يخص هذا الفرع أو أُوقف.')); return true; }
                if (t.open) { mapArea = t.id; tables(); return true; } // رمز المنطقة: لوحتها بطلباتها و«طلب جديد هنا»
                const order = t.order_id && data.orders.find(x => x.id === t.order_id);
                if (order) { order.prepaid ? deliver(order) : open(order); return true; }
                st.service = 'dine_in'; st.table = t; paint();
                if (st.order) flash(__('نُقل الطلب إلى «:t». اضغط «إرسال للمطبخ» ليُحفظ النقل.').replace(':t', t.name));
                return true;
            }

            // إرسال للمطبخ: يحفظ الطلب (جديدًا أو تعديلًا) ويرسل الفرق، ثم تفرغ الشاشة للطلب التالي
            let sending = false;
            async function send() {
                if (sending) return;
                if (split) return flash(__('ألغِ التقسيم أولًا لتعديل الطلب أو إرساله.'));
                if (!cart.length) return flash(__('أضف أصنافًا للطلب أولًا.'));
                if (st.service === 'dine_in' && !st.table && needSeat()) return tables(false, CFG.pickHint);
                const same = st.order && st.service === st.order.service && (st.table?.id || null) === (st.order.table_id || null) && (st.table?.seat_label || null) === (st.order.seat_label || null) && (st.guests || null) === (st.order.guests || null) && JSON.stringify(st.delivery || null) === JSON.stringify(st.order.delivery || null);
                if (same && !dirty()) return flash(st.order.held ? __('لا جديد للحفظ. الطلب يصل المطبخ بعد الدفع.') : __('لا جديد للإرسال: كل أصناف الطلب في المطبخ.'));
                sending = true; $('rSend').disabled = true;
                const body = {cash_register_id: register, service: st.service, table_id: st.table?.id || null, ...seatBody(), guests: st.guests, delivery: CONTACT.includes(st.service) ? (st.delivery || {}) : undefined, party_id: $('party').value || null, notes: $('note').value.trim() || null, total: totals().total, revision: st.order?.revision ?? null, items: lines()};
                try {
                    let r;
                    try { r = await fetch(st.order ? st.order.update_url : CFG.store, {method: st.order ? 'PUT' : 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body)}); } catch { throw new Error(__('لا يوجد اتصال بالخادم. الطلب لم يُرسل — أعد المحاولة.')); }
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    printAll(d.ticket_urls || [d.ticket_url], d.kitchen_print); printLabels(d);
                    const o = d.order;
                    clear(); renderHits();
                    flash(o.held ? __('حُفظ الطلب رقم :n (:p). يصل المطبخ بعد الدفع.').replace(':n', o.number).replace(':p', o.place) : __('أُرسل الطلب رقم :n (:p) إلى المطبخ.').replace(':n', o.number).replace(':p', o.place));
                    refresh();
                } catch (e) { flash(e.message); } finally { sending = false; paint(); }
            }
            async function cancel() {
                const o = st.order; if (!o) return;
                if (!confirm(__('إلغاء الطلب رقم :n؟ يُبلَّغ المطبخ بإلغاء ما وصله، وتفرغ الطاولة.').replace(':n', o.number))) return;
                try {
                    const r = await post(o.cancel_url, {revision: o.revision});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    printAll(d.ticket_urls || [d.ticket_url], d.kitchen_print); printLabels(d);
                    clear(); renderHits(); flash(__('أُلغي الطلب رقم :n.').replace(':n', o.number)); refresh();
                } catch (e) { flash(e.message); }
            }

            // ===== سطر الصنف (TAS-2988): الكمية × الاسم والسعر وقائمة ⋮ في سطر مضغوط، فتتسع اللوحة لعشرة أصناف وأكثر =====
            // تحت الاسم: الإضافات، وعلامة الملاحظة (معكوسة اللون لتلفت النظر)، وما وصل منه إلى المطبخ، والخصم والعرض والنقص
            const fqty = x => (+x).toLocaleString('en', {maximumFractionDigits: 3});
            const ICO = {
                note: '<svg viewBox="0 0 20 20" fill="currentColor" class="size-3 shrink-0" aria-hidden="true"><path d="M13.6 2.6a2 2 0 0 1 2.8 2.8l-8.7 8.7-3.6.9.9-3.6 8.6-8.8ZM3 16.5h14v1.5H3z"/></svg>',
                more: '<svg viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true"><circle cx="10" cy="4" r="1.6"/><circle cx="10" cy="10" r="1.6"/><circle cx="10" cy="16" r="1.6"/></svg>',
            };
            const canDisc = l => DISC.line && !l.locked && !nodOf(l); // خصم السطر يخفيه التاجر من سياسات البيع (TAS-3702)
            const hasMods = l => !!products.find(p => p.id === l.id)?.mods?.length;
            // الوحدة (TAS-4024): الصنف الذي له وحدات يُباع بأي منها، إلا سطرًا وصل إلى المطبخ أو ثُبّت سعره من أمر أو هدية
            const hasUnits = l => !!products.find(p => p.id === l.id)?.units?.length;
            const unitLocked = l => !!(l.track || l.locked || l.gr || l.dfee || l.so || (sentOf()[keyOf(l)] || 0) > 0);
            const unitPrice = (l, uid) => { if (uid === (l.unit_id ?? null)) return +l.price; const p = products.find(x => x.id === l.id), u = p.units.find(x => x.id === uid); return r2((u?.price ?? p.price) + (l.mx || 0)); };
            function sentTag(l) {
                const s = sentOf()[keyOf(l)] || 0, q = +l.qty || 0;
                if (s > 0) return `<span class="badge !px-1.5 !py-0 !text-[10px] !leading-4" title="${__('وصل إلى المطبخ')}">${s >= q - 0.0005 ? __('✓ في المطبخ') : __('في المطبخ :s من :q').replace(':s', fqty(s)).replace(':q', fqty(q))}</span>`;
                return st.order ? `<span class="rounded border border-dashed border-slate-400 px-1.5 text-[10px] leading-4 text-slate-500 dark:border-slate-500 dark:text-slate-400">${__('لم يُرسل')}</span>` : '';
            }
            function row(l, i, on, short) {
                const q = +l.qty || 0, kn = (l.kn || '').trim(), d = +l.discount || 0, pr = promoFor(l), total = line(l, false).total;
                const tags = [sentTag(l),
                    d > 0 ? `<span class="tabular-nums font-semibold text-emerald-700 dark:text-emerald-400">${__('خصم')} −${money(d)}</span>` : '',
                    pr ? `<span class="font-semibold text-emerald-700 dark:text-emerald-400" title="${esc(pr.summary)}">🏷 ${esc(pr.name)}</span>` : '',
                    short ? `<span class="font-semibold text-rose-600">${__('المتوفر :x فقط').replace(':x', Math.max(0, short.stock) + ' ' + esc(short.unit))}</span>` : ''].filter(Boolean);
                return `<div role="listitem" data-row="${i}" class="flex items-start gap-1.5 border-b border-slate-100 py-1 ps-1 last:border-b-0 dark:border-slate-800 ${on ? 'pos-cur' : ''}">
                    <button type="button" data-rl="${i}" aria-haspopup="dialog" class="flex min-w-0 flex-1 items-start gap-2 rounded-md text-start focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-900 dark:focus-visible:outline-white">
                        <span dir="ltr" class="mt-px min-w-8 shrink-0 rounded-md border border-slate-300 px-1 text-center text-sm font-bold leading-5 tabular-nums dark:border-slate-600">${fqty(q)}×</span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-semibold leading-5" title="${esc(l.name)}">${esc(l.name)}${l.unit_id ? ` <span class="font-normal text-slate-500 dark:text-slate-400">· ${esc(l.unit)}</span>` : ''}</span>
                            ${l.mods?.length ? `<span class="block truncate text-[11px] leading-4 text-slate-500 dark:text-slate-400">+ ${esc(modsText(l.mods))}</span>` : ''}
                            ${freeTag(l, i, true)}
                            ${kn ? `<span class="mt-0.5 flex w-fit max-w-full items-center gap-1 rounded bg-slate-900 px-1.5 py-px text-[11px] font-semibold leading-4 text-white dark:bg-white dark:text-slate-900" title="${esc(kn)}">${ICO.note}<span class="sr-only">${__('ملاحظة للمطبخ:')}</span><span class="truncate">${esc(kn)}</span></span>` : ''}
                            ${tags.length ? `<span class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[11px] leading-4">${tags.join('')}</span>` : ''}
                        </span>
                    </button>
                    <span class="shrink-0 text-end text-sm font-semibold leading-5 tabular-nums">${money(total)}${d > 0 ? `<s class="block text-[11px] font-normal leading-4 text-slate-400">${money(line({...l, discount: 0}, false).total)}</s>` : ''}</span>
                    <button type="button" data-rm="${i}" aria-haspopup="menu" aria-label="${__('خيارات الصنف')}" title="${__('خيارات الصنف')}" class="-me-1 grid size-7 shrink-0 place-items-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white">${ICO.more}</button>
                </div>`;
            }
            function step(l, by) {
                if (!l || l.track) return;
                const before = snap(l);
                l.qty = Math.max(0, Math.round((+l.qty + by) * 1000) / 1000);
                if (!l.qty) cart.splice(cart.indexOf(l), 1);
                auditLine(l, before); render();
            }
            function drop(l) { const i = cart.indexOf(l); if (i < 0) return; const before = snap(l); cart.splice(i, 1); auditLine({...l, qty: 0}, before); render(); }

            // قائمة ⋮: عنصر واحد عائم (لا تقصّه حاوية التمرير)، مثل قائمة الخصم
            const lmenu = $('rLineMenu');
            function lineMenu(btn, l) {
                const it = (a, label, cls = '') => `<button type="button" role="menuitem" data-ra="${a}" class="flex w-full items-center gap-2 rounded-lg px-3 py-2 text-start text-sm hover:bg-slate-100 disabled:opacity-40 dark:hover:bg-slate-800 ${cls}">${label}</button>`;
                lmenu.innerHTML = (l.track ? '' : it('inc', __('+ زيادة الكمية')) + it('dec', __('− إنقاص الكمية')))
                    + (hasUnits(l) && !unitLocked(l) ? it('unit', __('الوحدة: :u').replace(':u', esc(l.unit))) : '')
                    + it('note', (l.kn || '').trim() ? __('تعديل ملاحظة المطبخ') : __('ملاحظة للمطبخ'))
                    + (hasMods(l) ? it('mods', __('الإضافات')) : '')
                    + (FREE ? it('free', __('إضافة مجانية')) : '')
                    + (canDisc(l) ? it('disc', +l.discount ? __('تعديل الخصم') : __('خصم')) : '')
                    + '<div class="my-1 border-t border-slate-200 dark:border-slate-700"></div>'
                    + it('del', __('حذف الصنف'), 'text-rose-600 hover:!bg-rose-50 dark:hover:!bg-rose-950/40');
                lmenu.hidden = false; lmenu.dataset.at = Date.now();
                const r = btn.getBoundingClientRect(), w = lmenu.offsetWidth, h = lmenu.offsetHeight;
                lmenu.style.top = (r.bottom + h + 8 > innerHeight ? Math.max(8, r.top - h - 4) : r.bottom + 4) + 'px';
                lmenu.style.left = Math.max(8, Math.min(innerWidth - w - 8, document.dir === 'rtl' ? r.left : r.right - w)) + 'px';
                lmenu.onclick = e => {
                    const a = e.target.closest('[data-ra]')?.dataset.ra; if (!a) return;
                    lmenu.hidden = true;
                    ({inc: () => step(l, 1), dec: () => step(l, -1), note: () => itemDlg(l, 'note'), unit: () => itemDlg(l, 'unit'), mods: () => editMods(cart.indexOf(l)), disc: () => lineDisc(l), free: () => freeDlg(cart.indexOf(l)), del: () => drop(l)})[a]();
                };
                lmenu.querySelector('button').focus();
            }
            document.addEventListener('click', e => { if (!lmenu.hidden && !lmenu.contains(e.target) && !e.target.closest('[data-rm]')) lmenu.hidden = true; });
            document.addEventListener('keydown', e => { if (e.key === 'Escape' && !lmenu.hidden) { lmenu.hidden = true; e.stopPropagation(); } }, true);
            addEventListener('scroll', e => { if (!lmenu.contains(e.target) && Date.now() - (+lmenu.dataset.at || 0) > 400) lmenu.hidden = true; }, true); // تمرير الزر إلى العرض عند النقر لا يغلقها

            // نافذة الصنف: الكمية والملاحظة تُحفظان معًا، والخصم والإضافات والحذف تحفظ ما كُتب ثم تنفّذ
            let item = null, iUnit = null; // iUnit: الوحدة المختارة في النافذة (null = الأساسية)
            const dlg = $('rItemDlg'), qIn = $('rItemQty'), nIn = $('rItemNote');
            function itemSum() {
                const q = Math.max(0, +String(qIn.value).replace(',', '.') || 0), pr = unitPrice(item, iUnit);
                $('rItemSum').textContent = money(line({...item, price: pr, qty: q, discount: item.dtype === 'pct' ? r2(q * pr * Math.min(100, item.dval) / 100) : Math.min(+item.discount || 0, q * pr)}, false).total);
                $('rItemMeta').textContent = [money(pr) + ' ' + __('للوحدة'), item.mods?.length ? '+ ' + modsText(item.mods) : ''].filter(Boolean).join(' · ');
                $('rItemUnits').querySelectorAll('[data-iu]').forEach(b => b.setAttribute('aria-checked', String((b.dataset.iu === '' ? null : +b.dataset.iu) === iUnit)));
            }
            function itemDlg(l, focus = 'qty') {
                item = l;
                $('rItemTitle').textContent = l.name;
                const p = products.find(x => x.id === l.id), lockU = unitLocked(l);
                iUnit = l.unit_id ?? null;
                $('rItemUnitRow').hidden = !hasUnits(l);
                $('rItemUnits').title = lockU ? __('لا تتغير وحدة صنف وصل إلى المطبخ أو ثُبّت سعره') : '';
                $('rItemUnits').innerHTML = hasUnits(l) ? [{id: null, name: p.unit}, ...p.units].map(u => `<button type="button" role="radio" data-iu="${u.id ?? ''}" ${lockU ? 'disabled' : ''} class="rounded-full border border-slate-300 px-3 py-1 text-sm hover:border-slate-500 disabled:opacity-50 aria-checked:border-slate-900 aria-checked:bg-slate-900 aria-checked:text-white dark:border-slate-600 dark:aria-checked:border-white dark:aria-checked:bg-white dark:aria-checked:text-slate-900">${esc(u.name)} <span class="tabular-nums opacity-75">${money(unitPrice(l, u.id))}</span></button>`).join('') : '';
                qIn.value = fqty(l.qty); qIn.readOnly = !!l.track;
                dlg.querySelectorAll('[data-iq]').forEach(b => { b.disabled = !!l.track; });
                nIn.value = l.kn || '';
                $('rItemSent').innerHTML = sentTag(l);
                const d = +l.discount || 0;
                $('rItemDisc').hidden = !canDisc(l);
                $('rItemDisc').innerHTML = d > 0 ? `${__('تعديل الخصم')} <span class="tabular-nums text-emerald-700 dark:text-emerald-400">−${money(d)}</span>` : __('+ خصم');
                $('rItemMods').hidden = !hasMods(l);
                itemSum();
                dlg.showModal();
                if (focus === 'unit') return $('rItemUnits').querySelector('[aria-checked="true"]')?.focus();
                (focus === 'note' ? nIn : qIn).focus(); (focus === 'note' ? nIn : qIn).select?.();
            }
            // يحفظ ما في النافذة على السطر: false لو الكمية غير صحيحة
            function itemSave() {
                const l = item; if (!l || cart.indexOf(l) < 0) return true;
                const n = Math.round(+String(qIn.value).replace(',', '.') * 1000) / 1000;
                if (!(n > 0)) { flash(__('الكمية غير صحيحة')); qIn.focus(); return false; }
                const before = snap(l);
                if (!l.track) l.qty = n;
                const kn = nIn.value.trim(); l.kn = kn || undefined;
                const uChanged = iUnit !== (l.unit_id ?? null) && !unitLocked(l);
                if (uChanged) {
                    const p = products.find(x => x.id === l.id), u = p.units.find(x => x.id === iUnit) ?? null;
                    Object.assign(l, {unit_id: u?.id ?? null, unit: u?.name ?? p.unit, factor: u?.factor ?? 1, price: unitPrice(l, iUnit), base: u?.price ?? p.price, manual: false});
                }
                auditLine(l, before);
                curLine = l;
                // سطر آخر بالوحدة نفسها والمفتاح نفسه يُدمج معه (كما في الإضافة من البحث)
                const twin = uChanged && cart.find(x => x !== l && keyOf(x) === keyOf(l) && x.base === l.base && !x.manual && !l.manual && !+x.discount && !+l.discount && !x.gr && !x.locked && !x.track && !l.track);
                if (twin && !unitLocked(twin)) { twin.qty = Math.round((+twin.qty + +l.qty) * 1000) / 1000; cart.splice(cart.indexOf(l), 1); curLine = twin; }
                return true;
            }
            const then = fn => () => { const l = item; if (!itemSave()) return; dlg.close(); render(); fn(l); };
            dlg.addEventListener('click', e => {
                const b = e.target.closest('[data-iq]'); if (b && !item.track) { qIn.value = fqty(Math.max(0.001, Math.round(((+qIn.value || 0) + +b.dataset.iq) * 1000) / 1000)); itemSum(); }
                const u = e.target.closest('[data-iu]'); if (u && !u.disabled) { iUnit = u.dataset.iu === '' ? null : +u.dataset.iu; itemSum(); }
                const c = e.target.closest('[data-chip]'); if (c) { const v = nIn.value.trim(); nIn.value = (v ? v + __('، ') : '') + c.dataset.chip; nIn.focus(); }
            });
            qIn.addEventListener('input', itemSum);
            $('rItemForm').addEventListener('submit', e => { e.preventDefault(); if (itemSave()) { dlg.close(); render(); } });
            $('rItemDisc').addEventListener('click', then(l => lineDisc(l)));
            $('rItemMods').addEventListener('click', then(l => editMods(cart.indexOf(l))));
            $('rItemDel').addEventListener('click', () => { const l = item; dlg.close(); drop(l); });
            dlg.addEventListener('close', () => { item = null; focusScan(); });

            $('cart').addEventListener('click', e => {
                const m = e.target.closest('[data-rm]'); if (m) return cart[+m.dataset.rm] && (lmenu.hidden || lmenu.dataset.for !== m.dataset.rm ? (lmenu.dataset.for = m.dataset.rm, lineMenu(m, cart[+m.dataset.rm])) : (lmenu.hidden = true));
                const r = e.target.closest('[data-rl]'); if (r && cart[+r.dataset.rl]) itemDlg(cart[+r.dataset.rl]);
            });

            // ===== تقسيم الحساب: الدفع لجزء من الطلب بفاتورة مستقلة، والخادم يطرحه من الطلب ويبقيه مفتوحًا =====
            let split = null, pick = {}, sm = 'items', reopen = null; // split = {full: السلة كاملة, mode, n}
            const SK = id => 'pos.rest.shares.' + id;
            const fq = x => (+x).toLocaleString('en', {maximumFractionDigits: 3});
            // الإضافة المجانية (TAS-3965) تُصرف مع الجزء الذي يأخذ السطر كاملًا، وإلا تبقى في الطلب حتى آخر دفعة
            const share = (l, x) => ({...l, qty: x, idisc: 0, discount: l.qty ? r2((+l.discount || 0) * x / l.qty) : 0, free: x >= l.qty - 0.0005 ? l.free : undefined});
            function splitLines() {
                if (sm === 'equal') {
                    const n = Math.max(1, Math.round(+$('rSplitN').value || 1));
                    return cart.map(l => share(l, n === 1 ? +l.qty : Math.round(l.qty / n * 1000) / 1000)).filter(l => l.qty > 0);
                }
                return cart.map((l, i) => pick[i] > 0 ? share(l, pick[i]) : null).filter(Boolean);
            }
            function splitPaint() {
                document.querySelectorAll('[data-sm]').forEach(b => b.setAttribute('aria-checked', b.dataset.sm === sm));
                $('rSplitItems').classList.toggle('hidden', sm !== 'items'); $('rSplitEqual').classList.toggle('hidden', sm !== 'equal');
                $('rSplitList').innerHTML = cart.map((l, i) => `<li class="flex items-center justify-between gap-3 py-2">
                        <span class="min-w-0"><span class="block truncate font-semibold">${esc(l.name)}${l.mods?.length ? ` <span class="text-xs font-normal text-slate-500">${esc(l.mods.map(m => m.name).join(__('، ')))}</span>` : ''}</span><span class="block text-xs tabular-nums text-slate-500">${__('في الطلب :q').replace(':q', fq(l.qty))} · ${money(line(l, false).total)}</span></span>
                        <span class="flex shrink-0 items-center gap-1"><button type="button" class="btn btn-ghost size-8 !p-0" data-sq="${i}" data-d="-1" aria-label="${__('إنقاص')}">−</button><b class="w-10 text-center tabular-nums">${fq(pick[i] || 0)}</b><button type="button" class="btn btn-ghost size-8 !p-0" data-sq="${i}" data-d="1" aria-label="${__('زيادة')}">+</button><button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-sq="${i}" data-d="all">${__('الكل')}</button></span>
                    </li>`).join('');
                const ls = splitLines();
                $('rSplitSum').innerHTML = sarHtml(ls.reduce((s, l) => s + line(l, false).total, 0));
                $('rSplitGo').disabled = !ls.length;
            }
            function splitOpen() {
                const o = st.order;
                if (!o || split) return;
                if (dirty()) return flash(__('أرسل تعديلات الطلب إلى المطبخ أولًا، ثم قسّم الحساب.'));
                pick = {}; sm = 'items';
                $('rSplitN').value = Math.max(1, +localStorage.getItem(SK(o.id)) || o.guests || 2);
                splitPaint(); $('rSplitDlg').showModal();
            }
            // «نفد»: الصنف معطّل في الشاشة حتى نهاية اليوم، والخادم يرفض طلبه من جديد
            function markOut() {
                const out = new Set(data.sold_out || []); let ch = false;
                products.forEach(p => { const o = out.has(p.id); if (!!p.out !== o) { p.out = o; ch = true; } });
                if (ch) { renderTiles(); renderHits(); }
                document.querySelectorAll('[data-out-count]').forEach(b => { b.textContent = out.size; b.classList.toggle('hidden', !out.size); });
                if ($('rOutDlg').open) paintOut();
            }
            const menu = () => products.filter(p => p.sku !== 'DELIVERY');
            function paintOut() {
                const q = fold($('rOutQ').value.trim()), list = menu().filter(p => !q || fold(p.name).includes(q)).sort((a, b) => (b.out ? 1 : 0) - (a.out ? 1 : 0) || a.name.localeCompare(b.name, 'ar')).slice(0, 80);
                $('rOutList').innerHTML = list.map(p => `<li class="flex items-center justify-between gap-3 py-2">
                        <span class="min-w-0"><span class="block truncate font-semibold">${esc(p.name)}</span>${p.category ? `<span class="block text-xs text-slate-500">${esc(p.category)}</span>` : ''}</span>
                        <button type="button" data-out="${p.id}" aria-pressed="${!!p.out}" class="btn shrink-0 !px-3 !py-1 text-xs ${p.out ? 'btn-primary' : 'btn-ghost'}">${p.out ? __('نفد — أعده متاحًا') : __('نفد')}</button></li>`).join('')
                    || `<li class="py-6 text-center text-sm text-slate-500">${__('لا توجد أصناف')}</li>`;
            }
            function outDlg() { $('rOutQ').value = ''; paintOut(); $('rOutDlg').showModal(); $('rOutQ').focus(); }
            $('rOutQ').addEventListener('input', paintOut);
            $('rOutList').addEventListener('click', async e => {
                const b = e.target.closest('[data-out]'); if (!b) return;
                const p = products.find(x => x.id === +b.dataset.out); b.disabled = true;
                try {
                    const r = await post(CFG.sold_out, {register, product_id: p.id, sold_out: !p.out});
                    const d = await r.json().catch(() => ({}));
                    if (!r.ok) throw new Error(errText(d));
                    data.sold_out = d.sold_out; markOut(); paintOut();
                } catch (err) { flash(err.message); b.disabled = false; }
            });

            // الحساب قبل الدفع: من آخر نسخة محفوظة، فما لم يُرسل يُرسل أولًا
            function bill() {
                const o = st.order; if (!o) return;
                if (dirty()) return flash(__('أرسل تعديلات الطلب إلى المطبخ أولًا، ثم اطبع الحساب.'));
                lfeenPrint('restaurant_bill', o.bill_url, {fallback: 'frame', title: __('فاتورة الطاولة :n').replace(':n', o.number)});
            }
            // قسيمة رمز بطاقة الطلب في المحفظة بدل البيجر (TAS-3936): للطلب الذي يُدفع عند الاستلام أو بعد الأكل
            function pager() {
                const o = st.order; if (!o?.pager_url) return;
                lfeenPrint('restaurant_bill', o.pager_url, {fallback: 'frame', title: __('رمز التنبيه للطلب رقم :n').replace(':n', o.number)});
            }
            // ملصقات الطلب (TAS-3948): ملصق لكل كوب وعلبة على طابعة الملصقات
            function labels() {
                const o = st.order; if (!o?.labels_url) return;
                if (dirty()) return flash(__('أرسل تعديلات الطلب إلى المطبخ أولًا، ثم اطبع الملصقات.'));
                lfeenPrint('label', o.labels_url, {fallback: 'frame', title: __('ملصقات الطلب :n').replace(':n', o.number)});
            }
            function splitOff() { if (!split) return; cart = split.full; split = null; render(); paint(); }
            document.querySelectorAll('[data-sm]').forEach(b => b.addEventListener('click', () => { sm = b.dataset.sm; splitPaint(); }));
            $('rSplitList').addEventListener('click', e => {
                const b = e.target.closest('[data-sq]'); if (!b) return;
                const i = +b.dataset.sq, q = +cart[i].qty, x = pick[i] || 0;
                pick[i] = b.dataset.d === 'all' ? (x >= q ? 0 : q) : Math.max(0, Math.min(q, Math.round((x + +b.dataset.d) * 1000) / 1000));
                splitPaint();
            });
            $('rSplitEqual').addEventListener('click', e => { const b = e.target.closest('[data-sn]'); if (!b) return; $('rSplitN').value = Math.max(1, Math.min(50, (+$('rSplitN').value || 1) + +b.dataset.sn)); splitPaint(); });
            $('rSplitN').addEventListener('input', splitPaint);
            $('rSplitForm').addEventListener('submit', e => {
                e.preventDefault();
                const ls = splitLines(), n = Math.max(1, Math.round(+$('rSplitN').value || 1));
                if (!ls.length) return;
                $('rSplitDlg').close();
                const whole = sm === 'equal' ? n === 1 : cart.every((l, i) => Math.abs((pick[i] || 0) - l.qty) < 0.0005);
                if (!whole) { split = {full: cart, mode: sm, n}; cart = ls; render(); paint(); }
                quickPay();
            });

            setInterval(() => { if (!document.hidden) refresh(); }, 20000);
            queueMicrotask(refresh);
            return {
                send, tables, cancel, row, bill, pager, labels, outDlg, split: splitOpen, splitOff, map: openMap, scanSeat,
                contact: () => custOn(), // حقل العميل ظاهر في اللوحة: لا سطر له في الملخص
                // الاستلام بلا جوال يرفضه الخادم: يُطلب العميل أو جواله قبل الدفع، لا «متابعة بلا عميل» ثم رفض
                needPhone: () => {
                    if (st.service !== 'pickup' || st.delivery?.phone || $('party').selectedOptions[0]?.dataset.phone) return false;
                    (custOn() && !$('party').value ? $('party-pk') : $('rDelPhone'))?.focus();
                    return true;
                },
                reset: () => { split = null; st = {service: st.service, table: null, guests: null, delivery: null, order: null}; paint(); },
                detach: () => { if (st.order && dirty() && !confirm(__('في الطلب أصناف لم تُرسل إلى المطبخ وستُحذف من الشاشة. متابعة؟'))) return; clear(); renderHits(); },
                payload: () => ({split: split ? true : undefined, order_id: st.order?.id || null, revision: st.order?.revision ?? null, service: st.service, table_id: st.service === 'dine_in' ? (st.table?.id || null) : null, ...seatBody(), guests: st.guests, delivery: CONTACT.includes(st.service) ? (st.delivery || {}) : undefined, items: lines()}),
                afterSale: d => {
                    printAll(d.kitchen_urls || [d.kitchen_url], d.kitchen_print);
                    if (split && st.order) { // بعد دفع جزء يعود باقي الطلب إلى الشاشة
                        reopen = st.order.id;
                        if (split.mode === 'equal') localStorage.setItem(SK(reopen), Math.max(1, split.n - 1));
                    }
                    queueMicrotask(async () => {
                        await refresh();
                        const o = reopen && data.orders.find(x => x.id === reopen);
                        if (reopen && !o) localStorage.removeItem(SK(reopen));
                        reopen = null;
                        if (o && !cart.length) open(o);
                    });
                },
                // التعليق وتابات الفواتير: الطلب المحمّل يبقى مربوطًا (والخادم يرفض النسخة القديمة إن عُدّل من جهاز آخر)
                state: () => ({service: st.service, table: st.table, guests: st.guests, delivery: st.delivery, order: st.order, split}),
                restore: x => { if (x) { st = {service: x.service && (CFG.services[x.service] || x.order) ? x.service : SVC0, table: x.table || null, guests: x.guests || null, delivery: x.delivery || null, order: x.order || null}; split = x.split || null; } paint(); },
            };
        })();
