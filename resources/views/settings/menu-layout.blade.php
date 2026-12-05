{{-- أقسام المنيو ومنتجاته لكل فرع (TAS-2947): المنيو الافتراضي، أو منيو خاص بالفرع بإخفاء وترتيب وسعر وساعات --}}
@php
    $target = $branch?->id ?? 'default';
    $hiddenC = array_flip($layout['hidden_categories']);
    $hiddenP = array_flip($layout['hidden_products']);
    $rank = array_flip($layout['order']);
    $h = $layout['hours'];
    $locked = $branch && ! $custom;
@endphp
<x-layouts.app :title="__('أقسام المنيو ومنتجاته')">
    <x-slot:subtitle>{{ __('المنيو الافتراضي يأخذه كل فرع بلا منيو خاص. ولكل فرع أن يخفي أقسامًا أو منتجات، ويرتب الأقسام، ويضع سعره الخاص وساعات الطلب.') }}</x-slot:subtitle>
    <x-slot:actions>
        <form method="GET" class="flex items-center gap-2">
            <label class="sr-only" for="lBranch">{{ __('المنيو') }}</label>
            <select id="lBranch" name="branch" class="input !py-1.5" onchange="this.form.submit()" data-layout-target>
                <option value="default" @selected(! $branch)>{{ __('المنيو الافتراضي') }}</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch?->id)>{{ $b->name }}</option>@endforeach
            </select>
        </form>
        <a href="{{ route('menu-settings.index', $branch ? ['branch' => $branch->id] : []) }}" class="btn btn-ghost">{{ __('المنيو الإلكتروني') }}</a>
    </x-slot:actions>

    <div class="grid gap-6 xl:grid-cols-[1fr_22rem]">
        <form method="POST" action="{{ route('menu-settings.layout.save') }}" class="min-w-0 space-y-4" id="layoutForm" data-layout-form>
            @csrf @method('PUT')
            <input type="hidden" name="branch" value="{{ $target }}">

            @if ($branch)
                <section class="card space-y-3">
                    <h2 class="font-bold">{{ __('منيو «:b»', ['b' => $branch->name]) }}</h2>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white">
                            <input type="radio" name="mode" value="default" class="mt-1" @checked(! $custom) data-mode>
                            <span><b class="block">{{ __('يتبع المنيو الافتراضي') }}</b><span class="text-sm text-slate-500">{{ __('أي تعديل في الافتراضي يظهر في هذا الفرع.') }}</span></span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-800 dark:has-[:checked]:border-white">
                            <input type="radio" name="mode" value="custom" class="mt-1" @checked($custom) data-mode>
                            <span><b class="block">{{ __('منيو خاص بالفرع') }}</b><span class="text-sm text-slate-500">{{ __('يبدأ من الافتراضي، وتعديله لا يغيّر الفروع الأخرى.') }}</span></span>
                        </label>
                    </div>
                </section>
            @endif

            <fieldset class="min-w-0 space-y-4 disabled:opacity-60" data-layout-body @disabled($locked)>
                <section class="card space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="flex-1 font-bold">{{ __('الأقسام والمنتجات') }}</h2>
                        <span class="text-xs text-slate-500">{{ __('أزل العلامة لإخفاء قسم أو منتج، والرقم ترتيب القسم في المنيو.') }}</span>
                    </div>
                    @forelse ($rows as $r)
                        @php $cHidden = $r['id'] && isset($hiddenC[$r['id']]); @endphp
                        <details class="rounded-xl border border-slate-200 dark:border-slate-800" data-layout-cat="{{ $r['id'] ?? 0 }}" @if ($cHidden) data-hidden @endif>
                            <summary class="flex cursor-pointer list-none items-center gap-3 p-3">
                                @if ($r['id'])
                                    <input type="checkbox" name="cats[]" value="{{ $r['id'] }}" class="size-5 shrink-0" @checked(! $cHidden) onclick="event.stopPropagation()" aria-label="{{ __('إظهار القسم :c', ['c' => $r['name']]) }}">
                                @else
                                    <span class="size-5 shrink-0"></span>
                                @endif
                                <b @class(['min-w-0 flex-1 truncate', 'line-through text-slate-400' => $cHidden])>{{ $r['name'] }}</b>
                                <span class="shrink-0 text-xs text-slate-500">{{ __('المنتجات: :n', ['n' => count($r['products'])]) }}</span>
                                @if ($r['id'])
                                    <label class="sr-only" for="ord{{ $r['id'] }}">{{ __('الترتيب') }}</label>
                                    <input id="ord{{ $r['id'] }}" name="order[{{ $r['id'] }}]" type="number" min="0" max="999" class="input !w-16 shrink-0 !py-1 text-center" dir="ltr" value="{{ $loop->iteration }}" onclick="event.stopPropagation()">
                                @endif
                            </summary>
                            <ul class="divide-y divide-slate-100 border-t border-slate-200 dark:divide-slate-800 dark:border-slate-800">
                                @foreach ($r['products'] as $p)
                                    @php $pHidden = isset($hiddenP[$p['id']]); @endphp
                                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3 py-2" data-layout-product="{{ $p['id'] }}">
                                        <label class="flex min-w-0 flex-1 items-center gap-3">
                                            <input type="checkbox" name="products[]" value="{{ $p['id'] }}" class="size-4 shrink-0" @checked(! $pHidden)>
                                            <span class="min-w-0 truncate text-sm">{{ $p['name'] }}</span>
                                        </label>
                                        <span class="shrink-0 text-xs text-slate-500 tabular-nums">{{ number_format($p['price'], 2) }}</span>
                                        @if ($branch)
                                            <label class="sr-only" for="pr{{ $p['id'] }}">{{ __('سعر الفرع: :p', ['p' => $p['name']]) }}</label>
                                            <input id="pr{{ $p['id'] }}" name="price[{{ $p['id'] }}]" type="number" step="0.01" min="0" class="input !w-28 shrink-0 !py-1 text-sm" dir="ltr" value="{{ $p['branch_price'] !== null ? number_format((float) $p['branch_price'], 2, '.', '') : '' }}" placeholder="{{ __('سعر الفرع') }}">
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @empty
                        <p class="py-6 text-center text-sm text-slate-500">{{ __('لا منتجات للبيع بعد. أضفها من الأصناف.') }}</p>
                    @endforelse
                    @if ($branch)<p class="text-xs text-slate-500">{{ __('سعر الفرع اختياري، ويُستعمل في المنيو ونقطة البيع في هذا الفرع. اتركه فارغًا ليبقى السعر العام.') }}</p>@endif
                </section>

                <section class="card space-y-3" data-layout-hours>
                    <label class="flex items-center gap-3"><input type="hidden" name="hours[on]" value="0"><input type="checkbox" name="hours[on]" value="1" class="size-5" @checked(old('hours.on', $h['on']))> <b>{{ __('ساعات الطلب من المنيو') }}</b></label>
                    <p class="text-sm text-slate-500">{{ __('خارج هذه الساعات يتصفح الزبون المنيو ولا يطلب منه. وإن تجاوزت الفترة منتصف الليل فهي لليوم الذي بدأت فيه.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="hFrom">{{ __('من') }}</label><input id="hFrom" name="hours[from]" type="time" class="input" dir="ltr" value="{{ old('hours.from', $h['from']) }}"></div>
                        <div><label class="label" for="hTo">{{ __('إلى') }}</label><input id="hTo" name="hours[to]" type="time" class="input" dir="ltr" value="{{ old('hours.to', $h['to']) }}"></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach (\App\Services\BranchMenu::DAYS as $i => $d)
                            <label class="cursor-pointer rounded-full border border-slate-300 px-3 py-1 text-sm has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900">
                                <input type="checkbox" name="hours[days][]" value="{{ $i }}" class="sr-only" @checked(in_array($i, $h['days'], true))>{{ __($d) }}
                            </label>
                        @endforeach
                    </div>
                    @error('hours.to')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    @error('hours.days')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                </section>
            </fieldset>

            <div class="flex flex-wrap justify-end gap-2">
                <button type="submit" formaction="{{ route('menu-settings.layout.preview') }}" formmethod="POST" formtarget="_blank" class="btn btn-ghost border border-slate-300 dark:border-slate-700" data-layout-preview>{{ __('معاينة') }} ↗</button>
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>

        <aside class="space-y-4">
            <section class="card space-y-3">
                <h2 class="font-bold">{{ __('نسخ منيو') }}</h2>
                <form method="POST" action="{{ route('menu-settings.layout.copy') }}" class="space-y-3" data-layout-copy onsubmit="return confirm(@js(__('يُستبدل إعداد الوجهة وأسعارها الخاصة بإعداد المصدر. متابعة؟')))">
                    @csrf
                    @php $opts = ['default' => __('المنيو الافتراضي')] + $branches->pluck('name', 'id')->all(); @endphp
                    <div><label class="label" for="cpFrom">{{ __('من') }}</label><select id="cpFrom" name="from" class="input" required>@foreach ($opts as $k => $n)<option value="{{ $k }}" @selected((string) $k === (string) collect(array_keys($opts))->first(fn ($o) => (string) $o !== (string) $target))>{{ $n }}</option>@endforeach</select></div>
                    <div><label class="label" for="cpTo">{{ __('إلى') }}</label><select id="cpTo" name="to" class="input" required>@foreach ($opts as $k => $n)<option value="{{ $k }}" @selected((string) $k === (string) $target)>{{ $n }}</option>@endforeach</select></div>
                    @error('to')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                    <button class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('نسخ') }}</button>
                </form>
            </section>
            <section class="card space-y-2 text-sm">
                <h2 class="font-bold">{{ __('الفروع') }}</h2>
                <ul class="space-y-1" data-layout-branches>
                    @foreach ($branches as $b)
                        <li class="flex items-center justify-between gap-2">
                            <a href="{{ route('menu-settings.layout', ['branch' => $b->id]) }}" class="min-w-0 truncate hover:underline">{{ $b->name }}</a>
                            <span class="shrink-0 text-xs text-slate-500">{{ in_array($b->id, $following, true) ? __('يتبع الافتراضي') : __('منيو خاص') }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="text-xs text-slate-500">{{ __('لكل فرع رابط منيو ورمز QR من صفحة «المنيو الإلكتروني»، والطاولات تتبع فرعها. ويختار الزبون الفرع من أعلى المنيو.') }}</p>
            </section>
        </aside>
    </div>

    <script>
        // اختيار «يتبع الافتراضي» يقفل التعديل، والمعاينة تعرض ما سيظهر
        document.querySelectorAll('[data-mode]').forEach(r => r.addEventListener('change', () => {
            document.querySelector('[data-layout-body]').disabled = document.querySelector('[data-mode]:checked').value === 'default';
        }));
    </script>
</x-layouts.app>
