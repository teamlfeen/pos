{{-- صفحة رفع الملفات للمساعد الذكي (TAS-2913): يفتحها المستخدم من رابط أرسله له ChatGPT أو Claude، ثم يعود إلى المحادثة --}}
@php
    $files = array_values($up->files ?? []);
    $left = max(0, $up->max_files - count($files));
    $open = $up->canUpload();
    $logo = $est?->logoUrl();
    $other = app()->getLocale() === 'ar' ? 'en' : 'ar';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    @include('partials.tab-icon', ['est' => $est])
    <title>{{ __('رفع الملفات للمساعد الذكي') }} — {{ $est?->name }}</title>
    <script>if (matchMedia('(prefers-color-scheme: dark)').matches) document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-xl px-4 py-8 sm:py-14">
        <div class="mb-6 flex items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-3">
                @if ($logo)<img src="{{ $logo }}" alt="" class="logo-img {{ $est->logoMono() ? 'logo-mono' : '' }} h-10 w-12 shrink-0 object-contain">@endif
                <b class="truncate text-lg">{{ $est?->name }}</b>
            </div>
            <a href="{{ request()->fullUrlWithQuery(['lang' => $other]) }}" class="btn btn-ghost !py-1.5 text-sm" lang="{{ $other }}">{{ $other === 'en' ? 'English' : 'العربية' }}</a>
        </div>

        <div class="card">
            <h1 class="text-xl font-extrabold">{{ __('رفع الملفات للمساعد الذكي') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('طلب المساعد هذه الملفات من أجل «:purpose». ارفعها هنا ثم ارجع إلى المحادثة.', ['purpose' => __(\App\Models\McpUpload::PURPOSES[$up->purpose][0])]) }}</p>
            @if ($up->apply)<p class="mt-3 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700" data-auto>{{ __('ما ترفعه هنا يُطبَّق في المتجر تلقائيًا.') }}</p>@endif
            @if ($up->note)<p class="mt-3 rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700" data-note>{{ $up->note }}</p>@endif

            @if (session('status'))
                <div class="mt-4 rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-2 text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300" role="status">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="mt-4 rounded-xl border border-rose-300 bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300" role="alert">{{ session('error') }}</div>
            @endif

            @if ($open)
                <form method="POST" action="{{ route('mcp-upload.store', [$up->token] + (request('lang') ? ['lang' => request('lang')] : [])) }}" enctype="multipart/form-data" class="mt-5" id="upForm">@csrf
                    <label id="drop" class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-slate-300 px-4 py-10 text-center transition hover:border-slate-500 dark:border-slate-700 dark:hover:border-slate-400 [&.is-over]:border-slate-900 [&.is-over]:bg-slate-100 dark:[&.is-over]:border-white dark:[&.is-over]:bg-slate-900">
                        <svg class="size-9 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0-4 4m4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
                        <b>{{ __('اسحب الملفات إلى هنا أو اضغط للاختيار') }}</b>
                        <span class="text-xs text-slate-500" dir="ltr">{{ strtoupper(implode(' · ', array_diff($up->extensions(), ['jpeg']))) }}</span>
                        <span class="text-xs text-slate-500">{{ __('حتى :n ميغابايت للملف، والمتبقي :left من :max.', ['n' => intdiv($up->maxKb(), 1024), 'left' => $left, 'max' => $up->max_files]) }}</span>
                        <input type="file" name="files[]" id="upInput" class="sr-only" @if ($left > 1) multiple @endif accept="{{ collect($up->extensions())->map(fn ($e) => '.'.$e)->implode(',') }}" required>
                    </label>
                    <ul id="picked" class="mt-3 hidden space-y-1 text-sm"></ul>
                    @error('files')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
                    @foreach ($errors->get('files.*') as $msgs)<p class="mt-2 text-sm text-rose-600">{{ $msgs[0] }}</p>@endforeach
                    <button class="btn btn-primary mt-4 w-full py-3 text-base" id="upBtn">{{ __('رفع') }}</button>
                </form>
                <p class="mt-3 text-center text-xs text-slate-500">{{ __('ينتهي الرابط الساعة :time.', ['time' => $up->expires_at->timezone(config('app.display_timezone'))->format('H:i')]) }}</p>
            @else
                <p class="mt-5 rounded-xl bg-slate-100 px-3 py-3 text-sm dark:bg-slate-800" data-closed>{{ $up->expires_at->isPast() ? __('انتهت صلاحية هذا الرابط. اطلب من المساعد رابطًا جديدًا.') : __('اكتمل عدد الملفات المسموح في هذا الرابط.') }}</p>
            @endif

            @if ($files)
                <div class="mt-6 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <h2 class="mb-2 text-sm font-bold">{{ __('الملفات المرفوعة') }}</h2>
                    <ul class="space-y-1.5 text-sm" data-files>
                        @foreach ($files as $i => $f)
                            <li class="flex items-center justify-between gap-3 rounded-xl border border-slate-200 px-3 py-2 dark:border-slate-700">
                                <span class="flex min-w-0 items-center gap-2"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-slate-900 text-xs font-bold text-white dark:bg-white dark:text-slate-900">{{ $i + 1 }}</span><span class="truncate" dir="auto">{{ $f['name'] }}</span></span>
                                <span class="shrink-0 text-xs text-slate-500 tabular-nums" dir="ltr">{{ \App\Services\DigitalGoods::size($f['size']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-3 text-sm text-slate-500">{{ __('ارجع إلى المحادثة واكتب للمساعد: «رفعت الملفات».') }}</p>
                </div>
            @endif
        </div>
    </main>
    @if ($open)
    <script>
        (() => {
            const drop = document.getElementById('drop'), input = document.getElementById('upInput'), list = document.getElementById('picked'), form = document.getElementById('upForm');
            const show = () => {
                const fs = [...input.files];
                list.classList.toggle('hidden', !fs.length);
                list.innerHTML = fs.map(f => `<li class="flex justify-between gap-3 rounded-lg bg-slate-100 px-3 py-1.5 dark:bg-slate-800"><span class="truncate" dir="auto"></span><span class="shrink-0 text-xs text-slate-500" dir="ltr">${f.size < 102400 ? Math.max(1, Math.round(f.size / 1024)) + ' KB' : (f.size / 1048576).toFixed(1) + ' MB'}</span></li>`).join('');
                [...list.children].forEach((li, i) => li.firstChild.textContent = fs[i].name);
            };
            input.addEventListener('change', show);
            ['dragenter', 'dragover'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.classList.add('is-over'); }));
            ['dragleave', 'drop'].forEach(t => drop.addEventListener(t, e => { e.preventDefault(); drop.classList.remove('is-over'); }));
            drop.addEventListener('drop', e => { if (e.dataTransfer.files.length) { input.files = e.dataTransfer.files; show(); } });
            form.addEventListener('submit', () => { const b = document.getElementById('upBtn'); b.disabled = true; b.textContent = @json(__('جارٍ الرفع…')); });
        })();
    </script>
    @endif
</body>
</html>
