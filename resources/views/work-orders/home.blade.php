{{-- الصيانة المنزلية (TAS-3953): الأجهزة وخدماتها وأقل خدمة، وأقل مبلغ للزيارة، وأوقات الزيارة، ومناطق الخدمة ورسومها --}}
@php $f = fn ($v) => number_format((float) $v, 2); $on = collect($settings['devices'])->keyBy('category_id'); @endphp
<x-layouts.app :title="__('الصيانة المنزلية')">
    <x-slot:actions>
        <a href="{{ route('work-orders.index') }}" class="btn btn-ghost">{{ __('أوامر الشغل') }}</a>
        @if ($link)<a href="{{ $link }}" target="_blank" class="btn btn-ghost">{{ __('صفحة طلب الخدمة') }} ↗</a>@endif
    </x-slot:actions>

    @unless ($center)
        <div class="card mx-auto max-w-2xl">
            <h2 class="text-lg font-bold">{{ __('ابدأ الصيانة المنزلية') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('يطلب العميل من متجرك صيانة مكيفه أو غسالته أو ثلاجته: يختار الجهاز والخدمة والعدد، ويحدد موقعه وموعده، ويرى السعر قبل الإرسال. ويصلك الطلب أمر شغل تسنده إلى فني وتتابعه حتى الفاتورة والضمان.') }}</p>
            <form method="POST" action="{{ route('work-orders.home.create') }}" class="mt-4 flex flex-wrap items-end gap-2">
                @csrf
                <div class="min-w-0 flex-1"><label class="label" for="hsBranch">{{ __('الفرع الذي يخرج منه الفنيون') }}</label><select id="hsBranch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
                <button class="btn btn-primary">{{ __('إنشاء مركز الصيانة المنزلية') }}</button>
            </form>
        </div>
    @else
        <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
            <x-stat :label="__('الأجهزة المفعّلة')" :value="count($settings['devices'])" />
            <x-stat :label="__('مناطق الخدمة')" :value="count($settings['zones'])" />
            <x-stat :label="__('أقل مبلغ للزيارة')" :value="$f($settings['min_visit'])" />
            <x-stat :label="__('زيارات اليوم')" :value="$today" />
        </div>
        <form method="POST" action="{{ route('work-orders.home.save') }}" class="space-y-4">
            @csrf @method('PUT')
            <section class="card">
                <h2 class="text-lg font-bold">{{ __('الأجهزة والخدمات') }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ __('كل جهاز تصنيف، وخدماته أصناف من نوع «خدمة» فيه بسعرها ومدة ضمانها (غسيل، وتعبئة فريون، وفحص عطل، وتركيب…). أقل خدمة تُضاف تلقائيًا لمن يختار الجهاز بلا خدمة.') }} <a href="{{ route('products') }}" class="underline">{{ __('الأصناف') }}</a></p>
                <div class="overflow-x-auto">
                    <table class="table">
                        <thead><tr><th class="w-10"></th><th>{{ __('الجهاز') }}</th><th>{{ __('أقل خدمة للزيارة') }}</th><th>{{ __('الخدمات وأسعارها') }}</th></tr></thead>
                        <tbody>
                        @php $i = 0; @endphp
                        @forelse ($categories->filter(fn ($c) => isset($services[$c->id])) as $c)
                            @php $list = $services[$c->id]; $row = $on[$c->id] ?? null; @endphp
                            <tr>
                                <td><input type="hidden" name="devices[{{ $i }}][category_id]" value="{{ $c->id }}"><input type="checkbox" name="devices[{{ $i }}][on]" value="1" aria-label="{{ $c->name }}" @checked($row)></td>
                                <td class="font-semibold">{{ $c->name }}</td>
                                <td><select name="devices[{{ $i }}][base_product_id]" class="input min-w-64 !py-1 text-sm">@foreach ($list as $p)<option value="{{ $p->id }}" @selected(($row['base_product_id'] ?? null) === $p->id)>{{ $p->name }} — {{ $f($p->price) }}</option>@endforeach</select></td>
                                <td class="text-sm text-slate-600 dark:text-slate-300">{{ $list->map(fn ($p) => $p->name.' '.$f($p->price).($p->warranty_months ? ' ('.__('ضمان :n شهر', ['n' => $p->warranty_months]).')' : ''))->join('، ') }}</td>
                            </tr>
                            @php $i++; @endphp
                        @empty
                            <tr><td colspan="4" class="py-6 text-center text-slate-500">{{ __('لا خدمات بعد: أضف أصنافًا من نوع «خدمة» في تصنيفات الأجهزة.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('خصم العدد (مثل 3 مكيفات فأكثر) من «العروض» بنوع «خصم بالكمية (شرائح)» على تصنيف الجهاز أو خدماته، ويظهر للعميل في السعر قبل الإرسال.') }} <a href="{{ route('promotions.index') }}" class="underline">{{ __('العروض') }}</a></p>
            </section>

            <section class="card">
                <h2 class="text-lg font-bold">{{ __('الزيارة ومواعيدها') }}</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div><label class="label" for="hsMin">{{ __('أقل مبلغ للزيارة') }} (⃁)</label><input id="hsMin" name="min_visit" type="number" step="0.01" min="0" class="input" dir="ltr" value="{{ old('min_visit', $settings['min_visit'] ?: '') }}" placeholder="0"><p class="mt-1 text-xs text-slate-500">{{ __('إذا قلّ الطلب عنه يُضاف الفرق «تكملة أقل مبلغ للزيارة».') }}</p></div>
                    <div><label class="label" for="hsFrom">{{ __('من الساعة') }}</label><input id="hsFrom" name="booking[from]" type="time" class="input" dir="ltr" value="{{ old('booking.from', $booking['from']) }}" required></div>
                    <div><label class="label" for="hsTo">{{ __('إلى الساعة') }}</label><input id="hsTo" name="booking[to]" type="time" class="input" dir="ltr" value="{{ old('booking.to', $booking['to']) }}" required></div>
                    <div><label class="label" for="hsSlot">{{ __('مدة الزيارة') }}</label><select id="hsSlot" name="booking[slot]" class="input">@foreach ([30 => __('30 دقيقة'), 60 => __('ساعة'), 90 => __('ساعة ونصف'), 120 => __('ساعتان'), 180 => __('3 ساعات'), 240 => __('4 ساعات')] as $m => $label)<option value="{{ $m }}" @selected((int) $booking['slot'] === $m)>{{ $label }}</option>@endforeach</select></div>
                    <div><label class="label" for="hsCap">{{ __('الفرق في الوقت نفسه') }}</label><input id="hsCap" name="booking[capacity]" type="number" min="1" max="50" class="input" dir="ltr" value="{{ old('booking.capacity', $booking['capacity']) }}" required></div>
                    <div class="sm:col-span-2 lg:col-span-3"><span class="label">{{ __('أيام الزيارة') }}</span><div class="flex flex-wrap gap-2">@foreach (\App\Models\Promotion::WEEKDAYS as $d => $name)<label class="flex items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1 text-sm dark:border-slate-700"><input type="checkbox" name="booking[days][]" value="{{ $d }}" @checked(in_array($d, array_map('intval', $booking['days']), true))> {{ __($name) }}</label>@endforeach</div></div>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2 lg:col-span-4"><input type="hidden" name="booking[on]" value="0"><input type="checkbox" name="booking[on]" value="1" @checked($booking['on'])> {{ __('استقبال الطلبات من المتجر') }}</label>
                </div>
            </section>

            {{-- مناطق الخدمة على الخريطة (محرر مناطق التوصيل نفسه): دائرة حول المركز أو مضلع، ولكل منطقة رسوم زيارتها --}}
            <section class="card" data-zone-editor data-shop='@json($origin)'>
                <h2 class="text-lg font-bold">{{ __('مناطق الخدمة') }}</h2>
                <p class="mb-3 text-sm text-slate-500">{{ __('حدد موقع المركز، ثم أضف المناطق التي يصلها الفنيون: دائرة حوله أو حي ترسمه على الخريطة، ولكل منطقة رسوم زيارتها. العميل يحدد موقعه، ويُرفض الطلب خارجها. بلا مناطق يُقبل أي موقع بلا رسوم زيارة.') }}</p>
                <input type="hidden" name="lat" value="{{ old('lat', $origin['lat'] ?? null) }}" data-shop-lat>
                <input type="hidden" name="lng" value="{{ old('lng', $origin['lng'] ?? null) }}" data-shop-lng>
                <input type="hidden" name="zones" value="{{ old('zones', json_encode($settings['zones'], JSON_UNESCAPED_UNICODE)) }}" data-zones>
                <div class="mb-2">@include('partials.map-search')</div>
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="shop">{{ __('حدد موقع المركز') }}</button>
                    <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="circle">{{ __('+ دائرة حول المركز') }}</button>
                    <button type="button" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-zone-act="polygon">{{ __('+ رسم منطقة') }}</button>
                    <button type="button" class="btn btn-ghost text-sm" data-zone-act="fit">{{ __('عرض كل المناطق') }}</button>
                    <span class="text-xs text-slate-500" data-zone-hint></span>
                </div>
                <div class="isolate h-80 overflow-hidden rounded-xl border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800" data-zone-map></div>
                <div class="mt-3 space-y-2" data-zone-list></div>
                <p class="mt-2 hidden text-sm text-slate-500" data-zone-empty>{{ __('لا مناطق: يُقبل أي موقع بلا رسوم زيارة.') }}</p>
            </section>
            <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
    @endunless
</x-layouts.app>
