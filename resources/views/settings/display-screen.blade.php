{{-- شاشة عرض واحدة (TAS-3379): الرابط ورمز QR والمعاينة الحية، والشرائح بالترتيب، ونافذة لكل نوع شريحة --}}
@php
    use App\Models\DisplayScreen;
    use App\Models\DisplaySlide;
    $J = JSON_HEX_APOS | JSON_UNESCAPED_UNICODE;
    $promoNames = $promotions->keyBy('id');
    $catNames = $categories->keyBy('id');
    $portrait = $screen->orientation === 'portrait';
@endphp
<x-layouts.app :title="$screen->name" :subtitle="__('شاشة عرض في :branch', ['branch' => $screen->branch?->name])">
    <x-slot:actions>
        <a href="{{ route('display-screens.index') }}" class="btn btn-ghost">{{ __('كل الشاشات') }}</a>
        @if ($screen->is_active)<form method="POST" action="{{ route('display-screens.identify', $screen) }}">@csrf<button class="btn btn-ghost" title="{{ __('يظهر اسم الشاشة كبيرًا عليها لثوانٍ') }}">{{ __('تعريف الشاشة') }}</button></form>@endif
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-ds", {{ json_encode($screen->only(["name", "branch_id", "orientation", "lang", "theme", "mode"]) + ["hide_out_of_stock" => (int) $screen->hide_out_of_stock, "show_header" => (int) $screen->show_header, "is_active" => (int) $screen->is_active], $J) }}, "{{ route('display-screens.update', $screen) }}")'>{{ __('تعديل الشاشة') }}</button>
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        {{-- الرابط --}}
        <section class="card flex flex-wrap items-start gap-5" data-ds-link>
            <img src="{{ $qr }}" alt="{{ __('رمز QR لرابط الشاشة') }}" class="size-32 shrink-0 rounded-xl bg-white p-2">
            <div class="min-w-0 flex-1 basis-60">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-bold">{{ __('رابط الشاشة') }}</h2>
                    <span class="badge">{{ __(DisplayScreen::MODES[$screen->mode] ?? '') }}</span>
                    @if (! $screen->is_active)<span class="badge badge-warn">{{ __('موقوفة') }}</span>@elseif ($screen->isOnline())<span class="badge badge-good">{{ __('متصلة') }}</span>@else<span class="badge">{{ __('غير متصلة') }}</span>@endif
                </div>
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('افتحه على التلفزيون الذكي أو جهاز العرض أو أي متصفح، ثم اضغط على الشاشة مرة لملء الشاشة. لا يحتاج دخولًا.') }}</p>
                <div class="mt-3 flex items-center gap-2">
                    <code class="min-w-0 flex-1 truncate rounded-lg bg-slate-100 px-3 py-2 text-xs dark:bg-slate-800" dir="ltr" data-ds-url>{{ $screen->url() }}</code>
                    <button type="button" class="btn btn-ghost shrink-0 !py-1.5" onclick="navigator.clipboard.writeText(this.previousElementSibling.textContent.trim()).then(() => toast(@js(__('نُسخ الرابط')), 'success'))">{{ __('نسخ') }}</button>
                </div>
                <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    <a href="{{ $screen->url() }}" target="_blank" rel="noopener" class="underline">{{ __('فتح الشاشة') }}</a>
                    <form method="POST" action="{{ route('display-screens.renew', $screen) }}" onsubmit="return confirm(@js(__('تجديد الرابط؟ يتوقف الرابط الحالي فورًا على كل الشاشات المفتوحة به.')))">@csrf<button class="underline">{{ __('تجديد الرابط') }}</button></form>
                    <form method="POST" action="{{ route('display-screens.destroy', $screen) }}" onsubmit="return confirm(@js(__('حذف الشاشة وشرائحها؟ يتوقف رابطها فورًا.')))">@csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('حذف الشاشة') }}</button></form>
                </div>
                {{-- ربط تلفزيون بالرمز الظاهر على /tv (TAS-3939) --}}
                <form method="POST" action="{{ route('display-screens.pair', $screen) }}" class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800" data-ds-pair>@csrf
                    <label class="text-sm font-semibold" for="ds-pair-code">{{ __('ربط جهاز بالرمز') }}</label>
                    <p class="text-xs text-slate-500">{{ __('افتح :url على التلفزيون واكتب الرمز الظاهر عليه.', ['url' => "\u{2066}".preg_replace('#^https?://#', '', route('display.pair'))."\u{2069}"]) }}</p>
                    <div class="mt-2 flex gap-2">
                        <input id="ds-pair-code" name="code" class="input min-w-0 flex-1 text-center text-lg font-bold tabular-nums tracking-widest" inputmode="numeric" autocomplete="off" maxlength="9" dir="ltr" placeholder="000 000" required value="{{ old('code') }}">
                        <button class="btn btn-primary shrink-0">{{ __('ربط') }}</button>
                    </div>
                    @error('code')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400" role="alert">{{ $message }}</p>@enderror
                </form>
                <p class="mt-2 text-xs text-slate-500">{{ __('آخر اتصال') }}: <bdi dir="ltr">{{ $screen->last_seen_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</bdi></p>
            </div>
        </section>

        {{-- معاينة حية: الصفحة نفسها في إطار مصغّر --}}
        <section class="card" data-ds-preview>
            <h2 class="mb-3 font-bold">{{ __('معاينة') }}</h2>
            <div class="mx-auto overflow-hidden rounded-xl border border-slate-200 bg-black dark:border-slate-700 {{ $portrait ? 'aspect-[9/16] max-h-96' : 'aspect-video' }}">
                @if ($screen->is_active)
                    <iframe src="{{ $screen->url() }}?preview=1" title="{{ __('معاينة الشاشة') }}" class="size-full" loading="lazy"></iframe>
                @else
                    <div class="grid size-full place-items-center text-sm text-slate-400">{{ __('الشاشة موقوفة') }}</div>
                @endif
            </div>
        </section>
    </div>

    {{-- الشرائح --}}
    <section class="card mt-6 p-0" data-ds-slides>
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
            <div>
                <h2 class="font-bold">{{ __('الشرائح') }}</h2>
                <p class="text-xs text-slate-500">{{ __('تتبدّل بهذا الترتيب ثم تعود إلى الأولى. الأسعار والعروض والتوفر تتحدث على الشاشة خلال دقيقة.') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openForm("dlg-sl-media", {seconds: 8, fit: "cover", is_active: 1})'>+ {{ __('بنر') }}</button>
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openForm("dlg-sl-promotion", {seconds: 10, is_active: 1})' @disabled($promotions->isEmpty()) @if ($promotions->isEmpty()) title="{{ __('لا عروض بعد. أضفها من «العروض».') }}" @endif>+ {{ __('عرض') }}</button>
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openForm("dlg-sl-category", {seconds: 12, layout: "list", per_page: 12, is_active: 1})' @disabled($categories->isEmpty())>+ {{ __('قائمة أسعار') }}</button>
                <button type="button" class="btn btn-ghost !py-1.5 text-sm" onclick='openForm("dlg-sl-text", {seconds: 8, brand_bg: 1, bg: "#111827", is_active: 1})'>+ {{ __('نص') }}</button>
            </div>
        </div>
        <ol class="divide-y divide-slate-200 dark:divide-slate-800">
            @forelse ($slides as $i => $sl)
                @php
                    $c = (array) $sl->config;
                    $sched = \App\Services\DisplayScreens::schedule($sl);
                    $edit = ['seconds' => $sl->seconds, 'is_active' => (int) $sl->is_active, 'days' => $sched['days'] ?? [], 'from' => $sched['from'] ?? '', 'to' => $sched['to'] ?? '',
                        'start_date' => $sched['start'] ?? '', 'end_date' => $sched['end'] ?? '', 'scheduled' => $sched ? 1 : 0] + match ($sl->type) {
                        'media' => ['fit' => $c['fit'] ?? 'cover'],
                        'promotion' => ['promotion_id' => $c['promotion_id'] ?? null],
                        'category' => ['category_id' => $c['category_id'] ?? null, 'layout' => $c['layout'] ?? 'list', 'per_page' => $c['per_page'] ?? 12],
                        'text' => ['title' => $c['title'] ?? '', 'title_en' => $c['title_en'] ?? '', 'body' => $c['body'] ?? '', 'body_en' => $c['body_en'] ?? '', 'bg' => $c['bg'] ?? '#111827', 'brand_bg' => empty($c['bg']) ? 1 : 0],
                        default => [],
                    };
                    $media = $sl->type === 'media' ? \App\Support\MenuDesign::mediaUrl($c['path'] ?? null) : null;
                    $promo = $sl->type === 'promotion' ? $promoNames->get($c['promotion_id'] ?? 0) : null;
                @endphp
                <li class="flex flex-wrap items-center gap-3 px-5 py-3 {{ $sl->is_active ? '' : 'opacity-60' }}" data-ds-slide="{{ $sl->public_id }}" data-type="{{ $sl->type }}">
                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-slate-100 text-sm font-bold tabular-nums dark:bg-slate-800">{{ $i + 1 }}</span>
                    <div class="grid size-14 shrink-0 place-items-center overflow-hidden rounded-lg bg-slate-100 text-slate-400 dark:bg-slate-800" @if ($sl->type === 'text' && ! empty($c['bg'])) style="background:{{ $c['bg'] }}" @endif>
                        @if ($media && ($c['kind'] ?? '') === 'image')<img src="{{ $media }}" alt="" class="size-full object-cover">
                        @elseif ($media)<video src="{{ $media }}" muted preload="metadata" class="size-full object-cover"></video>
                        @else<svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ ['promotion' => 'M7 7h.01M3 12l9-9h8v8l-9 9z', 'category' => 'M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01', 'text' => 'M4 6h16M4 12h10M4 18h7'][$sl->type] ?? 'M4 4h16v16H4z' }}"/></svg>@endif
                    </div>
                    <div class="min-w-0 flex-1 basis-48">
                        <div class="text-xs text-slate-500">{{ __(DisplaySlide::TYPES[$sl->type] ?? $sl->type) }} · {{ __(':n ث', ['n' => $sl->seconds]) }}</div>
                        @if ($sched)<div class="text-xs text-slate-500" data-ds-schedule>{{ __('مجدولة') }}: <bdi>{{ \App\Services\DisplayScreens::scheduleLabel($sched) }}</bdi>@if ($sl->is_active && ! \App\Services\DisplayScreens::onAir($sched)) <span class="badge badge-warn ms-1">{{ __('خارج وقتها الآن') }}</span>@endif</div>@endif
                        <div class="truncate font-semibold">
                            @switch($sl->type)
                                @case('media'){{ ($c['kind'] ?? '') === 'video' ? __('فيديو') : __('صورة') }} · {{ ($c['fit'] ?? '') === 'contain' ? __('كاملة داخل الشاشة') : __('تملأ الشاشة') }}@break
                                @case('promotion'){{ $promo?->name ?? __('عرض محذوف') }}@if ($promo && $promo->state() !== 'active') <span class="badge badge-warn ms-1">{{ __('لا يجري الآن، فلا يظهر') }}</span>@endif @break
                                @case('category'){{ $catNames->get($c['category_id'] ?? 0)?->name ?? __('تصنيف محذوف') }} · {{ __(DisplaySlide::LAYOUTS[$c['layout'] ?? 'list'] ?? '') }}@break
                                @default{{ $c['title'] ?? $c['body'] ?? '' }}
                            @endswitch
                        </div>
                    </div>
                    <div class="flex shrink-0 items-center gap-1 text-sm">
                        <form method="POST" action="{{ route('display-screens.slides.move', [$screen, $sl]) }}">@csrf<input type="hidden" name="dir" value="up"><button class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" @disabled($i === 0) aria-label="{{ __('للأعلى') }}">↑</button></form>
                        <form method="POST" action="{{ route('display-screens.slides.move', [$screen, $sl]) }}">@csrf<input type="hidden" name="dir" value="down"><button class="grid size-8 place-items-center rounded-lg hover:bg-slate-100 disabled:opacity-30 dark:hover:bg-slate-800" @disabled($loop->last) aria-label="{{ __('للأسفل') }}">↓</button></form>
                        <button type="button" class="ms-2 underline" onclick='openForm("dlg-sl-{{ $sl->type }}", {{ json_encode($edit, $J) }}, "{{ route('display-screens.slides.update', [$screen, $sl]) }}")'>{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('display-screens.slides.toggle', [$screen, $sl]) }}" class="ms-3">@csrf<button class="underline">{{ $sl->is_active ? __('إخفاء') : __('إظهار') }}</button></form>
                        <form method="POST" action="{{ route('display-screens.slides.destroy', [$screen, $sl]) }}" class="ms-3" onsubmit="return confirm(@js(__('حذف الشريحة؟')))">@csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('حذف') }}</button></form>
                    </div>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-slate-500">{{ __('لا شرائح بعد. أضف بنرًا أو عرضًا أو قائمة أسعار أو نصًا.') }}</li>
            @endforelse
        </ol>
    </section>

    @include('settings.partials.display-screen-dialog', ['action' => route('display-screens.store'), 'editing' => true])

    <x-form-dialog id="dlg-sl-media" :label="__('بنر')" :action="route('display-screens.slides.store', $screen)" :multipart="true" :hint="__('صورة (JPG أو PNG أو WebP حتى 6 ميغابايت) أو فيديو (MP4 أو WebM حتى 12 ميغابايت). المقاس الأمثل :size.', ['size' => $portrait ? '1080×1920' : '1920×1080'])">
        <input type="hidden" name="type" value="media">
        <div class="sm:col-span-2"><label class="label" for="sl-file">{{ __('الصورة أو الفيديو') }}</label><input id="sl-file" name="files[]" type="file" class="input" multiple required data-required-new accept="image/jpeg,image/png,image/webp,video/mp4,video/webm"><p class="mt-1 text-xs text-slate-500">{{ __('صورة واحدة تبقى ثابتة. واختر عدة صور معًا لتصير صورًا متتابعة، كل صورة بالمدة نفسها. وعند التعديل اتركه فارغًا ليبقى الملف الحالي.') }}</p></div>
        <div class="sm:col-span-2"><label class="label" for="sl-fit">{{ __('ملاءمة الصورة') }}</label><select id="sl-fit" name="fit" class="input" required><option value="cover">{{ __('تملأ الشاشة (قد يُقص طرفها)') }}</option><option value="contain">{{ __('كاملة داخل الشاشة') }}</option></select></div>
        @include('settings.partials.display-slide-common', ['key' => 'media', 'hint' => __('الفيديو يُعرض حتى نهايته ثم ينتقل، والمدة للصورة.')])
    </x-form-dialog>

    <x-form-dialog id="dlg-sl-promotion" :label="__('شريحة عرض')" :action="route('display-screens.slides.store', $screen)" :hint="__('تظهر فقط حين يجري العرض في هذا الفرع، بأصنافه وسعرها قبل الخصم وبعده.')">
        <input type="hidden" name="type" value="promotion">
        <div class="sm:col-span-2"><label class="label" for="sl-promo">{{ __('العرض') }}</label><select id="sl-promo" name="promotion_id" class="input" required>@foreach ($promotions as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->state() !== 'active') — {{ __('لا يجري الآن') }}@endif</option>@endforeach</select></div>
        @include('settings.partials.display-slide-common', ['key' => 'promotion'])
    </x-form-dialog>

    <x-form-dialog id="dlg-sl-category" :label="__('قائمة أسعار')" :action="route('display-screens.slides.store', $screen)" :hint="__('أصناف التصنيف وفروعه بأسعارها الحالية في الفرع، مع العرض الساري. إن زادت عن الصفحة تتبدّل صفحاتها بالمدة نفسها.')">
        <input type="hidden" name="type" value="category">
        <div class="sm:col-span-2"><label class="label" for="sl-cat">{{ __('التصنيف') }}</label><select id="sl-cat" name="category_id" class="input" required>@foreach ($categories as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach</select></div>
        <div><label class="label" for="sl-layout">{{ __('الشكل') }}</label><select id="sl-layout" name="layout" class="input" required>@foreach (DisplaySlide::LAYOUTS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div><label class="label" for="sl-per">{{ __('عدد الأصناف في الصفحة') }}</label><input id="sl-per" name="per_page" type="number" class="input" min="2" max="24" required inputmode="numeric"></div>
        @include('settings.partials.display-slide-common', ['key' => 'category'])
    </x-form-dialog>

    <x-form-dialog id="dlg-sl-text" :label="__('نص ترويجي')" :action="route('display-screens.slides.store', $screen)" :hint="__('عنوان كبير ونص قصير على خلفية بلون متجرك أو لون تختاره.')">
        <input type="hidden" name="type" value="text">
        <div><label class="label" for="sl-title">{{ __('العنوان') }}</label><input id="sl-title" name="title" class="input" maxlength="80"></div>
        <div><label class="label" for="sl-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="sl-title-en" name="title_en" class="input" dir="ltr" maxlength="80"></div>
        <div><label class="label" for="sl-body">{{ __('النص') }}</label><textarea id="sl-body" name="body" class="input" rows="3" maxlength="240"></textarea></div>
        <div><label class="label" for="sl-body-en">{{ __('النص بالإنجليزية') }}</label><textarea id="sl-body-en" name="body_en" class="input" dir="ltr" rows="3" maxlength="240"></textarea></div>
        <label class="fd-check"><input type="hidden" name="brand_bg" value="0"><input type="checkbox" name="brand_bg" value="1"><span>{{ __('خلفية بلون المتجر') }}</span></label>
        <div><label class="label" for="sl-bg">{{ __('لون الخلفية') }}</label><input id="sl-bg" name="bg" type="color" class="h-10 w-full cursor-pointer rounded-lg border border-slate-300 bg-white p-1 dark:border-slate-600 dark:bg-slate-900"></div>
        @include('settings.partials.display-slide-common', ['key' => 'text'])
    </x-form-dialog>
</x-layouts.app>
