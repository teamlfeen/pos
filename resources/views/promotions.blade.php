@php
    use App\Models\Promotion;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $states = ['active' => ['ساري', 'badge-good'], 'scheduled' => ['مجدول', 'badge-warn'], 'expired' => ['منتهي', ''], 'exhausted' => ['استُنفد', ''], 'paused' => ['موقوف', 'badge-bad']];
    $dt = fn ($v) => $v?->timezone($tz)->format('Y-m-d\TH:i');
@endphp
<x-layouts.app :title="__('العروض الترويجية')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-promo', {is_active: 1, scope: 'products', type: 'percent', get_percent: 100})">+ {{ __('عرض جديد') }}</button></x-slot:actions>
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('سارية الآن')" :value="$counts['active'] ?? 0" tone="good" :hint="\App\Platform\PosControls::words(__('تلقائية أو بكود في نقطة البيع والمتجر'), __('تلقائية أو بكود خصم'))" />
        <x-stat :label="__('مجدولة')" :value="$counts['scheduled'] ?? 0" :hint="__('تبدأ لاحقًا')" />
        <x-stat :label="__('خصومات العروض')" :value="$usage->sum('discount')" money :hint="__(':count فاتورة', ['count' => $usage->sum('invoices')])" />
        <x-stat :label="__('مبيعات بعروض')" :value="$usage->sum('sales')" money :hint="__('صافي السطور بعد الخصم')" />
    </div>
    <div class="mb-4 flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800 w-fit">
        @foreach (['' => 'الكل'] + collect($states)->map(fn ($s) => $s[0])->all() as $k => $l)
            <a href="{{ route('promotions.index', array_filter(['state' => $k])) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => request('state', '') === $k, 'text-slate-500' => request('state', '') !== $k])>{{ __($l) }}@if ($k) <span class="tabular-nums text-xs text-slate-400">{{ $counts[$k] ?? 0 }}</span>@endif</a>
        @endforeach
    </div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($promotions as $p)
            @php
                [$label, $cls] = $states[$p->state()];
                $u = $usage[$p->id] ?? null;
                $target = match ($p->scope) {
                    'all' => __('كل الأصناف'),
                    'categories' => $categories->whereIn('id', $p->category_ids ?? [])->pluck('name')->join('، '),
                    default => $products->whereIn('id', $p->product_ids ?? [])->pluck('name')->join('، '),
                };
                $values = [
                    'name' => $p->name, 'apply' => $p->code ? 'code' : 'auto', 'code' => $p->code, 'max_uses' => $p->max_uses, 'type' => $p->type, 'value' => $p->type === 'bxgy' ? null : $p->value, 'buy_qty' => $p->buy_qty, 'get_qty' => $p->get_qty,
                    'get_percent' => $p->get_percent, 'min_qty' => $p->min_qty, 'min_total' => $p->min_total, 'max_discount' => $p->max_discount, 'scope' => $p->scope,
                    'product_ids[]' => array_map('strval', $p->product_ids ?? []), 'category_ids[]' => array_map('strval', $p->category_ids ?? []),
                    'branch_ids[]' => array_map('strval', $p->branch_ids ?? $branches->pluck('id')->all()), 'weekdays[]' => array_map('strval', $p->weekdays ?? range(0, 6)),
                    'time_from' => $p->time_from ? substr($p->time_from, 0, 5) : null, 'time_to' => $p->time_to ? substr($p->time_to, 0, 5) : null,
                    'starts_at' => $dt($p->starts_at), 'ends_at' => $dt($p->ends_at), 'is_active' => $p->is_active,
                ];
                foreach (range(0, 3) as $i) {
                    $t = Promotion::cleanTiers($p->tiers)[$i] ?? null;
                    $values["tiers[$i][min]"] = $t ? $t['min'] + 0 : null;
                    $values["tiers[$i][percent]"] = $t && $t['percent'] > 0 ? $t['percent'] + 0 : null;
                    $values["tiers[$i][price]"] = $t['price'] ?? null;
                }
            @endphp
            <div class="card flex flex-col">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold">{{ $p->name }}</div>
                        <div class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $p->summary() }}</div>
                        @if ($p->code)<div class="mt-1.5 inline-flex items-center gap-1.5 rounded-md border border-dashed border-slate-400 px-2 py-0.5 text-xs dark:border-slate-500"><span class="text-slate-500">{{ __('الكود') }}</span> <b class="font-mono tracking-wider" dir="ltr">{{ $p->code }}</b></div>@endif
                    </div>
                    <span class="badge {{ $cls }} shrink-0">{{ __($label) }}</span>
                </div>
                <dl class="mt-3 space-y-1 text-xs text-slate-500">
                    <div class="flex gap-2"><dt class="min-w-14 shrink-0">{{ __('على') }}</dt><dd class="line-clamp-2 text-slate-700 dark:text-slate-300">{{ $target ?: '—' }}</dd></div>
                    <div class="flex gap-2"><dt class="min-w-14 shrink-0">{{ __('الفترة') }}</dt><dd class="tabular-nums">{{ $p->starts_at?->timezone($tz)->format('Y-m-d H:i') ?? __('من الآن') }} {{ app()->isLocale('en') ? '→' : '←' }} {{ $p->ends_at?->timezone($tz)->format('Y-m-d H:i') ?? __('مفتوح') }}</dd></div>
                    @if ($p->weekdays || $p->time_from)
                        <div class="flex gap-2"><dt class="min-w-14 shrink-0">{{ __('التوقيت') }}</dt><dd>{{ $p->weekdays ? collect($p->weekdays)->sort()->map(fn ($d) => __(Promotion::WEEKDAYS[$d]))->join(app()->isLocale('en') ? ', ' : '، ') : __('كل الأيام') }}@if ($p->time_from) · <span class="tabular-nums" dir="ltr">{{ substr($p->time_from, 0, 5) }}–{{ substr($p->time_to, 0, 5) }}</span>@endif</dd></div>
                    @endif
                    @if ($p->max_uses !== null)
                        <div class="flex gap-2"><dt class="min-w-14 shrink-0">{{ __('الاستخدام') }}</dt><dd class="tabular-nums">{{ __(':used من :max (المتبقي :left)', ['used' => $p->uses_count, 'max' => $p->max_uses, 'left' => $p->remainingUses()]) }}</dd></div>
                    @endif
                    <div class="flex gap-2"><dt class="min-w-14 shrink-0">{{ __('الفروع') }}</dt><dd>{{ $p->branch_ids ? $branches->whereIn('id', $p->branch_ids)->pluck('name')->join('، ') : __('كل الفروع') }}</dd></div>
                </dl>
                <div class="mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800" style="margin-top: 1rem">
                    <span class="tabular-nums text-slate-500">{{ $u ? trans_choice(':count فاتورة · خصم :amount', $u->invoices, ['amount' => $f($u->discount)]) : __('لم يُستخدم بعد') }}</span>
                    <span class="flex gap-1">
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-promo', {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, '{{ route('promotions.update', $p) }}')">{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('promotions.toggle', $p) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ $p->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>
                    </span>
                </div>
            </div>
        @empty
            <div class="card col-span-full py-10 text-center text-slate-500">{{ request('state') ? __('لا توجد عروض بهذه الحالة.') : __('لا توجد عروض.') }} {{ __('أضف عرضًا تلقائيًا أو بكود خصم.') }}</div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-promo" :label="__('عرض')" :action="route('promotions.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('العرض') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ \App\Platform\PosControls::words(__('اسم العرض (يظهر للكاشير وفي الفاتورة)'), __('اسم العرض (يظهر للعميل وفي الفاتورة)')) }}</label><input name="name" class="input" required maxlength="120" placeholder="{{ __('مثال: خصم الشتاء على الإلكترونيات') }}"></div>
        <div><label class="label">{{ __('طريقة التطبيق') }}</label><select name="apply" class="input" data-on-open onchange="promoApply(this.value)"><option value="auto">{{ __('تلقائي على كل بيع') }}</option><option value="code">{{ \App\Platform\PosControls::words(__('بكود خصم يُدخله الكاشير أو العميل'), __('بكود خصم يُدخله العميل')) }}</option></select></div>
        <div data-a="code" class="hidden"><label class="label">{{ __('كود الخصم') }}</label><div class="flex gap-2"><input name="code" class="input font-mono uppercase tracking-wider" dir="ltr" maxlength="40" pattern="[A-Za-z0-9_\-]+" placeholder="WINTER25" title="{{ __('حروف إنجليزية وأرقام و - و _ فقط') }}"><button type="button" class="btn btn-ghost shrink-0" onclick="promoCodeGen()">{{ __('توليد') }}</button></div></div>
        <div><label class="label">{{ __('حد الاستخدام (اختياري)') }}</label><input name="max_uses" type="number" min="1" step="1" class="input" dir="ltr" placeholder="{{ __('بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('عدد الفواتير والطلبات التي يُطبَّق عليها العرض، ثم يتوقف.') }}</p></div>
        <div><label class="label">{{ __('نوع العرض') }}</label><select required name="type" class="input" data-on-open onchange="promoType(this.value)">@foreach (Promotion::TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-t="percent amount fixed_price order_percent order_amount"><label class="label" id="valLabel">{{ __('القيمة') }}</label><input name="value" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
        <div data-t="bxgy" class="hidden grid grid-cols-3 gap-2 sm:col-span-2">
            <div><label class="label">{{ __('اشترِ (X)') }}</label><input name="buy_qty" type="number" min="1" class="input" dir="ltr"></div>
            <div><label class="label">{{ __('واحصل على (Y)') }}</label><input name="get_qty" type="number" min="1" class="input" dir="ltr"></div>
            <div><label class="label">{{ __('خصم Y %') }}</label><input name="get_percent" type="number" min="1" max="100" class="input" dir="ltr" placeholder="{{ __('100 = مجانًا') }}"></div>
        </div>
        {{-- خصم الكمية بشرائح (TAS-3953): كلما زاد العدد في السطر زادت النسبة --}}
        <div data-t="qty_tiers" class="hidden sm:col-span-2">
            <label class="label">{{ __('شرائح الخصم') }}</label>
            <div class="grid gap-2">@foreach (range(0, 3) as $i)
                <div class="flex flex-wrap items-center gap-2 text-sm"><span class="shrink-0 text-slate-500">{{ __('من') }}</span><input name="tiers[{{ $i }}][min]" type="number" step="any" min="0" class="input w-20" dir="ltr" placeholder="{{ [2, 3, 5, 10][$i] }}"><span class="shrink-0 text-slate-500">{{ __('وحدات، خصم') }}</span><input name="tiers[{{ $i }}][percent]" type="number" step="0.01" min="0" max="100" class="input w-20" dir="ltr" placeholder="{{ [10, 15, 20, 25][$i] }}"><span class="text-slate-500">%</span><span class="shrink-0 text-slate-500">{{ __('أو بسعر إجمالي') }}</span><input name="tiers[{{ $i }}][price]" type="number" step="0.01" min="0" class="input w-28" dir="ltr" placeholder="{{ __('مثال: 159') }}"></div>
            @endforeach</div>
            <p class="mt-1 text-xs text-slate-500">{{ __('مثال: من 3 وحدات خصم 10%، ومن 5 وحدات 15%. أو بسعر إجمالي: حبتان بـ 159 بدل 89 للحبة، فتُحسب 3 حبات 159 + 89. تُحسب الكمية في السطر نفسه بالوحدة الأساسية، وتُطبَّق أعلى شريحة بلغها العميل. اترك الصف فارغًا إن لم تحتجه.') }}</p>
        </div>
        <div data-t="percent amount fixed_price"><label class="label">{{ __('أقل كمية (اختياري)') }}</label><input name="min_qty" type="number" step="any" min="0" class="input" dir="ltr" placeholder="{{ __('بالوحدة الأساسية') }}"></div>
        {{-- خصم الفاتورة بكود (TAS-3702): حد أدنى للفاتورة، وسقف لخصم النسبة --}}
        <div data-t="order_percent order_amount" class="hidden"><label class="label">{{ __('أقل مبلغ للفاتورة (اختياري)') }}</label><input name="min_total" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بلا حد أدنى') }}"><p class="mt-1 text-xs text-slate-500">{{ __('مجموع الأصناف المشمولة في السلة بعد خصوماتها.') }}</p></div>
        <div data-t="order_percent" class="hidden"><label class="label">{{ __('أعلى خصم (اختياري)') }} (⃁)</label><input name="max_discount" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بلا سقف') }}"></div>
        <div class="fd-sec">{{ __('الأصناف') }}</div>
        <div><label class="label">{{ __('ينطبق على') }}</label><select required name="scope" class="input" data-on-open onchange="promoScope(this.value)">@foreach (Promotion::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-s="categories" class="hidden sm:col-span-2"><label class="label">{{ __('التصنيفات') }}</label><div class="flex flex-wrap gap-2">@foreach ($categories as $c)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="category_ids[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach</div></div>
        <div data-s="products" class="sm:col-span-2">
            <label class="label">{{ __('الأصناف') }}</label>
            <input class="input mb-2 !py-1 text-sm" placeholder="{{ __('بحث…') }}" oninput="this.nextElementSibling.querySelectorAll('label').forEach(l => l.hidden = !l.textContent.toLowerCase().includes(this.value.toLowerCase()))">
            <div class="grid max-h-44 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">@foreach ($products as $pr)<label class="flex items-center gap-2 rounded px-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="product_ids[]" value="{{ $pr->id }}"> <span class="truncate">{{ $pr->name }}</span> <span class="ms-auto text-xs tabular-nums text-slate-400">{{ $f($pr->price) }}</span></label>@endforeach</div>
        </div>
        <div class="fd-sec">{{ __('الموعد والفروع') }}</div>
        <div><label class="label">{{ __('يبدأ') }}</label><input name="starts_at" type="datetime-local" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('ينتهي') }}</label><input name="ends_at" type="datetime-local" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الأيام') }}</label><div class="flex flex-wrap gap-2">@foreach (Promotion::WEEKDAYS as $i => $d)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="weekdays[]" value="{{ $i }}" checked> {{ __($d) }}</label>@endforeach</div></div>
        <div><label class="label">{{ __('من الساعة (اختياري)') }}</label><input name="time_from" type="time" class="input" dir="ltr"></div>
        <div><label class="label">{{ __('إلى الساعة') }}</label><input name="time_to" type="time" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الفروع') }}</label><div class="flex flex-wrap gap-2">@foreach ($branches as $b)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" checked> {{ $b->name }}</label>@endforeach</div></div>
        <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" checked> {{ __('مفعّل') }}</label>
        <p class="sm:col-span-2 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('العرض التلقائي يُطبَّق على كل سطر في نقطة البيع والمتجر الإلكتروني وطلبات الفواتير، وعرض الكود لا يُطبَّق إلا بعد إدخال كوده. إذا انطبق أكثر من عرض يُختار الأفضل للعميل بلا تراكم. السعر المعدّل يدويًا لا يأخذ عرضًا.'), __('العرض التلقائي يُطبَّق على كل سطر في المتجر الإلكتروني وطلبات الفواتير، وعرض الكود لا يُطبَّق إلا بعد إدخال كوده. إذا انطبق أكثر من عرض يُختار الأفضل للعميل بلا تراكم. السعر المعدّل يدويًا لا يأخذ عرضًا.')) }} {{ __('وخصم الفاتورة بكود يتوزع على الأصناف المشمولة التي ليس عليها عرض آخر، ولا يشمل الصنف بسعر نهائي.') }}</p>
    </x-form-dialog>
    <script>
        function promoType(t) {
            document.querySelectorAll('#dlg-promo [data-t]').forEach(el => el.classList.toggle('hidden', !el.dataset.t.split(' ').includes(t)));
            document.getElementById('valLabel').textContent = {percent: __('النسبة %'), amount: __('الخصم لكل وحدة') + ' (⃁)', fixed_price: __('سعر الوحدة في العرض') + ' (⃁)', order_percent: __('النسبة من الفاتورة %'), order_amount: __('الخصم من الفاتورة') + ' (⃁)'}[t] || __('القيمة');
            // خصم الفاتورة بكود فقط
            const ap = document.querySelector('#dlg-promo [name=apply]'), order = t.startsWith('order_');
            if (order && ap.value !== 'code') { ap.value = 'code'; promoApply('code'); }
            ap.querySelector('option[value=auto]').disabled = order;
        }
        function promoApply(a) { document.querySelectorAll('#dlg-promo [data-a]').forEach(el => el.classList.toggle('hidden', el.dataset.a !== a)); document.querySelector('#dlg-promo [name=code]').required = a === 'code'; }
        function promoCodeGen() {
            const abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', r = crypto.getRandomValues(new Uint8Array(8));
            document.querySelector('#dlg-promo [name=code]').value = Array.from(r, n => abc[n % abc.length]).join('');
        }
        function promoScope(s) { document.querySelectorAll('#dlg-promo [data-s]').forEach(el => el.classList.toggle('hidden', el.dataset.s !== s)); }
    </script>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => { document.getElementById('dlg-promo').showModal(); promoType(document.querySelector('#dlg-promo [name=type]').value); promoScope(document.querySelector('#dlg-promo [name=scope]').value); promoApply(document.querySelector('#dlg-promo [name=apply]').value); })</script>@endif
</x-layouts.app>
