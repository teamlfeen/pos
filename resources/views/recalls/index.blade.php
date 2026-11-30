@php $canEdit = auth()->user()->can('stock'); @endphp
<x-layouts.app :title="__('استدعاء المنتجات')" :subtitle="__('عند ظهور عيب مصنعي أو خطر على السلامة في صنف: حدّد الدفعات أو الأرقام التسلسلية، وسيحدد النظام العملاء الذين اشتروه، ويوقف بيعه، ويتابع التواصل معهم حتى المعالجة.')">
    <x-slot:actions>@can('reports')<a href="{{ route('reports.show', ['recalls', 'from' => now(config('app.display_timezone'))->startOfYear()->toDateString()]) }}" class="btn btn-ghost">{{ __('التقرير') }}</a>@endcan @if ($canEdit)<button type="button" class="btn btn-primary" onclick='openForm("dlg-recall", {reason: "defect", action: "replace", block_sales: 1, message: @json($defaultMessage)})'>+ {{ __('استدعاء') }}</button>@endif</x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('استدعاءات مفتوحة')" :value="$counts['open']" :tone="$counts['open'] ? 'warn' : null" />
        <x-stat :label="__('عملاء بانتظار التواصل')" :value="$pending" :tone="$pending ? 'bad' : 'good'" />
        <x-stat :label="__('استدعاءات مغلقة')" :value="$counts['closed']" />
    </div>

    <div class="mb-4 flex flex-wrap gap-1">
        @foreach (['' => ['الكل', $counts['all']], 'open' => ['مفتوح', $counts['open']], 'closed' => ['مغلق', $counts['closed']]] as $k => [$label, $n])
            <a href="{{ route('recalls.index', array_filter(['status' => $k])) }}" @class(['btn !py-1.5', 'btn-primary' => (string) $status === $k, 'btn-ghost' => (string) $status !== $k])>{{ __($label) }} <span class="text-xs tabular-nums opacity-70">{{ $n }}</span></a>
        @endforeach
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ __('الاستدعاء') }}</th><th>{{ __('الصنف') }}</th><th>{{ __('السبب / الإجراء') }}</th><th>{{ __('النطاق') }}</th><th class="text-center">{{ __('العملاء') }}</th><th>{{ __('التقدم') }}</th><th class="text-center">{{ __('الحالة') }}</th></tr></thead>
            <tbody>
            @forelse ($recalls as $r)
                @php $pct = $r->contacts_count ? round($r->done_count / $r->contacts_count * 100) : 0; @endphp
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('recalls.show', $r) }}" class="font-semibold text-brand-600 hover:underline" dir="ltr">{{ $r->number }}</a><div class="text-xs text-slate-500">{{ $r->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}</div></td>
                    <td class="min-w-40"><div class="font-medium">{{ $r->product?->name }}</div><div class="text-xs text-slate-500" dir="ltr">#{{ $r->product?->sku }}</div></td>
                    <td class="min-w-36 text-sm">{{ __(\App\Models\ProductRecall::REASONS[$r->reason] ?? $r->reason) }}<div class="text-xs text-slate-500">{{ __(\App\Models\ProductRecall::ACTIONS[$r->action] ?? '') }}@if ($r->agent) · {{ $r->agent->name }}@endif</div></td>
                    <td class="min-w-44 text-xs text-slate-500">{{ $r->scopeLine() }}</td>
                    <td class="text-center tabular-nums">{{ $r->contacts_count }}@if ($r->pending_count)<div class="text-xs text-amber-700 dark:text-amber-400">{{ __(':n بانتظار', ['n' => $r->pending_count]) }}</div>@endif</td>
                    <td class="min-w-32"><div class="h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-emerald-500" style="width: {{ $pct }}%"></div></div><div class="mt-1 text-xs tabular-nums text-slate-500">{{ __(':done/:total تمت معالجتهم', ['done' => $r->done_count, 'total' => $r->contacts_count]) }}</div></td>
                    <td class="text-center"><span @class(['badge whitespace-nowrap', 'badge-warn' => $r->isOpen(), 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => ! $r->isOpen()])>{{ $r->isOpen() ? __('مفتوح') : __('مغلق') }}</span>@if ($r->isOpen() && $r->block_sales)<div class="mt-1 text-[11px] text-rose-600 dark:text-rose-400">{{ __('البيع موقوف') }}</div>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا توجد استدعاءات.') }}@if ($canEdit) {{ __('أنشئ استدعاءً عندما يبلّغك المورد أو الوكيل بعيب في صنف.') }}@endif</td></tr>
            @endforelse
            </tbody>
        </table>
        @if ($recalls->hasPages())<div class="p-4">{{ $recalls->links() }}</div>@endif
    </div>

    @if ($canEdit)
        <x-form-dialog id="dlg-recall" :label="__('استدعاء')" :action="route('recalls.store')" wide :tabs="true">
            <div class="fd-sec">{{ __('الصنف والنطاق') }}</div>
            <div class="sm:col-span-2"><label class="label" for="rc-product">{{ __('الصنف المستدعى') }}</label>
                <select id="rc-product" name="product_id" class="input" required data-picker="product" data-picker-add="0"><option value="">{{ __('اختر الصنف…') }}</option>@foreach ($products as $p)<option value="{{ $p->id }}" data-agent="{{ $p->warranty_agent_id }}" data-batches="{{ (int) $p->track_batches }}" data-serials="{{ (int) $p->track_serials }}">{{ $p->name }}{{ $p->sku ? ' — '.$p->sku : '' }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('يشمل كل متغيرات الصنف.') }}</p></div>
            <div id="rc-track" class="space-y-3 rounded-xl border border-slate-200 p-3 sm:col-span-2 dark:border-slate-700" data-url="{{ route('recalls.tracking', '__ID__') }}" hidden></div>
            <div><label class="label">{{ __('أرقام الدفعات (اختياري)') }}</label><input id="rc-batches" name="batches" class="input" dir="ltr" placeholder="L2410-1, L2410-4"><p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا لتشمل كل الدفعات.') }}</p></div>
            <div class="sm:col-span-2"><label class="label">{{ __('أرقام تسلسلية / IMEI (اختياري)') }}</label><textarea id="rc-serials" name="serials" rows="2" class="input font-mono text-xs placeholder:font-sans" dir="ltr" placeholder="{{ __('كل رقم في سطر، أو افصل بينها بفاصلة') }}"></textarea><p class="mt-1 text-xs text-slate-500">{{ __('اتركه فارغًا لتشمل كل القطع (حسب الدفعة والفترة).') }}</p></div>
            <div><label class="label">{{ __('مبيع من تاريخ') }}</label><input type="date" name="sold_from" class="input"></div>
            <div><label class="label">{{ __('إلى تاريخ') }}</label><input type="date" name="sold_to" class="input"></div>
            <div class="fd-sec">{{ __('السبب والإجراء') }}</div>
            <div><label class="label">{{ __('السبب') }}</label><select required name="reason" class="input">@foreach (\App\Models\ProductRecall::REASONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label">{{ __('الإجراء للعميل') }}</label><select required name="action" class="input">@foreach (\App\Models\ProductRecall::ACTIONS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">{{ __('وصف العيب') }}</label><textarea name="description" rows="2" class="input" placeholder="{{ __('مثال: ارتفاع حرارة البطارية أثناء الشحن') }}"></textarea></div>
            <div><label class="label">{{ __('الوكيل / المورد المسؤول') }}</label><select name="warranty_agent_id" class="input"><option value="">—</option>@foreach ($agents as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label">{{ __('رسالة العميل') }}</label><textarea name="message" rows="4" class="input"></textarea><p class="mt-1 text-xs text-slate-500">{{ __('المتغيرات:') }} {name} {product} {invoice} {action} {store}</p></div>
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="block_sales" value="0"><input type="checkbox" name="block_sales" value="1" checked> {{ __('إيقاف بيع الصنف حتى يُغلق الاستدعاء') }}</label>
        </x-form-dialog>
        <script>
            // الوكيل الافتراضي = وكيل ضمان الصنف، ونطاق الاستدعاء من التتبع المسجل (دفعات الاستلام والقطع المرقمة المباعة)
            (() => {
                const box = document.getElementById('rc-track'), bIn = document.getElementById('rc-batches'), sIn = document.getElementById('rc-serials');
                if (!box) return;
                const esc = v => String(v ?? '').replace(/[&<>"]/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
                const n = v => (+v).toLocaleString('en', {maximumFractionDigits: 3});
                const list = el => [...new Set(el.value.split(/[\s,،;]+/).map(x => x.trim()).filter(Boolean))];
                const has = (el, v) => list(el).some(x => x.toUpperCase() === v.toUpperCase());
                const toggle = (el, v, on) => {
                    const cur = list(el).filter(x => x.toUpperCase() !== v.toUpperCase());
                    el.value = (on ? [...cur, v] : cur).join(el === sIn ? '\n' : ', ');
                    el.dispatchEvent(new Event('input'));
                };
                const sync = () => {
                    box.querySelectorAll('[data-batch]').forEach(b => { const on = has(bIn, b.dataset.batch); b.classList.toggle('btn-primary', on); b.classList.toggle('btn-ghost', !on); b.setAttribute('aria-pressed', on); });
                    box.querySelectorAll('[data-serial]').forEach(c => c.checked = has(sIn, c.dataset.serial));
                };
                let req = 0;
                document.getElementById('rc-product').addEventListener('change', async e => {
                    const o = e.target.selectedOptions[0], a = e.target.form.elements.warranty_agent_id;
                    if (o?.dataset.agent && a && !a.value) a.value = o.dataset.agent;
                    bIn.value = ''; sIn.value = '';
                    if (!e.target.value) { box.hidden = true; return; }
                    const my = ++req;
                    box.hidden = false; box.innerHTML = '<p class="text-sm text-slate-500">' + __('جارٍ تحميل التتبع المسجل…') + '</p>';
                    const r = await fetch(box.dataset.url.replace('__ID__', e.target.value), {headers: {Accept: 'application/json'}}).then(r => r.ok ? r.json() : null).catch(() => null);
                    if (my !== req) return;
                    if (!r) { box.innerHTML = '<p class="text-sm text-slate-500">' + __('تعذّر تحميل التتبع — يمكنك كتابة الدفعات والأرقام يدويًا.') + '</p>'; return; }
                    if (!r.track_batches && !r.track_serials) {
                        box.innerHTML = '<p class="text-sm font-medium">' + __('الصنف لا يتتبع الدفعات ولا الأرقام التسلسلية') + '</p><p class="mt-1 text-xs text-slate-500">' + __('سيشمل الاستدعاء كل من اشتراه — ضيّق النطاق بفترة البيع. فعّل «تتبع الدفعات» أو «الأرقام التسلسلية» من بيانات الصنف لتصل الاستدعاءات القادمة إلى القطع نفسها.') + '</p>';
                        return;
                    }
                    let h = '';
                    if (r.batches.length) {
                        h += '<div><div class="mb-2 text-xs font-semibold text-slate-500">' + __('الدفعات المسجلة وقت الاستلام — اختر المتأثرة') + '</div><div class="flex flex-wrap gap-2">'
                            + r.batches.map(b => `<button type="button" class="btn btn-ghost !px-2.5 !py-1 text-xs" data-batch="${esc(b.no)}" aria-pressed="false"><span dir="ltr" class="font-mono font-semibold">${esc(b.no)}</span><span class="opacity-70">${__('مباع')} ${n(b.sold)} · ${__('متوفر')} ${n(b.on_hand)}${b.expires_on ? ' · ' + __('ينتهي') + ' ' + esc(b.expires_on) : ''}</span></button>`).join('')
                            + '</div></div>';
                    } else {
                        h += '<p class="text-xs text-slate-500">' + __('لا توجد دفعات مسجلة لهذا الصنف') + (r.track_serials ? ' ' + __('(رقم الدفعة اختياري عند استلام القطع المرقمة)') : '') + '.</p>';
                    }
                    if (r.track_serials) {
                        h += `<div><div class="mb-2 flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-semibold text-slate-500">${__('القطع المباعة')} (${n(r.serials_total)})${r.serials_total > r.serials.length ? ' — ' + __('آخر') + ' ' + r.serials.length : ''}</span>`
                            + (r.serials.length ? '<span class="flex gap-2"><input type="search" class="input !w-44 !py-1 text-xs" placeholder="' + __('رقم، عميل، فاتورة، دفعة') + '" data-sq aria-label="' + __('بحث في القطع') + '"><button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" data-sall>' + __('اختيار المعروض') + '</button></span>' : '') + '</div>'
                            + (r.serials.length ? '<div class="max-h-52 divide-y divide-slate-100 overflow-y-auto rounded-lg border border-slate-200 dark:divide-slate-800 dark:border-slate-700">'
                                + r.serials.map(s => `<label class="flex cursor-pointer items-center gap-3 px-3 py-2 text-xs hover:bg-slate-50 dark:hover:bg-slate-800/60" data-row="${esc([s.serial, s.party, s.invoice, s.batch].join(' ').toLowerCase())}"><input type="checkbox" data-serial="${esc(s.serial)}"><span dir="ltr" class="w-28 shrink-0 truncate font-mono font-semibold sm:w-40">${esc(s.serial)}</span><span class="min-w-0 flex-1 truncate">${esc(s.party || __('عميل نقدي'))}</span><span class="hidden shrink-0 text-slate-500 sm:inline" dir="ltr">${esc(s.invoice || '')}</span><span class="hidden shrink-0 text-slate-500 min-[420px]:inline" dir="ltr">${s.batch ? 'Lot ' + esc(s.batch) : ''}</span></label>`).join('') + '</div>'
                                : '<p class="text-xs text-slate-500">' + __('لم تُبع قطع مرقمة من هذا الصنف حتى الآن.') + '</p>') + '</div>';
                    }
                    box.innerHTML = h;
                    sync();
                });
                box.addEventListener('click', e => {
                    const b = e.target.closest('[data-batch]');
                    if (b) toggle(bIn, b.dataset.batch, !has(bIn, b.dataset.batch));
                    if (e.target.closest('[data-sall]')) box.querySelectorAll('[data-row]:not([hidden]) [data-serial]').forEach(c => has(sIn, c.dataset.serial) || toggle(sIn, c.dataset.serial, true));
                });
                box.addEventListener('change', e => { if (e.target.dataset.serial) toggle(sIn, e.target.dataset.serial, e.target.checked); });
                box.addEventListener('input', e => {
                    if (!('sq' in e.target.dataset)) return;
                    const q = e.target.value.trim().toLowerCase();
                    box.querySelectorAll('[data-row]').forEach(r => r.hidden = q !== '' && !r.dataset.row.includes(q));
                });
                bIn.addEventListener('input', sync); sIn.addEventListener('input', sync);
            })();
        </script>
    @endif
</x-layouts.app>
