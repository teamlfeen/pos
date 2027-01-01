{{-- تعديل الأسعار جماعيًا (TAS-3758): خيارات التعديل مع المعاينة، وجدول يُعدَّل فيه السعر وأقل سعر والتكلفة، وحفظ واحد --}}
<x-layouts.app :title="__('تعديل الأسعار')">
    <x-slot:actions>
        <a href="{{ route('products') }}" class="btn btn-ghost">{{ __('رجوع إلى الأصناف') }}</a>
        <button type="submit" form="pricingForm" class="btn btn-primary" data-pricing-save disabled>{{ __('حفظ') }} <span class="rounded-full bg-white px-2 text-xs font-bold text-slate-900 dark:bg-slate-900 dark:text-white" data-pricing-n hidden></span></button>
    </x-slot:actions>

    @php $fields = $canCost ? App\Services\BulkPricing::FIELDS : Illuminate\Support\Arr::except(App\Services\BulkPricing::FIELDS, 'cost'); @endphp

    {{-- خيارات التعديل: تملأ الجدول بالقيم الجديدة مظللة، ولا يُحفظ شيء قبل «حفظ» --}}
    <section class="card mb-4">
        <h2 class="font-semibold">{{ __('خيارات تعديل الأسعار') }}</h2>
        <p class="mb-3 text-sm text-slate-500">{{ __('اختر الإجراء ثم «معاينة»: تظهر القيم الجديدة في الجدول لتراجعها أو تعدّلها قبل الحفظ.') }}</p>
        <form id="pricingOptions" class="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-6" data-preview-url="{{ route('products.pricing.preview') }}">
            <div><label class="label" for="poTarget">{{ __('تطبيق على') }}</label>
                <select id="poTarget" name="target" class="input">@foreach ($fields as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="poOp">{{ __('الإجراء') }}</label>
                <select id="poOp" name="op" class="input">@foreach (App\Services\BulkPricing::OPS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div><label class="label" for="poValue">{{ __('القيمة') }}</label>
                <div class="flex"><input id="poValue" name="value" type="number" step="0.01" min="0" class="input rounded-e-none" placeholder="{{ __('أدخل القيمة') }}" required>
                    <select name="unit" class="input w-24 rounded-s-none border-s-0" aria-label="{{ __('نوع القيمة') }}" data-po-unit><option value="amount">{{ __('ر.س') }}</option><option value="percent">%</option></select></div></div>
            <div><label class="label" for="poRound">{{ __('التقريب') }}</label>
                <select id="poRound" name="round" class="input">@foreach (App\Services\BulkPricing::ROUNDING as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
            <div class="lg:col-span-2 flex gap-2">
                <button type="submit" class="btn btn-primary">{{ __('معاينة') }}</button>
                <button type="button" class="btn btn-ghost" data-pricing-reset hidden>{{ __('تراجع عن المعاينة') }}</button>
            </div>
        </form>
        <p class="mt-2 text-sm font-semibold" data-pricing-warn hidden></p>
    </section>

    <section class="card !p-0">
        <form method="GET" class="flex flex-wrap items-end gap-2 border-b border-slate-200 p-3 dark:border-slate-700">
            @if (request('ids'))<input type="hidden" name="ids" value="{{ request('ids') }}">@endif
            <div class="min-w-48 flex-1"><label class="sr-only" for="pq">{{ __('بحث') }}</label>
                <input id="pq" name="q" value="{{ request('q') }}" class="input" placeholder="{{ __('ابحث باسم المنتج أو رقم الصنف أو الباركود') }}"></div>
            <select name="category" class="input w-auto" aria-label="{{ __('التصنيف') }}"><option value="">{{ __('كل التصنيفات') }}</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach</select>
            @if ($brands->isNotEmpty())<select name="brand" class="input w-auto" aria-label="{{ __('الماركة') }}"><option value="">{{ __('كل الماركات') }}</option>@foreach ($brands as $b)<option value="{{ $b->id }}" @selected(request('brand') == $b->id)>{{ $b->name }}</option>@endforeach</select>@endif
            <select name="status" class="input w-auto" aria-label="{{ __('الحالة') }}"><option value="">{{ __('كل الحالات') }}</option><option value="active" @selected(request('status') === 'active')>{{ __('مفعّل') }}</option><option value="inactive" @selected(request('status') === 'inactive')>{{ __('موقوف') }}</option></select>
            <button class="btn btn-ghost">{{ __('تصفية') }}</button>
            @if ($picked)<a href="{{ route('products.pricing') }}" class="text-sm underline underline-offset-4">{{ __(':n صنف محدد — عرض الكل', ['n' => $picked]) }}</a>@endif
        </form>

        <form id="pricingForm" method="POST" action="{{ route('products.pricing.save') }}">
            @csrf @method('PUT')
            <div class="overflow-x-auto">
                <table class="table w-full" data-pricing-table>
                    <thead><tr>
                        <th class="text-start">{{ __('الصنف') }}</th>
                        <th class="text-start">{{ __('رقم الصنف') }}</th>
                        @foreach ($fields as $k => $l)<th class="text-start">{{ __($l) }}</th>@endforeach
                        @if ($canCost)<th class="text-start">{{ __('الهامش') }}</th>@endif
                    </tr></thead>
                    <tbody>
                        @forelse ($products as $p)
                            @foreach ($p->has_variants && $p->variants->isNotEmpty() ? $p->variants->prepend($p) : collect([$p]) as $row)
                                @php $sub = $row->id !== $p->id; $img = $sub ? null : $row->imageUrl(); @endphp
                                <tr data-row="{{ $row->public_id }}" @class(['bg-slate-50/60 dark:bg-slate-800/40' => $sub])>
                                    <td class="min-w-56">
                                        <div class="flex items-center gap-2 @if ($sub) ps-10 @endif">
                                            @unless ($sub)<span class="flex size-9 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-slate-200 bg-slate-50 text-sm font-bold text-slate-400 dark:border-slate-700 dark:bg-slate-800">@if ($img)<img src="{{ $img }}" alt="" class="h-full w-full object-cover">@else{{ mb_substr($row->name, 0, 1) }}@endif</span>@endunless
                                            <span class="min-w-0 break-words @if (! $sub) font-medium @else text-sm @endif">{{ $sub ? $row->variantLabel() : $row->name }}@if (! $row->is_active) <span class="badge">{{ __('موقوف') }}</span>@endif</span>
                                        </div>
                                    </td>
                                    <td class="text-sm text-slate-500" dir="ltr">{{ $row->sku }}</td>
                                    @foreach ($fields as $k => $l)
                                        @php $val = $row->getAttribute($k); @endphp
                                        <td class="min-w-32">
                                            @if ($sub && $k === 'cost' && $row->type !== 'stock' && (float) $val === 0.0)
                                                <span class="text-slate-400">—</span>
                                            @else
                                                <input type="number" step="{{ $k === 'cost' ? '0.0001' : '0.01' }}" min="0" name="rows[{{ $row->public_id }}][{{ $k }}]" aria-label="{{ __($l) }} — {{ $row->name }}"
                                                       value="{{ $val === null ? '' : rtrim(rtrim(number_format((float) $val, $k === 'cost' ? 4 : 2, '.', ''), '0'), '.') }}" data-orig="{{ $val === null ? '' : (float) $val }}" data-field="{{ $k }}"
                                                       class="input !py-1.5 tabular-nums" @if ($k === 'min_price') placeholder="{{ __('بلا حد') }}" @endif disabled>
                                            @endif
                                        </td>
                                    @endforeach
                                    @if ($canCost)<td class="text-sm tabular-nums" data-margin></td>@endif
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا توجد أصناف مطابقة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        @if ($products->hasPages())<div class="border-t border-slate-200 p-3 dark:border-slate-700">{{ $products->links() }}</div>@endif
    </section>

    <script>
        (() => {
            const form = document.getElementById('pricingForm');
            const inputs = [...form.querySelectorAll('input[data-field]')];
            const saveBtn = document.querySelector('[data-pricing-save]');
            const countEl = document.querySelector('[data-pricing-n]');
            const warn = document.querySelector('[data-pricing-warn]');
            const resetBtn = document.querySelector('[data-pricing-reset]');
            const num = v => v === '' ? null : Number(v);
            // الحقول مقفلة حتى يعمل السكربت، ثم تُفتح؛ ولا يُرسل منها إلا ما تغيّر
            inputs.forEach(i => i.disabled = false);
            const changed = i => num(i.value) !== num(i.dataset.orig);

            function refresh() {
                const rows = new Set();
                inputs.forEach(i => {
                    const c = changed(i);
                    i.classList.toggle('!border-slate-900', c); i.classList.toggle('dark:!border-white', c); i.classList.toggle('font-bold', c);
                    if (c) rows.add(i.closest('tr').dataset.row);
                });
                document.querySelectorAll('[data-row]').forEach(tr => {
                    const v = f => { const i = tr.querySelector(`[data-field="${f}"]`); return i ? num(i.value) : null; };
                    const price = v('price'), cost = v('cost'), min = v('min_price');
                    const m = tr.querySelector('[data-margin]');
                    const bad = (cost && price !== null && price < cost) || (min !== null && price !== null && min > price);
                    tr.querySelector('[data-field="price"]')?.setAttribute('aria-invalid', bad ? 'true' : 'false');
                    tr.classList.toggle('outline', !!bad); tr.classList.toggle('outline-2', !!bad); tr.classList.toggle('-outline-offset-2', !!bad); tr.classList.toggle('outline-slate-900', !!bad); tr.classList.toggle('dark:outline-white', !!bad);
                    if (m) m.textContent = price && cost ? (((price - cost) / price) * 100).toFixed(1) + '%' : '—';
                    tr.title = min !== null && price !== null && min > price ? __('أقل سعر بيع يجب ألا يتجاوز سعر البيع.') : (cost && price !== null && price < cost ? __('السعر أقل من التكلفة') : '');
                });
                saveBtn.disabled = rows.size === 0;
                countEl.hidden = rows.size === 0; countEl.textContent = rows.size;
            }
            form.addEventListener('input', refresh);
            form.addEventListener('submit', () => inputs.forEach(i => { if (!changed(i)) i.disabled = true; }));
            window.addEventListener('beforeunload', e => { if (!saveBtn.disabled && !form.dataset.sending) e.preventDefault(); });
            form.addEventListener('submit', () => form.dataset.sending = 1);

            const opts = document.getElementById('pricingOptions');
            const unit = opts.querySelector('[data-po-unit]');
            opts.op.addEventListener('change', () => { unit.disabled = opts.op.value === 'set'; if (unit.disabled) unit.value = 'amount'; });
            opts.addEventListener('submit', async e => {
                e.preventDefault();
                const ids = [...new Set(inputs.map(i => i.closest('tr').dataset.row))];
                if (!ids.length) return;
                const body = { ids, target: opts.target.value, op: opts.op.value, unit: unit.value, value: opts.value.value, round: opts.round.value };
                const res = await fetch(opts.dataset.previewUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify(body) });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) { window.toast(data.message || __('تعذّرت المعاينة.'), 'error'); return; }
                let n = 0;
                Object.entries(data.rows).forEach(([id, v]) => {
                    const i = form.querySelector(`[data-row="${CSS.escape(id)}"] [data-field="${data.field}"]`);
                    if (i) { if (num(i.value) !== Number(v)) n++; i.value = String(v); }
                });
                refresh();
                resetBtn.hidden = false;
                warn.hidden = !data.below_cost;
                warn.textContent = __('تنبيه: :n صنف سيصير سعره أقل من تكلفته.').replace(':n', data.below_cost);
                window.toast(__('عُرضت القيم الجديدة لـ :n صنف. راجعها ثم اضغط «حفظ».').replace(':n', n), 'success');
            });
            resetBtn.addEventListener('click', () => { inputs.forEach(i => i.value = i.dataset.orig === '' ? '' : String(Number(i.dataset.orig))); warn.hidden = true; resetBtn.hidden = true; refresh(); });
            refresh();
        })();
    </script>
</x-layouts.app>
