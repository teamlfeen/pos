{{-- تعديل الطلب المجدول (TAS-3403): عرض المطعم بانتظار موافقة العميل، أو طلب العميل بانتظار المطعم، وسجل التعديلات، و«تعديل الطلب» --}}
@php
    $money = fn ($v) => number_format((float) $v, 2);
    $open = $changes['open'];
@endphp
@if ($open)
    @php
        $b = $open['before']; $a = $open['after']; $mine = $open['by'] === 'customer';
        $diff = $open['diff'];
    @endphp
    <section id="rcChange" class="rc-card mb-3 rounded-2xl border-2 border-slate-900 bg-white p-4 shadow-sm dark:border-white dark:bg-slate-900 print:hidden" data-change="{{ $open['id'] }}">
        <div class="flex items-start justify-between gap-3">
            <h2 class="text-base font-bold">
                @if ($open['status'] === 'awaiting_payment') {{ __('ادفع الفرق لتأكيد التعديل') }}
                @elseif ($mine) {{ __('طلب التعديل بانتظار موافقة المطعم') }}
                @else {{ __('تعديل بانتظار موافقتك') }} @endif
            </h2>
            <span class="shrink-0 rounded-full border border-current px-2 py-0.5 text-xs font-semibold" title="{{ __('آخر موعد للرد') }}">
                {{ __('حتى :t', ['t' => \Illuminate\Support\Carbon::parse($open['expires_at'])->tz(config('app.display_timezone'))->format('H:i')]) }}
            </span>
        </div>
        @if ($open['reason'])<p class="mt-1 text-sm text-slate-600 dark:text-slate-300"><span class="font-semibold">{{ $mine ? __('ملاحظتك') : __('سبب المطعم') }}:</span> {{ $open['reason'] }}</p>@endif

        <div class="mt-3 grid grid-cols-2 gap-2 text-sm">
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <div class="mb-1 text-xs font-semibold text-slate-500 dark:text-slate-400">{{ __('الطلب الحالي') }}</div>
                @if ($b['at'] !== $a['at'])<div class="mb-1 font-medium">{{ \App\Services\MenuOrderChanges::when($b['at']) }}</div>@endif
                <ul class="space-y-0.5">@foreach ($b['items'] as $i)<li><span class="tabular-nums">{{ rtrim(rtrim(number_format((float) $i['quantity'], 3, '.', ''), '0'), '.') }}</span> × {{ $i['name'] }}</li>@endforeach</ul>
                <div class="mt-2 border-t border-dashed border-slate-300 pt-1 font-bold tabular-nums dark:border-slate-700">{{ $money($b['total']) }} ⃁</div>
            </div>
            <div class="rounded-xl border border-slate-900 p-3 dark:border-white">
                <div class="mb-1 text-xs font-semibold">{{ __('بعد التعديل') }}</div>
                @if ($b['at'] !== $a['at'])<div class="mb-1 font-bold">{{ \App\Services\MenuOrderChanges::when($a['at']) }}</div>@endif
                <ul class="space-y-0.5">@foreach ($a['items'] as $i)<li><span class="tabular-nums">{{ rtrim(rtrim(number_format((float) $i['quantity'], 3, '.', ''), '0'), '.') }}</span> × {{ $i['name'] }}@if (! empty($i['mods']))<span class="block text-xs text-slate-500 dark:text-slate-400">{{ $i['mods'] }}</span>@endif</li>@endforeach</ul>
                <div class="mt-2 border-t border-dashed border-slate-300 pt-1 font-bold tabular-nums dark:border-slate-700">{{ $money($a['total']) }} ⃁</div>
            </div>
        </div>
        @if (($a['notes'] ?? null) !== ($b['notes'] ?? null) && $a['notes'])<p class="mt-2 text-sm"><span class="text-slate-500 dark:text-slate-400">{{ __('ملاحظة الطلب') }}:</span> {{ $a['notes'] }}</p>@endif
        <p class="mt-2 text-sm font-semibold">
            @if (abs($diff) < 0.005) {{ __('لا يتغير المبلغ.') }}
            @elseif ($changes['paid'] && $diff < 0) {{ __('يُرد إليك :a إلى وسيلة الدفع نفسها عند القبول.', ['a' => $money(-$diff)]) }}
            @elseif ($open['status'] === 'awaiting_payment') {{ $mine ? __('وافق المطعم على تعديلك. ادفع الفرق :a لتأكيده.', ['a' => $money($diff)]) : __('قبلت التعديل. ادفع الفرق :a لتأكيده.', ['a' => $money($diff)]) }}
            @elseif ($changes['paid']) {{ __('تدفع الفرق :a بعد القبول.', ['a' => $money($diff)]) }}
            @else {{ __('الإجمالي الجديد :a يُدفع عند الاستلام.', ['a' => $money($a['total'])]) }} @endif
        </p>

        <div class="mt-3 grid gap-2 {{ $mine || $open['status'] === 'awaiting_payment' ? '' : 'grid-cols-2' }}">
            @if ($open['status'] === 'awaiting_payment')
                @if ($changes['pay_url'])<a href="{{ $changes['pay_url'] }}" class="btn btn-primary justify-center">{{ __('ادفع الفرق :a', ['a' => $money($diff)]) }}</a>@endif
            @elseif ($mine)
                <button type="button" class="btn btn-ghost justify-center" data-change-act="cancel">{{ __('سحب طلب التعديل') }}</button>
            @else
                <button type="button" class="btn btn-primary justify-center" data-change-act="accept">{{ __('قبول التعديل') }}</button>
                <button type="button" class="btn btn-ghost justify-center" data-change-act="reject" data-confirm="{{ $changes['paid'] ? __('سيُلغى الطلب ويُرد المبلغ المدفوع إلى وسيلة الدفع نفسها. هل تريد الرفض؟') : __('سيُلغى الطلب. هل تريد الرفض؟') }}">{{ __('رفض وإلغاء الطلب') }}</button>
            @endif
        </div>
    </section>
