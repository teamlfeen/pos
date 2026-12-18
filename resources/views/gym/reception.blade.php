{{-- شاشة الاستقبال (TAS-3615): قارئ الباركود أو الكاميرا يقرأ رمز المشترك (المتجدد من البوابة أو رقم بطاقة المحفظة)، فتظهر بطاقة خضراء أو حمراء
     بالاسم والباقة والمتبقي وسبب الرفض، وتُسجَّل المحاولة. الحقل يبقى جاهزًا للمسح التالي --}}
@php $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('الاستقبال والدخول')">
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET" class="flex items-center gap-2">
                <label class="text-sm text-slate-500" for="rc-branch">{{ __('الفرع') }}</label>
                <select id="rc-branch" name="branch" class="input !w-auto" onchange="this.form.submit()">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch)>{{ $b->name }}</option>@endforeach</select>
            </form>
        @endif
    </x-slot:actions>
    @include('gym._nav')

    <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-4">
            <form id="rc-form" class="card" autocomplete="off">
                <label class="label" for="rc-code">{{ __('امسح رمز المشترك') }}</label>
                <div class="relative">
                    <input id="rc-code" name="code" class="input !py-3 text-lg tabular-nums" dir="ltr" autofocus required maxlength="200" data-cam-scan
                        placeholder="{{ __('رمز QR من البوابة أو رقم العضوية') }}">
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('قارئ الباركود يكتب الرمز ويضغط Enter. وعلى الجوال والتابلت زر الكاميرا داخل الحقل.') }}</p>
            </form>

            <div id="rc-result" class="card hidden" aria-live="assertive">
                <div class="flex items-center gap-4">
                    <div id="rc-icon" class="grid size-16 shrink-0 place-items-center rounded-full"></div>
                    <div class="min-w-0 flex-1">
                        <div id="rc-title" class="text-2xl font-bold"></div>
                        <div id="rc-name" class="mt-0.5 text-lg"></div>
                        <div id="rc-meta" class="mt-1 flex flex-wrap gap-x-3 text-sm text-slate-500"></div>
                    </div>
                    <a id="rc-link" class="btn btn-ghost hidden">{{ __('ملف المشترك') }}</a>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <x-stat :label="__('زيارات اليوم')" :value="number_format($stats['today'])" :href="route('gym.checkins')" />
                <x-stat :label="__('العضويات النشطة')" :value="number_format($stats['active'])" :href="route('gym.index', ['state' => 'active'])" />
                <x-stat :label="__('تنتهي خلال 7 أيام')" :value="number_format($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :href="route('gym.index', ['state' => 'expiring'])" />
                <x-stat :label="__('مجمّدة الآن')" :value="number_format($stats['frozen'])" :href="route('gym.index', ['state' => 'frozen'])" />
            </div>
        </div>

        <div class="card !p-0 h-fit">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('دخول اليوم') }}</div>
            <div id="rc-recent">
                @forelse ($recent as $c)
                    <a href="{{ $c->membership ? route('gym.show', $c->membership) : '#' }}" class="flex items-center gap-3 border-b border-slate-100 px-5 py-2 text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                        <span @class(['size-2 shrink-0 rounded-full', 'bg-slate-900 dark:bg-white' => $c->allowed, 'bg-rose-500' => ! $c->allowed])></span>
                        <span class="min-w-0 flex-1 truncate">{{ $c->membership?->holderName() ?? __('رمز غير معروف') }}</span>
                        <span class="tabular-nums text-slate-500" dir="ltr">{{ $c->created_at->timezone($tz)->format('H:i') }}</span>
                    </a>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500" data-empty>{{ __('لا دخول اليوم بعد.') }}</p>
                @endforelse
            </div>
        </div>
    </div>

    <script>
        (() => {
            const form = document.getElementById('rc-form'), input = document.getElementById('rc-code'), box = document.getElementById('rc-result');
            const ok = '<svg class="size-9" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>';
            const no = '<svg class="size-9" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>';
            const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;'}[c]));
            let busy = false;
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const code = input.value.trim();
                if (!code || busy) return;
                busy = true;
                try {
                    const r = await fetch(@json(route('gym.scan')), {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}, body: JSON.stringify({code})});
                    const d = await r.json();
                    if (!r.ok) throw new Error(d.message || r.status);
                    show(d);
                } catch (err) {
                    window.toast?.(@json(__('تعذّر التحقق، حاول مرة أخرى.')), 'error');
                } finally {
                    busy = false;
                    input.value = '';
                    input.focus();
                }
            });
            function show(d) {
                const m = d.member;
                box.classList.remove('hidden');
                box.className = 'card border-2 ' + (d.allowed ? 'border-slate-900 dark:border-white' : 'border-rose-600');
                const icon = document.getElementById('rc-icon');
                icon.className = 'grid size-16 shrink-0 place-items-center rounded-full ' + (d.allowed ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-rose-600 text-white');
                icon.innerHTML = d.allowed ? ok : no;
                document.getElementById('rc-title').textContent = d.allowed ? (d.counted ? @json(__('مرحبًا، تفضّل بالدخول')) : @json(__('دخول متكرر اليوم'))) : d.reason;
                document.getElementById('rc-name').textContent = m ? m.name : '';
                document.getElementById('rc-meta').innerHTML = m ? [m.category, m.plan, m.state, m.days_label, m.visits_left !== null ? @json(__('الزيارات المتبقية: :n')).replace(':n', m.visits_left) : null]
                    .filter(Boolean).map((t) => `<span>${esc(t)}</span>`).join('') : '';
                const link = document.getElementById('rc-link');
                link.classList.toggle('hidden', !m);
                if (m) link.href = m.url;
                const list = document.getElementById('rc-recent');
                list.querySelector('[data-empty]')?.remove();
                const row = document.createElement('a');
                row.href = m ? m.url : '#';
                row.className = 'flex items-center gap-3 border-b border-slate-100 px-5 py-2 text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50';
                row.innerHTML = `<span class="size-2 shrink-0 rounded-full ${d.allowed ? 'bg-slate-900 dark:bg-white' : 'bg-rose-500'}"></span><span class="min-w-0 flex-1 truncate">${esc(m ? m.name : @json(__('رمز غير معروف')))}</span><span class="tabular-nums text-slate-500" dir="ltr">${esc(d.time)}</span>`;
                list.prepend(row);
            }
        })();
    </script>
</x-layouts.app>
