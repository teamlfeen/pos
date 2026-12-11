{{-- حقل المسح (TAS-3370): قارئ الباركود يكتب الرمز ويضغط Enter، فيُرسل بـ fetch وتظهر النتيجة في السجل تحته بلا إعادة تحميل.
     $url الوجهة، و$points/$point لاختيار المحطة (اختياري)، و$hint وصف قصير. data.count يحدّث [data-scan-count] وdata.received يحدّث [data-scan-received] --}}
<div class="card" data-scanner data-url="{{ $url }}">
    <form class="flex flex-wrap items-end gap-2" onsubmit="event.preventDefault(); scanSubmit(this)">
        @isset($points)
            <div class="w-full sm:w-64">
                <label class="label" for="scan-point">{{ __('المحطة') }}</label>
                <select id="scan-point" name="point" class="input" onchange="location.search = '?point=' + this.value">
                    @foreach ($points as $p)<option value="{{ $p->id }}" @selected($p->id === $point?->id)>{{ $p->displayName() }} · {{ $p->typeLabel() }}</option>@endforeach
                </select>
            </div>
        @endisset
        <div class="min-w-56 flex-1">
            <label class="label" for="scan-code">{{ $label ?? __('امسح الباركود أو اكتب رقم البوليصة') }}</label>
            <input id="scan-code" name="code" class="input text-lg tabular-nums" dir="ltr" autocomplete="off" autofocus required maxlength="40" placeholder="123456789012-01">
        </div>
        <button class="btn btn-primary">{{ $submit ?? __('مسح الرمز') }}</button>
    </form>
    @if (! empty($hint))<p class="mt-2 text-xs text-slate-500">{{ $hint }}</p>@endif
    <ol class="mt-3 space-y-1.5 empty:hidden" data-scan-log aria-live="polite"></ol>
</div>
@once
<script>
    async function scanSubmit(form) {
        const box = form.closest('[data-scanner]'), input = form.querySelector('[name=code]'), log = box.querySelector('[data-scan-log]');
        const body = new FormData(form);
        input.value = ''; input.focus();
        const res = await fetch(box.dataset.url, {method: 'POST', body, headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}});
        const data = await res.json().catch(() => ({}));
        const li = document.createElement('li');
        li.className = 'flex flex-wrap items-center gap-x-3 gap-y-1 rounded-lg border px-3 py-2 text-sm ' + (res.ok ? 'border-slate-200 dark:border-slate-700' : 'border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-300');
        if (res.ok) {
            const a = document.createElement('a'); a.href = data.url; a.target = '_blank'; a.dir = 'ltr'; a.className = 'font-bold tabular-nums underline'; a.textContent = data.number;
            const info = document.createElement('span'); info.textContent = data.status + ' · ' + data.receiver + ' · ' + data.city;
            li.append(a, info);
            if (data.total) {
                const p = document.createElement('span'), missing = data.total - data.scanned;
                p.className = 'badge ' + (missing > 0 ? '!border-amber-400 !text-amber-700 dark:!text-amber-300' : '');
                p.textContent = missing > 0 ? __(':n من :t قطع — ناقص :m').replace(':n', data.scanned).replace(':t', data.total).replace(':m', missing) : __('كل القطع (:t)').replace(':t', data.total);
                li.append(p);
            }
            document.querySelectorAll('[data-scan-count]').forEach(el => { if (data.count !== undefined) el.textContent = data.count; });
            document.querySelectorAll('[data-scan-received]').forEach(el => { if (data.received !== undefined) el.textContent = data.received; });
        } else {
            li.textContent = data.message || __('تعذّر المسح.');
            window.toast(li.textContent, 'error');
        }
        log.prepend(li);
        while (log.children.length > 15) log.lastChild.remove();
    }
</script>
@endonce