@endif

@if ($changes['can'])
    <section class="mb-3 print:hidden">
        <button type="button" id="rcEditOpen" class="btn btn-ghost w-full justify-center bg-white dark:bg-slate-900">{{ __('تعديل الطلب') }}</button>
        <p class="mt-1 text-center text-xs text-slate-500 dark:text-slate-400">{{ __('متاح حتى :t، ويصل التعديل إلى المطعم ليوافق عليه.', ['t' => $changes['until']]) }}</p>
        <form id="rcEdit" hidden class="rc-card mt-2 space-y-3 rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <h2 class="font-bold">{{ __('تعديل الطلب') }}</h2>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800" id="rcEditItems">
                @foreach ($changes['items'] as $k => $i)
                    <li class="flex items-center gap-3 py-2" data-line="{{ $k }}" data-qty="{{ (float) $i['quantity'] }}">
                        <span class="min-w-0 flex-1 truncate">{{ $i['name'] }}@if (! empty($i['mods']))<span class="block truncate text-xs text-slate-500 dark:text-slate-400">{{ $i['mods'] }}</span>@endif</span>
                        <span class="inline-flex items-center rounded-full border border-slate-300 dark:border-slate-700">
                            <button type="button" class="size-9 text-lg" data-step="-1" aria-label="{{ __('إنقاص') }}">−</button>
                            <output class="w-8 text-center font-bold tabular-nums">{{ rtrim(rtrim(number_format((float) $i['quantity'], 3, '.', ''), '0'), '.') }}</output>
                            <button type="button" class="size-9 text-lg" data-step="1" aria-label="{{ __('زيادة') }}">+</button>
                        </span>
                    </li>
                @endforeach
            </ul>
            @if ($changes['slots'])
                <label class="block text-sm font-semibold">{{ __('الموعد') }}
                    <select name="at" class="input mt-1 w-full">
                        @foreach ($changes['slots'] as $day)
                            <optgroup label="{{ $day['label'] }}">@foreach ($day['slots'] as $s)<option value="{{ $s['at'] }}" @selected($s['at'] === $changes['at'])>{{ $day['label'] }} {{ $s['time'] }}</option>@endforeach</optgroup>
                        @endforeach
                        @if (! collect($changes['slots'])->pluck('slots')->flatten(1)->pluck('at')->contains($changes['at']))<option value="{{ $changes['at'] }}" selected>{{ $at }}</option>@endif
                    </select>
                </label>
            @endif
            <label class="block text-sm font-semibold">{{ __('ملاحظة الطلب') }}<textarea name="notes" rows="2" maxlength="300" class="input mt-1 w-full">{{ $notes }}</textarea></label>
            <div class="grid grid-cols-2 gap-2">
                <button type="submit" class="btn btn-primary justify-center">{{ __('أرسل التعديل') }}</button>
                <button type="button" class="btn btn-ghost justify-center" id="rcEditClose">{{ __('إلغاء') }}</button>
            </div>
        </form>
    </section>
