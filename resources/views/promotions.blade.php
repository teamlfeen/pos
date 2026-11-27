@php
    use App\Models\Promotion;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $states = ['active' => ['ساري', 'badge-good'], 'scheduled' => ['مجدول', 'badge-warn'], 'expired' => ['منتهي', ''], 'paused' => ['موقوف', 'badge-bad']];
    $dt = fn ($v) => $v?->timezone($tz)->format('Y-m-d\TH:i');
@endphp
<x-layouts.app title="العروض الترويجية">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-promo', {is_active: 1, scope: 'products', type: 'percent', get_percent: 100})">+ عرض جديد</button></x-slot:actions>
    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat label="سارية الآن" :value="$counts['active'] ?? 0" tone="good" hint="تنطبق تلقائيًا في نقطة البيع" />
        <x-stat label="مجدولة" :value="$counts['scheduled'] ?? 0" hint="تبدأ لاحقًا" />
        <x-stat label="خصومات العروض" :value="$usage->sum('discount')" money :hint="$usage->sum('invoices').' فاتورة'" />
        <x-stat label="مبيعات بعروض" :value="$usage->sum('sales')" money hint="صافي السطور بعد الخصم" />
    </div>
    <div class="mb-4 flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800 w-fit">
        @foreach (['' => 'الكل'] + collect($states)->map(fn ($s) => $s[0])->all() as $k => $l)
            <a href="{{ route('promotions.index', array_filter(['state' => $k])) }}" @class(['rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => request('state', '') === $k, 'text-slate-500' => request('state', '') !== $k])>{{ $l }}@if ($k) <span class="tabular-nums text-xs text-slate-400">{{ $counts[$k] ?? 0 }}</span>@endif</a>
        @endforeach
    </div>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($promotions as $p)
            @php
                [$label, $cls] = $states[$p->state()];
                $u = $usage[$p->id] ?? null;
                $target = match ($p->scope) {
                    'all' => 'كل الأصناف',
                    'categories' => $categories->whereIn('id', $p->category_ids ?? [])->pluck('name')->join('، '),
                    default => $products->whereIn('id', $p->product_ids ?? [])->pluck('name')->join('، '),
                };
                $values = [
                    'name' => $p->name, 'type' => $p->type, 'value' => $p->type === 'bxgy' ? null : $p->value, 'buy_qty' => $p->buy_qty, 'get_qty' => $p->get_qty,
                    'get_percent' => $p->get_percent, 'min_qty' => $p->min_qty, 'scope' => $p->scope,
                    'product_ids[]' => array_map('strval', $p->product_ids ?? []), 'category_ids[]' => array_map('strval', $p->category_ids ?? []),
                    'branch_ids[]' => array_map('strval', $p->branch_ids ?? $branches->pluck('id')->all()), 'weekdays[]' => array_map('strval', $p->weekdays ?? range(0, 6)),
                    'time_from' => $p->time_from ? substr($p->time_from, 0, 5) : null, 'time_to' => $p->time_to ? substr($p->time_to, 0, 5) : null,
                    'starts_at' => $dt($p->starts_at), 'ends_at' => $dt($p->ends_at), 'is_active' => $p->is_active,
                ];
            @endphp
            <div class="card flex flex-col">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-bold">{{ $p->name }}</div>
                        <div class="mt-0.5 text-sm text-slate-600 dark:text-slate-300">{{ $p->summary() }}</div>
                    </div>
                    <span class="badge {{ $cls }} shrink-0">{{ $label }}</span>
                </div>
                <dl class="mt-3 space-y-1 text-xs text-slate-500">
                    <div class="flex gap-2"><dt class="w-14 shrink-0">على</dt><dd class="line-clamp-2 text-slate-700 dark:text-slate-300">{{ $target ?: '—' }}</dd></div>
                    <div class="flex gap-2"><dt class="w-14 shrink-0">الفترة</dt><dd class="tabular-nums">{{ $p->starts_at?->timezone($tz)->format('Y-m-d H:i') ?? 'من الآن' }} ← {{ $p->ends_at?->timezone($tz)->format('Y-m-d H:i') ?? 'مفتوح' }}</dd></div>
                    @if ($p->weekdays || $p->time_from)
                        <div class="flex gap-2"><dt class="w-14 shrink-0">التوقيت</dt><dd>{{ $p->weekdays ? collect($p->weekdays)->sort()->map(fn ($d) => Promotion::WEEKDAYS[$d])->join('، ') : 'كل الأيام' }}@if ($p->time_from) · <span class="tabular-nums" dir="ltr">{{ substr($p->time_from, 0, 5) }}–{{ substr($p->time_to, 0, 5) }}</span>@endif</dd></div>
                    @endif
                    <div class="flex gap-2"><dt class="w-14 shrink-0">الفروع</dt><dd>{{ $p->branch_ids ? $branches->whereIn('id', $p->branch_ids)->pluck('name')->join('، ') : 'كل الفروع' }}</dd></div>
                </dl>
                <div class="mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-3 text-xs dark:border-slate-800" style="margin-top: 1rem">
                    <span class="tabular-nums text-slate-500">{{ $u ? $u->invoices.' فاتورة · خصم '.$f($u->discount) : 'لم يُستخدم بعد' }}</span>
                    <span class="flex gap-1">
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="openForm('dlg-promo', {{ json_encode($values, JSON_UNESCAPED_UNICODE) }}, '{{ route('promotions.update', $p) }}')">تعديل</button>
                        <form method="POST" action="{{ route('promotions.toggle', $p) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ $p->is_active ? 'إيقاف' : 'تفعيل' }}</button></form>
                    </span>
                </div>
            </div>
        @empty
            <div class="card col-span-full py-10 text-center text-slate-500">لا توجد عروض{{ request('state') ? ' بهذه الحالة' : '' }}. أضف عرضًا ويُطبَّق تلقائيًا في نقطة البيع.</div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-promo" label="عرض" :action="route('promotions.store')" wide>
        <div class="sm:col-span-2"><label class="label">اسم العرض (يظهر للكاشير وفي الفاتورة)</label><input name="name" class="input" required maxlength="120" placeholder="مثال: خصم الشتاء على الإلكترونيات"></div>
        <div><label class="label">نوع العرض</label><select name="type" class="input" data-on-open onchange="promoType(this.value)">@foreach (Promotion::TYPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div data-t="value"><label class="label" id="valLabel">القيمة</label><input name="value" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
        <div data-t="bxgy" class="hidden grid grid-cols-3 gap-2 sm:col-span-2">
            <div><label class="label">اشترِ (X)</label><input name="buy_qty" type="number" min="1" class="input" dir="ltr"></div>
            <div><label class="label">واحصل على (Y)</label><input name="get_qty" type="number" min="1" class="input" dir="ltr"></div>
            <div><label class="label">خصم Y %</label><input name="get_percent" type="number" min="1" max="100" class="input" dir="ltr" placeholder="100 = مجانًا"></div>
        </div>
        <div data-t="value"><label class="label">أقل كمية (اختياري)</label><input name="min_qty" type="number" step="any" min="0" class="input" dir="ltr" placeholder="بالوحدة الأساسية"></div>
        <div><label class="label">ينطبق على</label><select name="scope" class="input" data-on-open onchange="promoScope(this.value)">@foreach (Promotion::SCOPES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
        <div data-s="categories" class="hidden sm:col-span-2"><label class="label">التصنيفات</label><div class="flex flex-wrap gap-2">@foreach ($categories as $c)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="category_ids[]" value="{{ $c->id }}"> {{ $c->name }}</label>@endforeach</div></div>
        <div data-s="products" class="sm:col-span-2">
            <label class="label">الأصناف</label>
            <input class="input mb-2 !py-1 text-sm" placeholder="بحث…" oninput="this.nextElementSibling.querySelectorAll('label').forEach(l => l.hidden = !l.textContent.toLowerCase().includes(this.value.toLowerCase()))">
            <div class="grid max-h-44 gap-1 overflow-y-auto rounded-xl border border-slate-200 p-2 sm:grid-cols-2 dark:border-slate-700">@foreach ($products as $pr)<label class="flex items-center gap-2 rounded px-1 text-sm hover:bg-slate-50 dark:hover:bg-slate-800"><input type="checkbox" name="product_ids[]" value="{{ $pr->id }}"> <span class="truncate">{{ $pr->name }}</span> <span class="ms-auto text-xs tabular-nums text-slate-400">{{ $f($pr->price) }}</span></label>@endforeach</div>
        </div>
        <div><label class="label">يبدأ</label><input name="starts_at" type="datetime-local" class="input" dir="ltr"></div>
        <div><label class="label">ينتهي</label><input name="ends_at" type="datetime-local" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">الأيام</label><div class="flex flex-wrap gap-2">@foreach (Promotion::WEEKDAYS as $i => $d)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="weekdays[]" value="{{ $i }}" checked> {{ $d }}</label>@endforeach</div></div>
        <div><label class="label">من الساعة (اختياري)</label><input name="time_from" type="time" class="input" dir="ltr"></div>
        <div><label class="label">إلى الساعة</label><input name="time_to" type="time" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label">الفروع</label><div class="flex flex-wrap gap-2">@foreach ($branches as $b)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="branch_ids[]" value="{{ $b->id }}" checked> {{ $b->name }}</label>@endforeach</div></div>
        <label class="sm:col-span-2 flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" checked> مفعّل</label>
        <p class="sm:col-span-2 text-xs text-slate-500">يطبق تلقائيًا على كل سطر في نقطة البيع وطلبات الفواتير؛ إذا انطبق أكثر من عرض يُختار الأفضل للعميل بدون تراكم. السعر المعدّل يدويًا لا يأخذ عرضًا.</p>
    </x-form-dialog>
    <script>
        function promoType(t) {
            document.querySelectorAll('#dlg-promo [data-t]').forEach(el => el.classList.toggle('hidden', (el.dataset.t === 'bxgy') !== (t === 'bxgy')));
            document.getElementById('valLabel').textContent = {percent: 'النسبة %', amount: 'الخصم لكل وحدة (⃁)', fixed_price: 'سعر الوحدة في العرض (⃁)'}[t] || 'القيمة';
        }
        function promoScope(s) { document.querySelectorAll('#dlg-promo [data-s]').forEach(el => el.classList.toggle('hidden', el.dataset.s !== s)); }
    </script>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => { document.getElementById('dlg-promo').showModal(); promoType(document.querySelector('#dlg-promo [name=type]').value); promoScope(document.querySelector('#dlg-promo [name=scope]').value); })</script>@endif
</x-layouts.app>
