@php
    $icons = [
        'dine_in' => 'M4 10h16M6 10v10M18 10v10M8 6h8',
        'pickup' => 'M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2',
        'curbside' => 'M5 16h14v-4l-2-5H7l-2 5zM5 16v2M19 16v2M8 13h.01M16 13h.01',
        'delivery' => 'M3 6h11v10H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
    ];
    $hints = [
        'dine_in' => 'الزبون داخل المطعم يطلب من جواله ويختار طاولته، أو يطلب بلا طاولة. وطلب الطاولة برمزها يبقى كما هو في صفحة الطاولات.',
        'pickup' => 'يطلب الزبون ويأتي ليستلم من الكاونتر، ويختار «في أقرب وقت» أو وقتًا محددًا اليوم.',
        'curbside' => 'يكتب الزبون نوع سيارته ولونها ولوحتها وموقع الوقوف، فيوصل الموظف الطلب إليه.',
        'delivery' => 'يكتب الزبون عنوانه ويرسل موقعه من الجوال، ورسوم التوصيل تُضاف إلى طلبه.',
    ];
@endphp
<x-layouts.app :title="__('المنيو الإلكتروني')">
    <x-slot:subtitle>{{ __('قائمة طعام لكل فرع برابط ورمز QR، يتصفحها الزبون من جواله ويطلب منها بالطريقة التي توفرها: محلي، أو استلام، أو من السيارة، أو توصيل.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="sr-only" for="mBranch">{{ __('الفرع') }}</label>
                <select id="mBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
                </select>
            </form>
        @endif
        @if ($branch && $addon)<a href="{{ route('menu-settings.layout', ['branch' => $branch->id]) }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-menu-layout-link>{{ __('أقسام المنيو ومنتجاته') }}</a>@endif
        @if ($branch && $addon)<a href="{{ route('menu-settings.design') }}" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-menu-design-link>{{ __('تصميم المنيو') }}</a>@endif
        @if ($branch && $addon)<a href="{{ $branch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-primary">{{ __('فتح المنيو') }} ↗</a>@endif
    </x-slot:actions>

    @if (! $addon || ! $branch)
        {{-- بلا نشاط مطعم: خطوات التفعيل بدل أن تختفي الصفحة --}}
        <section class="card mx-auto max-w-2xl">
            <h2 class="text-lg font-bold">{{ __('فعّل المنيو الإلكتروني في خطوتين') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('المنيو الإلكتروني جزء من وضع المطعم والمقهى، ويعمل في الفروع التي نشاطها «مطاعم».') }}</p>
            <ol class="mt-4 space-y-3">
                <li class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                    <span @class(['grid size-7 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $addon, 'bg-slate-100 dark:bg-slate-800' => ! $addon])>{{ $addon ? '✓' : '1' }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ __('فعّل إضافة «المطعم والمقهى»') }}</div>
                        <p class="text-sm text-slate-500">{{ __('فيها الطاولات وشاشة المطبخ والمنيو الإلكتروني.') }}</p>
                    </div>
                    @unless ($addon)<a href="{{ route('addons.index') }}" class="btn btn-ghost shrink-0">{{ __('الإضافات') }}</a>@endunless
                </li>
                <li class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                    <span @class(['grid size-7 shrink-0 place-items-center rounded-full text-sm font-bold', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' => (bool) $branch, 'bg-slate-100 dark:bg-slate-800' => ! $branch])>{{ $branch ? '✓' : '2' }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ __('اجعل نشاط الفرع «مطاعم»') }}</div>
                        <p class="text-sm text-slate-500">{{ __('من صفحة الفروع، اختر للفرع نشاطًا من فئة المطاعم والمقاهي.') }}</p>
                    </div>
                    @unless ($branch)<a href="{{ route('branches.index') }}" class="btn btn-ghost shrink-0">{{ __('الفروع') }}</a>@endunless
                </li>
            </ol>
        </section>
    @else
        @php $on = collect($settings)->filter(fn ($m) => $m['on'])->keys(); @endphp
        <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
            <form method="POST" action="{{ route('menu-settings.update', $branch) }}" class="min-w-0 space-y-4" id="menuForm">
                @csrf @method('PUT')
                <section class="card">
                    <div class="mb-1 flex flex-wrap items-center gap-2">
                        <h2 class="text-lg font-bold">{{ __('طرق الطلب') }}</h2>
                        <span @class(['badge', 'badge-success' => $on->isNotEmpty()])>{{ $on->isNotEmpty() ? __('الطلب متاح') : __('للعرض فقط') }}</span>
                    </div>
                    <p class="mb-4 text-sm text-slate-500">{{ __('فعّل ما يوفره الفرع. يختار الزبون الطريقة أولًا ثم الأصناف، ويصل طلبه إلى نقطة البيع («الطاولات» ← طلبات الضيوف) لتأكيده، ثم إلى المطبخ بنوعه.') }}</p>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach (\App\Services\MenuOrdering::METHODS as $m => $label)
                            @php $s = $settings[$m]; @endphp
                            <fieldset class="rounded-xl border border-slate-200 p-4 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white" data-method="{{ $m }}">
                                <legend class="sr-only">{{ __($label) }}</legend>
                                <label class="flex cursor-pointer items-start gap-3">
                                    <svg class="mt-0.5 size-6 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icons[$m] }}"/></svg>
                                    <span class="min-w-0 flex-1"><span class="block font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hints[$m]) }}</span></span>
                                    <input type="hidden" name="ordering[{{ $m }}][on]" value="0">
                                    <input type="checkbox" name="ordering[{{ $m }}][on]" value="1" class="mt-1 size-5 shrink-0" @checked(old("ordering.$m.on", $s['on'])) data-toggle>
                                </label>
                                <div class="mt-3 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 dark:border-slate-800" data-conds>
                                    <div>
                                        <label class="label" for="min-{{ $m }}">{{ $m === 'delivery' ? __('مدة التوصيل (دقيقة)') : __('مدة التحضير (دقيقة)') }}</label>
                                        <input id="min-{{ $m }}" type="number" name="ordering[{{ $m }}][minutes]" min="0" max="240" class="input" dir="ltr" inputmode="numeric" value="{{ old("ordering.$m.minutes", $s['minutes']) }}">
                                    </div>
                                    @if ($m === 'pickup')
                                        <label class="flex items-end gap-2 pb-2 text-sm"><input type="hidden" name="ordering[pickup][schedule]" value="0"><input type="checkbox" name="ordering[pickup][schedule]" value="1" @checked(old('ordering.pickup.schedule', $s['schedule']))> {{ __('يختار الزبون وقت الاستلام') }}</label>
                                    @elseif ($m === 'dine_in')
                                        <p class="self-end pb-2 text-xs text-slate-500">{{ $tables ? __(':n طاولة يختار منها الزبون', ['n' => $tables]) : __('لا طاولات في الفرع: يطلب الزبون بلا طاولة.') }} <a href="{{ route('restaurant.tables.index', ['branch' => $branch->id]) }}" class="underline">{{ __('الطاولات') }}</a></p>
                                    @elseif ($m === 'delivery')
                                        <div>
                                            <label class="label" for="dFee">{{ __('رسوم التوصيل') }}</label>
                                            <input id="dFee" type="number" step="0.01" min="0" max="500" name="ordering[delivery][fee]" class="input" dir="ltr" inputmode="decimal" value="{{ old('ordering.delivery.fee', $s['fee'] ?: '') }}" placeholder="0.00">
                                        </div>
                                        <div>
                                            <label class="label" for="dMin">{{ __('الحد الأدنى للطلب') }}</label>
                                            <input id="dMin" type="number" step="0.01" min="0" max="10000" name="ordering[delivery][min]" class="input" dir="ltr" inputmode="decimal" value="{{ old('ordering.delivery.min', $s['min'] ?: '') }}" placeholder="0.00">
                                        </div>
                                        <div>
                                            <label class="label" for="dArea">{{ __('منطقة التوصيل') }}</label>
                                            <input id="dArea" name="ordering[delivery][area]" maxlength="200" class="input" value="{{ old('ordering.delivery.area', $s['area']) }}" placeholder="{{ __('مثل: أحياء شمال الرياض') }}">
                                        </div>
                                    @endif
                                </div>
                            </fieldset>
                        @endforeach
                    </div>
                    @if ($errors->any())<p class="mt-3 text-sm text-red-600">{{ $errors->first() }}</p>@endif
                    <div class="mt-4 flex items-center gap-3">
                        <button class="btn btn-primary">{{ __('حفظ طرق الطلب') }}</button>
                        <span class="text-xs text-slate-500">{{ __('طلبات المنيو تنتظر تأكيد الكاشير لأنها غير مدفوعة.') }}</span>
                    </div>
                </section>
            </form>

            <aside class="space-y-4">
                {{-- رابط القائمة ورمزها --}}
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('رابط منيو «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="flex items-center gap-2">
                        <label class="sr-only" for="mUrl">{{ __('رابط المنيو') }}</label>
                        <input id="mUrl" class="input min-w-0 flex-1 !py-1.5 text-sm" dir="ltr" readonly value="{{ $branch->menuUrl() }}" onfocus="this.select()">
                        <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('mUrl').value).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('ضعه في حسابات التواصل وخرائط Google، واطبع رمزه على الواجهة والكاونتر.') }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="{{ $branch->menuUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('فتح المنيو') }}</a>
                        <a href="{{ route('restaurant.tables.qr', ['branch' => $branch->id, 'menu' => 1]) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة رمز QR') }}</a>
                    </div>
                    <form method="POST" action="{{ route('restaurant.tables.menu-qr.renew', ['branch' => $branch->id]) }}" onsubmit="return confirm(@js(__('تجديد رابط القائمة؟ يتوقف الرابط المنشور والرمز المطبوع الحاليان.')))">@csrf<button class="text-xs text-slate-500 underline-offset-4 hover:underline">{{ __('تجديد الرابط') }}</button></form>
                </section>
                {{-- طلبات اليوم من المنيو --}}
                <section class="card">
                    <h2 class="mb-2 font-bold">{{ __('طلبات المنيو اليوم') }}</h2>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        @foreach (\App\Services\MenuOrdering::METHODS as $m => $label)
                            <div class="rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60"><dt class="text-xs text-slate-500">{{ __($label) }}</dt><dd class="text-lg font-bold tabular-nums">{{ $today[$m] ?? 0 }}</dd></div>
                        @endforeach
                    </dl>
                </section>
                <section class="card space-y-2 text-sm">
                    <h2 class="font-bold">{{ __('روابط مرتبطة') }}</h2>
                    <a href="{{ route('menu-settings.layout', ['branch' => $branch->id]) }}" class="block hover:underline">{{ __('أقسام المنيو ومنتجاته وساعات الطلب') }}</a>
                    <a href="{{ route('restaurant.tables.index', ['branch' => $branch->id]) }}" class="block hover:underline">{{ __('الطاولات ورموزها ووقت الدفع') }}</a>
                    <a href="{{ route('restaurant.stations.index') }}" class="block hover:underline">{{ __('أقسام المطبخ') }}</a>
                    <a href="{{ route('domains.index') }}#domain-menu" class="block hover:underline">{{ __('نطاق خاص للمنيو') }}</a>
                    <a href="{{ route('menu-settings.design') }}" class="block hover:underline">{{ __('تصميم المنيو: القالب والغلاف والألوان والخطوط') }}</a>
                    <a href="{{ route('appearance.index') }}" class="block hover:underline">{{ __('ألوان المنيو وشكله') }}</a>
                </section>
            </aside>
        </div>
        <script>
            // شروط الطريقة تظهر فقط وهي مفعّلة
            document.querySelectorAll('#menuForm [data-method]').forEach(f => {
                const t = f.querySelector('[data-toggle]'), c = f.querySelector('[data-conds]');
                const sync = () => c.classList.toggle('hidden', !t.checked);
                t.addEventListener('change', sync); sync();
            });
        </script>
    @endif
</x-layouts.app>
