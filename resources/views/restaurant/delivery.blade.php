@php($tz = config('app.display_timezone'))
<x-layouts.app :title="__('طلبات تطبيقات التوصيل')">
    <x-slot:subtitle>{{ __('طلبات كل المنصات في شاشة واحدة: اقبل الطلب فيصل المطبخ، وحين يجهز يُبلَّغ المندوب، وعند استلامه تصدر فاتورته على حساب المنصة.') }}</x-slot:subtitle>
    <x-slot:actions>
        @if ($branches->count() > 1)
            <form method="GET"><label class="sr-only" for="d-branch">{{ __('الفرع') }}</label>
                <select id="d-branch" name="branch" class="input" onchange="this.form.submit()">@foreach ($branches as $b)<option value="{{ $b->id }}" @selected($b->id === $branch->id)>{{ $b->name }}</option>@endforeach</select></form>
        @endif
        @if ($channels->isNotEmpty())<button type="button" class="btn btn-ghost" onclick='openForm("dlg-pause", {minutes: 30})'>{{ __('إيقاف مؤقت') }}</button>@endif
        @can('settings')<a href="{{ route('restaurant.delivery-apps.index') }}" class="btn btn-ghost">{{ __('الإعدادات') }}</a>@endcan
    </x-slot:actions>

    @if ($channels->isEmpty())
        <div class="card text-sm">{{ __('لا توجد منصات مربوطة بهذا الفرع.') }} @can('settings')<a href="{{ route('restaurant.delivery-apps.index') }}" class="font-semibold underline underline-offset-4">{{ __('اربط منصة') }}</a>@endcan</div>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-2 text-sm">
            @foreach ($channels as $c)
                <span class="inline-flex items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 dark:border-slate-700">
                    <span @class(['size-2 rounded-full', 'bg-slate-900 dark:bg-white' => ! $c->paused(), 'bg-slate-300 dark:bg-slate-600' => $c->paused()]) aria-hidden="true"></span>
                    {{ $c->label() }}
                    @if ($c->paused())<span class="text-xs text-slate-500">{{ __('متوقف حتى :t', ['t' => $c->paused_until->timezone($tz)->format('H:i')]) }}</span>@endif
                </span>
            @endforeach
            @if ($channels->contains(fn ($c) => $c->paused()))
                <form method="POST" action="{{ route('restaurant.delivery.pause', ['branch' => $branch->id]) }}">@csrf<input type="hidden" name="minutes" value="0"><button class="btn btn-primary !py-1">{{ __('استئناف الاستقبال') }}</button></form>
            @endif
        </div>
    @endif

    <div id="board" data-feed="{{ route('restaurant.delivery.feed', ['branch' => $branch->id]) }}" data-new="{{ $orders->where('status', 'new')->count() }}">
        @include('restaurant.partials.delivery-board')
    </div>

    <section class="card mt-6 !p-4" aria-labelledby="rep-title">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <h2 id="rep-title" class="font-bold">{{ __('المبيعات حسب المنصة') }}</h2>
            <form method="GET" class="flex flex-wrap items-end gap-2 text-sm">
                <input type="hidden" name="branch" value="{{ $branch->id }}">
                <div><label class="label" for="r-from">{{ __('من') }}</label><input id="r-from" type="date" name="from" value="{{ $from }}" class="input !py-1.5"></div>
                <div><label class="label" for="r-to">{{ __('إلى') }}</label><input id="r-to" type="date" name="to" value="{{ $to }}" class="input !py-1.5"></div>
                <button class="btn btn-ghost !py-1.5">{{ __('عرض') }}</button>
            </form>
        </div>
        @if (! $report)
            <p class="mt-3 text-sm text-slate-500">{{ __('لا طلبات في هذه الفترة.') }}</p>
        @else
            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[640px] whitespace-nowrap text-sm">
                    <thead class="text-slate-500"><tr><th class="py-1 text-start">{{ __('المنصة') }}</th><th class="text-end">{{ __('الطلبات') }}</th><th class="text-end">{{ __('المبيعات') }}</th><th class="text-end">{{ __('العمولة المتوقعة') }}</th><th class="text-end">{{ __('الصافي') }}</th><th class="text-end">{{ __('مرفوض أو ملغي') }}</th><th class="text-end">{{ __('متوسط التحضير') }}</th></tr></thead>
                    <tbody class="divide-y divide-slate-100 tabular-nums dark:divide-slate-800">
                        @foreach ($report as $r)
                            <tr><td class="py-1.5">{{ $r['label'] }}</td><td class="text-end">{{ $r['orders'] }}</td><td class="text-end">{{ number_format($r['total'], 2) }}</td><td class="text-end">{{ number_format($r['commission'], 2) }}</td><td class="text-end font-semibold">{{ number_format($r['net'], 2) }}</td><td class="text-end">{{ $r['rejected'] }}</td><td class="text-end">{{ $r['avg_prep'] !== null ? __(':m دقيقة', ['m' => $r['avg_prep']]) : '—' }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t border-slate-200 font-bold tabular-nums dark:border-slate-700"><tr><td class="py-1.5">{{ __('الإجمالي') }}</td><td class="text-end">{{ array_sum(array_column($report, 'orders')) }}</td><td class="text-end">{{ number_format(array_sum(array_column($report, 'total')), 2) }}</td><td class="text-end">{{ number_format(array_sum(array_column($report, 'commission')), 2) }}</td><td class="text-end">{{ number_format(array_sum(array_column($report, 'net')), 2) }}</td><td class="text-end">{{ array_sum(array_column($report, 'rejected')) }}</td><td></td></tr></tfoot>
                </table>
            </div>
        @endif
    </section>

    <x-form-dialog id="dlg-reject" :label="__('رفض')" :action="route('restaurant.delivery.index')" :title="__('رفض الطلب')" :submit="__('رفض')">
        <div class="sm:col-span-2"><label class="label" for="rj-reason">{{ __('السبب') }}</label>
            <input id="rj-reason" name="reason" class="input" required maxlength="200" list="rj-reasons"><datalist id="rj-reasons"><option value="{{ __('صنف غير متوفر') }}"><option value="{{ __('المطعم مشغول') }}"><option value="{{ __('المطعم مغلق') }}"></datalist></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-cancel" :label="__('إلغاء')" :action="route('restaurant.delivery.index')" :title="__('إلغاء طلب مقبول')" :submit="__('إلغاء الطلب')">
        <div class="sm:col-span-2"><label class="label" for="cn-reason">{{ __('السبب') }}</label><input id="cn-reason" name="reason" class="input" required maxlength="200"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('يُلغى ما وصل المطبخ بتذكرة إلغاء، ويصل الإلغاء المنصة.') }}</p>
    </x-form-dialog>
    @if ($channels->isNotEmpty())
        <x-form-dialog id="dlg-pause" :label="__('إيقاف')" :action="route('restaurant.delivery.pause', ['branch' => $branch->id])" :title="__('إيقاف استقبال الطلبات مؤقتًا')" :submit="__('إيقاف')">
            <div><label class="label" for="p-min">{{ __('المدة') }}</label><select id="p-min" name="minutes" class="input">@foreach ([15, 30, 60, 120, 240] as $m)<option value="{{ $m }}">{{ $m < 60 ? __(':m دقيقة', ['m' => $m]) : __(':h ساعة', ['h' => $m / 60]) }}</option>@endforeach</select></div>
            <div><label class="label" for="p-ch">{{ __('المنصات') }}</label><select id="p-ch" name="channel" class="input"><option value="">{{ __('كل المنصات') }}</option>@foreach ($channels as $c)<option value="{{ $c->id }}">{{ $c->label() }}</option>@endforeach</select></div>
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('لنفاد صنف: علّمه «نفد» من نقطة البيع أو شاشة المطبخ فيتوقف في كل المنصات حتى نهاية اليوم.') }}</p>
        </x-form-dialog>
    @endif

    <script>
        // تحديث الأعمدة كل 15 ثانية (إلا والمستخدم يكتب أو نافذة مفتوحة)، وتنبيه صوتي حين يصل طلب جديد
        (() => {
            const board = document.getElementById('board');
            let known = +board.dataset.new;
            const beep = () => { try { const a = new AudioContext(), o = a.createOscillator(), g = a.createGain(); o.frequency.value = 880; o.connect(g); g.connect(a.destination); g.gain.setValueAtTime(.2, a.currentTime); o.start(); o.stop(a.currentTime + .35); } catch (e) {} };
            setInterval(async () => {
                if (document.querySelector('dialog[open]') || board.contains(document.activeElement)) return;
                try {
                    const r = await fetch(board.dataset.feed, {headers: {Accept: 'application/json'}});
                    if (!r.ok) return;
                    const d = await r.json();
                    board.innerHTML = d.html;
                    if (d.new > known) beep();
                    known = d.new;
                } catch (e) {}
            }, 15000);
        })();
    </script>
</x-layouts.app>
