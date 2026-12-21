{{-- «الشحن والتوصيل» قسم مستقل للمنشأة (TAS-3723): شركات المنصة بسعر التاجر، ومناطق التوصيل وشركات كل منطقة --}}
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $kg = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $on = $catalog->filter(fn ($c) => ($mine[$c->code] ?? null)?->is_active);
@endphp
<x-layouts.app :title="__('الشحن والتوصيل')" :subtitle="__('شركات الشحن التي تتعامل معها وأسعارها لعملائك، ومناطق التوصيل وشركات كل منطقة.')">
    <x-slot:actions>
        @if ($store)<a href="{{ route('online-stores.shipping', $store) }}" class="btn btn-ghost">{{ __('الاستلام وحسابك لدى شركة') }}</a>@endif
        <a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost">{{ __('محفظة المدفوعات') }}</a>
    </x-slot:actions>

    <nav class="mb-4 flex gap-1 border-b border-slate-200 dark:border-slate-800" data-shipping-tabs>
        @foreach (['carriers' => __('شركات الشحن'), 'zones' => __('مناطق التوصيل')] as $k => $label)
            <a href="{{ route($k === 'zones' ? 'shipping.zones' : 'shipping.index', $store ? ['store' => $store->public_id] : []) }}" @class(['-mb-px border-b-2 px-4 py-2 text-sm font-semibold', 'border-slate-900 dark:border-white' => $tab === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $tab !== $k])>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($stores->isEmpty())
        <div class="card text-sm text-slate-600 dark:text-slate-300" data-no-store>{{ __('أنشئ متجرًا إلكترونيًا أولًا: شركات الشحن ومناطق التوصيل تظهر لعملائه في إتمام الطلب.') }} <a href="{{ route('online-stores.index') }}" class="underline">{{ __('المتاجر') }}</a></div>
    @elseif ($tab === 'carriers')
        <div class="mb-4 grid gap-3 sm:grid-cols-3">
            <x-stat :label="__('شركات مفعّلة')" :value="$on->count()" />
            <x-stat :label="__('متاحة من المنصة')" :value="$catalog->count()" />
            <x-stat :label="__('متاجر تشملها')" :value="$stores->count()" />
        </div>
        @unless ($ready)
            <div class="mb-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200" data-not-ready>{{ __('الشحن عبر المنصة غير متاح الآن، فلا تظهر الشركات لعملائك حتى يعود.') }}</div>
        @endunless
        <section class="card overflow-x-auto p-0" data-catalog>
            <table class="table">
                <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('سعرك للعميل') }}</th><th>{{ __('تكلفة الشحنة عليك') }}</th><th>{{ __('ربحك') }}</th><th>{{ __('مدة التوصيل') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($catalog as $c)
                        @php
                            $row = $mine[$c->code] ?? null;
                            $active = $row && $row->is_active && $row->fromCatalog();
                            $price = $active ? (float) $row->base_fee : (float) $c->price;
                            $perKg = $active ? (float) $row->per_kg : (float) $c->price_per_kg;
                            $profit = $price - (float) $c->cost;
                        @endphp
                        <tr data-carrier-row="{{ $c->code }}">
                            <td class="whitespace-nowrap"><div class="font-semibold">{{ $c->name() }}</div>
                                <div class="text-xs text-slate-500">{{ __('حتى :w كجم', ['w' => $kg($c->base_weight)]) }}@if ($active && ($cc = $row->settings['cities'] ?? [])) · {{ count($cc) > 3 ? __(':list +:n', ['list' => implode('، ', array_map([\App\Support\SaudiCities::class, 'label'], array_slice($cc, 0, 3))), 'n' => count($cc) - 3]) : implode('، ', array_map([\App\Support\SaudiCities::class, 'label'], $cc)) }}@endif</div></td>
                            <td class="whitespace-nowrap tabular-nums"><bdi class="font-semibold">{{ $f($price) }}</bdi> <x-sar />@if ($perKg)<div class="text-xs text-slate-500">+ <bdi>{{ $f($perKg) }}</bdi> {{ __('لكل كجم زائد') }}</div>@endif
                                @if ($active && $row->free_over !== null)<div class="text-xs text-slate-500">{{ __('مجاني فوق :amount', ['amount' => $f($row->free_over)]) }}</div>@endif
                                @unless ($active)<div class="text-xs text-slate-500">{{ __('السعر المقترح') }}</div>@endunless</td>
                            <td class="whitespace-nowrap tabular-nums"><bdi>{{ $f($c->cost) }}</bdi> <x-sar />@if ((float) $c->cost_per_kg)<div class="text-xs text-slate-500">+ <bdi>{{ $f($c->cost_per_kg) }}</bdi> {{ __('لكل كجم زائد') }}</div>@endif</td>
                            <td class="whitespace-nowrap tabular-nums"><bdi @class(['font-semibold', 'text-rose-600 dark:text-rose-400' => $profit < 0])>{{ $f($profit) }}</bdi></td>
                            <td class="whitespace-nowrap text-sm">{{ ($active ? $row->eta : null) ?: ($c->eta ?: '—') }}</td>
                            <td class="whitespace-nowrap">@if ($active)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@if ($row->platformStopped()) <span class="badge badge-bad">{{ __('أوقفتها المنصة') }}</span>@endif @else<span class="badge">{{ __('غير مفعّلة') }}</span>@endif</td>
                            <td class="whitespace-nowrap text-end text-sm">
                                @php $vals = ['price' => $price, 'price_per_kg' => $perKg, 'free_over' => $active ? $row->free_over : null, 'eta' => ($active ? $row->eta : null) ?? $c->eta, 'cities' => $active ? ($row->settings['cities'] ?? []) : []]; @endphp
                                <button type="button" @class(['btn !py-1', 'btn-primary' => ! $active, 'btn-ghost' => $active]) onclick="carrierDialog({{ Js::from($c->name()) }}, {{ Js::from($vals) }}, '{{ route('shipping.carriers.update', $c) }}', {{ Js::from(['cost' => (float) $c->cost, 'active' => $active]) }})">{{ $active ? __('تعديل') : __('تفعيل') }}</button>
                                @if ($active)<form method="POST" action="{{ route('shipping.carriers.destroy', $c) }}" class="inline" onsubmit="return confirm(@js(__('إيقاف :name؟ لا تظهر لعملائك، والشحنات القائمة تكمل.', ['name' => $c->name()])))">@csrf @method('DELETE')<button class="ms-2 text-rose-600 underline dark:text-rose-400">{{ __('إيقاف') }}</button></form>@endif
                            </td>
                        </tr>
                    @empty
                        <x-empty-row cols="7" compact>{{ __('لا توجد شركات شحن من المنصة الآن. تظهر هنا حين تتيحها المنصة.') }}</x-empty-row>
                    @endforelse
                </tbody>
            </table>
        </section>
        <p class="mt-2 text-xs leading-5 text-slate-500">{{ __('يرى العميل الشركات المفعّلة بسعرك عند إتمام الطلب، وتُخصم تكلفة كل شحنة من محفظة مدفوعاتك عند إنشاء البوليصة، وتُرد إذا أُلغيت. التفعيل يشمل كل متاجرك، ولكل منطقة توصيل أن تختار شركاتها.') }}</p>

        @if ($ownRows->isNotEmpty())
            <section class="card mt-5" data-own-carriers>
                <h2 class="font-bold">{{ __('شركات مربوطة بحسابك لدى الشركة') }}</h2>
                <ul class="mt-2 divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @foreach ($ownRows as $o)
                        <li class="flex flex-wrap items-center gap-2 py-2"><span class="font-medium">{{ $o->displayName() }}</span><span class="text-xs text-slate-500">{{ $o->store?->name }}</span><a href="{{ route('online-stores.shipping', $o->store) }}#carriers" class="ms-auto underline">{{ __('إدارتها') }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        <x-form-dialog id="dlg-ship" :label="__('شركة شحن')" :action="'#'">
            <div class="sm:col-span-2 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60" data-cost-note></div>
            <div><label class="label" for="sh-price">{{ __('سعرك للعميل') }}</label><input id="sh-price" name="price" type="number" step="0.01" min="0" class="input" dir="ltr" required oninput="shipProfit(this.form)"><p class="mt-1 text-xs" data-profit></p></div>
            <div><label class="label" for="sh-kg">{{ __('لكل كجم زائد') }}</label><input id="sh-kg" name="price_per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
            <div><label class="label" for="sh-free">{{ __('شحن مجاني فوق') }}</label><input id="sh-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بلا') }}"></div>
            <div><label class="label" for="sh-eta">{{ __('مدة التوصيل') }}</label><input id="sh-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثل: 1–3 أيام') }}"></div>
            @include('partials.city-picker', ['id' => 'sh-cities', 'label' => __('مدن التغطية (اختياري)'), 'empty' => __('كل المدن التي تصلها الشركة.'), 'hint' => __('اتركها فارغة لتظهر الشركة لكل العناوين.')])
        </x-form-dialog>
        <script>
            function carrierDialog(name, vals, url, info) {
                const d = document.getElementById('dlg-ship');
                d.dataset.label = name; d.dataset.cost = info.cost;
                openForm('dlg-ship', vals, url);
                d.querySelector('[data-title]').textContent = (info.active ? __('تعديل :label') : __('تفعيل :label')).replace(':label', name);
                d.querySelector('[data-cost-note]').textContent = __('تكلفة الشحنة عليك :cost ر.س (سعر المنصة)، وسعرك للعميل تختاره أنت.').replace(':cost', Number(info.cost).toFixed(2));
                shipProfit(d.querySelector('form'));
            }
            function shipProfit(form) {
                const p = parseFloat(form.price.value), c = parseFloat(form.closest('dialog').dataset.cost || 0), el = form.querySelector('[data-profit]');
                if (isNaN(p)) { el.textContent = ''; return; }
                el.textContent = (p - c < 0 ? __('خسارة :amount ر.س في كل شحنة') : __('ربحك :amount ر.س في كل شحنة')).replace(':amount', Math.abs(p - c).toFixed(2));
                el.className = 'mt-1 text-xs ' + (p - c < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-500');
            }
        </script>
    @else
        @if ($stores->count() > 1)
            <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" data-store-pick><span class="text-slate-500">{{ __('المتجر') }}</span>
                @foreach ($stores as $st)<a href="{{ route('shipping.zones', ['store' => $st->public_id]) }}" @class(['rounded-full border px-3 py-1', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $store?->id === $st->id, 'border-slate-200 dark:border-slate-700' => $store?->id !== $st->id])>{{ $st->name }}</a>@endforeach
            </div>
        @endif
        @if ($store)
            @include('online-store-zones', ['store' => $store, 'zoneCarriers' => $storeCarriers, 'zoneTo' => 'shipping'])
        @endif
    @endif
</x-layouts.app>
