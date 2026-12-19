@php
    $tz = config('app.display_timezone');
    $u = auth()->user();
    $canOpen = $u->can('open-registers');
    $canLock = $u->can('settings');
    $dv = fn ($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
    $enter ??= 'pos'; // نقطة البيع أو نقطة التأجير (rentals.pos)
@endphp
<x-layouts.app :title="$enter === 'rentals.pos' ? __('نقطة التأجير') : __('نقطة البيع')" :subtitle="__('اختر الصندوق للبدء. الصندوق المغلق يُفتح بجرد الدرج.')">
    @if ($errors->any())<div class="mb-4 rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{{ $errors->first() }}</div>@endif
    @if ($registers->isEmpty())
        <div class="card text-center text-slate-500">{{ __('لا يوجد صندوق متاح لك. اطلب من المدير ربطك بفرع.') }}</div>
    @endif

    @foreach ($registers as $list)
        <section class="mb-6">
            <h2 class="mb-3 text-sm font-semibold text-slate-500">{{ $list->first()->branch->name }}</h2>
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @foreach ($list as $r)
                    @php $s = $r->openSession; @endphp
                    <div @class(['card flex flex-col gap-3', 'ring-2 ring-emerald-500/40' => $s]) data-register="{{ $r->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-3">
                                <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' => $s, 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $s])>
                                    <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 7h18v12H3zM3 11h18M7 15h2M16 3H8l-2 4h12z"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <div class="truncate text-lg font-bold">{{ $r->name }} <span class="text-xs font-normal text-slate-400" dir="ltr">{{ $r->code }}</span></div>
                                    <div class="truncate text-xs text-slate-500">{{ __('البيع من: :location', ['location' => $r->location?->name]) }}</div>
                                </div>
                            </div>
                            @if ($r->is_locked)
                                <span class="badge badge-bad shrink-0">🔒 {{ __('مقفل') }}</span>
                            @elseif ($s)
                                <span class="badge badge-good shrink-0">{{ __('مفتوح') }}</span>
                            @else
                                <span class="badge shrink-0">{{ __('مغلق') }}</span>
                            @endif
                        </div>

                        <div class="min-h-10 text-sm text-slate-600 dark:text-slate-300">
                            @if ($s)
                                {{ __('مفتوح منذ :time بواسطة :name', ['time' => $s->opened_at->timezone($tz)->format('H:i'), 'name' => $s->opener?->name]) }}
                                <div class="text-xs text-slate-500">{{ __('العهدة عند الافتتاح: :amount', ['amount' => number_format((float) $s->opening_cash, 2)]) }}</div>
                            @elseif ($r->is_locked)
                                {{ __('قفله :name', ['name' => $r->locker?->name ?? '—']) }}{{ $r->locked_at ? ' · '.$r->locked_at->timezone($tz)->format('Y-m-d H:i') : '' }}
                                @if ($r->locked_reason)<div class="text-xs text-slate-500">{{ $r->locked_reason }}</div>@endif
                            @else
                                {{ __('لا توجد وردية مفتوحة.') }}
                            @endif
                        </div>

                        <div class="mt-auto flex flex-wrap items-center gap-2">
                            @if ($s)
                                <a href="{{ route($enter, ['register' => $r->id]) }}" class="btn btn-primary flex-1" data-ws="same">{{ __('دخول') }}</a>
                                @if ($canOpen)<a href="{{ route('sessions.show', $s) }}" class="btn btn-ghost">{{ __('إغلاق الوردية') }}</a>@endif
                            @elseif (! $r->is_locked && $canOpen)
                                <button type="button" class="btn btn-primary flex-1" data-open-register="{{ $r->id }}" data-name="{{ $r->name }}" data-action="{{ route('sessions.open', $r) }}">{{ __('فتح الوردية') }}</button>
                            @elseif (! $r->is_locked)
                                <span class="text-xs text-slate-500">{{ __('فتح الصندوق يحتاج صلاحية «فتح الصناديق وإغلاقها».') }}</span>
                            @endif
                            @if ($canLock)
                                @if ($r->is_locked)
                                    <form method="POST" action="{{ route('registers.unlock', $r) }}">@csrf<button class="btn btn-ghost">{{ __('فك القفل') }}</button></form>
                                @elseif (! $s)
                                    <form method="POST" action="{{ route('registers.lock', $r) }}" onsubmit="const r = prompt(@js(__('سبب القفل (اختياري)'))); if (r === null) return false; this.reason.value = r;">@csrf<input type="hidden" name="reason"><button class="btn btn-ghost" title="{{ __('منع فتح وردية على هذا الصندوق') }}">{{ __('قفل') }}</button></form>
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    {{-- فتح الوردية: جرد الدرج بالفئات (المجموع = العهدة)، أو كتابة المبلغ مباشرة --}}
    <dialog id="openDlg" class="m-auto w-full max-w-lg rounded-2xl bg-white p-5 shadow-xl backdrop:bg-black/40 dark:bg-slate-900 dark:text-slate-100" aria-labelledby="openTitle">
        <form method="POST" id="openForm" class="space-y-4">
            @csrf
            @if ($enter === 'rentals.pos')<input type="hidden" name="next" value="rentals">@endif
            <div class="flex items-center justify-between"><h3 id="openTitle" class="text-lg font-bold"></h3><button type="button" class="text-slate-400" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
            <p class="text-sm text-slate-500">{{ __('عُدّ النقد الموجود في الدرج من كل فئة، والمجموع يصير عهدة الافتتاح.') }}</p>
            @if ($errors->any())<div class="rounded-xl bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950 dark:text-red-300">{{ $errors->first() }}</div>@endif
            <div>
                <div class="mb-2 flex items-center justify-between text-sm"><span class="font-semibold">{{ __('جرد الدرج') }}</span><button type="button" class="text-slate-500 hover:underline" data-clear>{{ __('تصفير') }}</button></div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    @foreach ($denominations as $v)
                        <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-2 py-1.5 dark:border-slate-700">
                            <span class="w-10 shrink-0 text-sm font-semibold tabular-nums">{{ $dv($v) }}</span>
                            <span class="text-xs text-slate-400">×</span>
                            <input type="number" min="0" step="1" inputmode="numeric" name="denominations[{{ $v }}]" data-denom="{{ $v }}" class="input !h-8 !px-2 text-center tabular-nums" placeholder="0">
                        </label>
                    @endforeach
                </div>
            </div>
            <div>
                <label class="label" for="openCash">{{ __('العهدة النقدية') }}</label>
                <input id="openCash" name="opening_cash" type="number" step="0.01" min="0" class="input text-center text-2xl font-bold tabular-nums" dir="ltr" value="0" placeholder="0.00">
                <p class="mt-1 text-xs text-slate-500">{{ __('تُحسب من الفئات، ويمكن كتابتها مباشرة إن لم تعدّ الفئات.') }}</p>
            </div>
            <div class="flex gap-2">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary flex-1 py-3 text-base">{{ __('فتح الوردية والدخول') }}</button>
            </div>
        </form>
    </dialog>

    <script>
        (() => {
            const dlg = document.getElementById('openDlg'), form = document.getElementById('openForm'), cash = document.getElementById('openCash');
            const inputs = [...form.querySelectorAll('[data-denom]')];
            const sum = () => {
                let any = false, total = 0;
                inputs.forEach(i => { const n = parseInt(i.value || '0', 10); if (n > 0) { any = true; total += n * parseFloat(i.dataset.denom); } });
                if (any) cash.value = (Math.round(total * 100) / 100).toFixed(2);
                cash.readOnly = any;
            };
            inputs.forEach(i => i.addEventListener('input', sum));
            form.querySelector('[data-clear]').addEventListener('click', () => { inputs.forEach(i => i.value = ''); cash.value = '0'; sum(); });
            const open = b => {
                form.action = b.dataset.action;
                document.getElementById('openTitle').textContent = @js(__('فتح الوردية')) + ' — ' + b.dataset.name;
                dlg.showModal(); inputs[0]?.focus();
            };
            document.querySelectorAll('[data-open-register]').forEach(b => b.addEventListener('click', () => open(b)));
            // ?open=ID (من نقطة البيع) أو بعد خطأ تحقق: تفتح النافذة مباشرة
            const auto = document.querySelector('[data-open-register="{{ (int) ($openId ?? 0) }}"]');
            if (auto) open(auto);
        })();
    </script>
</x-layouts.app>