@endif

@if ($changes['history'])
    <section class="rc-card mb-3 rounded-2xl border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
        <h2 class="mb-2 font-bold">{{ collect($changes['history'])->contains('status', 'rejected') ? __('سجل التعديلات') : __('عُدّل الطلب') }}</h2>
        <ol class="space-y-2">
            @foreach ($changes['history'] as $h)
                <li class="border-s-2 border-slate-300 ps-3 dark:border-slate-700">
                    <div class="text-xs text-slate-500 dark:text-slate-400">{{ $h['by'] === 'merchant' ? __('باقتراح المطعم') : __('بطلب منك') }} · <span dir="ltr">{{ \Illuminate\Support\Carbon::parse($h['decided_at'])->tz(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></div>
                    <div>{{ $h['summary'] }}</div>
                    @if ($h['status'] === 'rejected')<div class="text-xs font-semibold">{{ $h['by'] === 'merchant' ? __('رفضتَ هذا الاقتراح، فأُلغي الطلب.') : __('رفض المطعم هذا الطلب، وبقي الطلب كما كان.') }}</div>@endif
                    @if ($h['refunded'])<div class="text-xs">{{ __('رُد :a إلى وسيلة الدفع', ['a' => $money($h['refunded'])]) }}</div>@endif
                </li>
            @endforeach
        </ol>
    </section>
@endif

@if ($open || $changes['can'])
<script>
    (() => {
        const base = @js($changes['url']), csrf = @js(csrf_token()), fail = @js(__('تعذّر الإرسال. حاول مرة أخرى.'));
        const send = async (url, body) => {
            const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf}, body: JSON.stringify(body || {})});
            const x = await r.json().catch(() => ({}));
            if (!r.ok) { alert(Object.values(x.errors || {}).flat()[0] || x.message || fail); return null; }
            return x;
        };
        document.querySelectorAll('[data-change-act]').forEach((b) => b.addEventListener('click', async () => {
            if (b.dataset.confirm && !confirm(b.dataset.confirm)) return;
            b.disabled = true;
            const x = await send(base + '/' + b.closest('[data-change]').dataset.change + '/' + b.dataset.changeAct);
            b.disabled = false;
            if (x) x.pay_url ? (location.href = x.pay_url) : location.reload();
        }));
        const form = document.getElementById('rcEdit');
        if (!form) return;
        const lines = @js(array_values($changes['items']));
        document.getElementById('rcEditOpen').addEventListener('click', () => { form.hidden = false; form.scrollIntoView({behavior: 'smooth', block: 'start'}); });
        document.getElementById('rcEditClose').addEventListener('click', () => { form.hidden = true; });
        form.addEventListener('click', (e) => {
            const s = e.target.closest('[data-step]');
            if (!s) return;
            const li = s.closest('[data-line]'), q = Math.max(0, Math.min(500, +li.dataset.qty + +s.dataset.step));
            li.dataset.qty = q;
            li.querySelector('output').textContent = q;
            li.classList.toggle('opacity-50', q === 0);
        });
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const items = [...form.querySelectorAll('[data-line]')].filter((li) => +li.dataset.qty > 0).map((li) => {
                const l = lines[+li.dataset.line];
                return {product_id: l.product_id, quantity: +li.dataset.qty, modifiers: l.modifiers || [], note: l.note || null};
            });
            if (!items.length) { alert(@js(__('أبقِ صنفًا واحدًا على الأقل، أو اطلب من المطعم إلغاء الطلب.'))); return; }
            const x = await send(base, {items, at: form.at?.value || null, notes: form.notes.value});
            if (x) location.reload();
        });
    })();
</script>
@endif
