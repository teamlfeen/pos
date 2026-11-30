@php
    use App\Models\DigitalCode;
    use App\Services\DigitalGoods;
    $tz = config('app.display_timezone');
    $f = fn ($v) => number_format((float) $v, 2);
    $n = fn ($k) => (int) ($counts[$k] ?? 0);
    $tones = ['available' => 'badge-good', 'reserved' => 'badge-warn', 'sold' => 'badge', 'void' => 'badge-bad'];
    $low = $product->digital_kind === 'codes' && $available <= (int) DigitalGoods::setting($product, 'low_at');
@endphp
<x-layouts.app :title="$product->name">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('digital.index') }}" class="text-sm text-slate-500 hover:text-brand-600">→ {{ __('المنتجات الرقمية') }}</a>
            <p class="mt-1 text-sm text-slate-500">{{ __(DigitalGoods::KINDS[$product->digital_kind] ?? '') }} · <span dir="ltr">#{{ $product->sku }}</span></p>
        </div>
        @can('stock')
            <div class="flex flex-wrap gap-2">
                @if ($product->digital_kind === 'codes')<button type="button" class="btn btn-primary" onclick="act('dlg-codes')">+ {{ __('استيراد رموز') }}</button>@endif
                @if ($product->digital_kind === 'file')<button type="button" class="btn btn-primary" onclick="act('dlg-file')">{{ empty($product->digital['file']) ? __('رفع الملف') : __('استبدال الملف') }}</button>@endif
            </div>
        @endcan
    </div>

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        @if ($product->digital_kind === 'codes')
            <x-stat :label="__('متاح للبيع')" :value="number_format($available)" :tone="$low ? 'bad' : 'good'" :hint="$low ? __('قارب على النفاد — استورد رموزًا') : __('غير مباع وغير منتهٍ')" />
            <x-stat :label="__('محجوز لطلبات')" :value="number_format($n('reserved'))" :hint="__('سُلِّم بعد الدفع، والفاتورة لم تصدر')" />
            <x-stat :label="__('مباع')" :value="number_format($n('sold'))" />
            <x-stat :label="__('ملغى')" :value="number_format($n('void'))" :hint="__('تالف، أو مرتجع لم يُعد إلى المخزون')" />
        @else
            <x-stat :label="__('وحدات سُلِّمت')" :value="number_format($deliveries->whereNull('revoked_at')->count())" />
            <x-stat :label="__('فُتحت أو حُمِّلت')" :value="number_format($deliveries->whereNotNull('opened_at')->count())" />
            @if ($product->digital_kind === 'file')
                <x-stat :label="__('الملف')" :value="empty($product->digital['file']) ? __('لم يُرفع') : DigitalGoods::size($product->digital['file_size'] ?? 0)" :tone="empty($product->digital['file']) ? 'bad' : null" :hint="$product->digital['file_name'] ?? __('ارفع الملف قبل البيع')" />
                <x-stat :label="__('حد التحميل')" :value="DigitalGoods::setting($product, 'max_downloads')" :hint="__('الرابط صالح :n يومًا', ['n' => DigitalGoods::setting($product, 'link_days')])" />
            @else
                <x-stat :label="__('قالب الترخيص')" :value="DigitalGoods::setting($product, 'pattern')" />
            @endif
        @endif
    </div>

    @if ($codes)
        <form method="GET" class="card mb-4 space-y-3">
            <div class="flex flex-wrap gap-1">@foreach ([...DigitalCode::STATUSES, 'all' => 'الكل'] as $k => $label)<a href="{{ route('digital.product', [$product, 'status' => $k]) }}" @class(['btn !py-1.5', 'btn-primary' => $status === $k, 'btn-ghost' => $status !== $k])>{{ __($label) }}@if ($k !== 'all') <span class="tabular-nums opacity-70">{{ $n($k) }}</span>@endif</a>@endforeach</div>
            <input type="hidden" name="status" value="{{ $status }}">
            <div class="flex gap-2 sm:w-96"><input name="q" value="{{ request('q') }}" class="input min-w-0 flex-1 !py-1.5 font-mono placeholder:font-sans" dir="ltr" placeholder="{{ __('الرمز كاملًا أو آخر أحرفه') }}" aria-label="{{ __('بحث') }}"><button class="btn btn-ghost !py-1.5">{{ __('بحث') }}</button></div>
        </form>
        <div class="card mb-4 overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('العميل / المستند') }}</th><th>{{ __('ينتهي') }}</th><th class="text-end">{{ __('التكلفة') }}</th><th>{{ __('الدفعة') }}</th><th></th></tr></thead>
                <tbody>
                @forelse ($codes as $c)
                    <tr>
                        <td class="whitespace-nowrap font-mono" dir="ltr">{{ $c->masked() }}</td>
                        <td><span class="badge {{ $tones[$c->status] ?? '' }} whitespace-nowrap">{{ __(DigitalCode::STATUSES[$c->status]) }}</span>@if ($c->status === 'available' && $c->isExpired()) <span class="badge badge-bad">{{ __('منتهٍ') }}</span>@endif</td>
                        <td class="min-w-36 text-sm">{{ $c->party?->name ?? ($c->invoice ? __('عميل نقدي') : '—') }}@if ($c->invoice)<div><a href="{{ route('invoices.show', $c->invoice) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $c->invoice->number }}</a></div>@elseif ($c->order)<div><a href="{{ route('online-orders.show', $c->order) }}" class="text-xs text-slate-500 hover:underline" dir="ltr">{{ $c->order->number }}</a></div>@endif</td>
                        <td class="whitespace-nowrap text-sm tabular-nums" dir="ltr">{{ $c->expires_on?->format('Y-m-d') ?? '—' }}</td>
                        <td class="text-end tabular-nums">{{ $f($c->cost) }}</td>
                        <td class="whitespace-nowrap text-xs text-slate-500" dir="ltr">{{ $c->batch }}</td>
                        <td class="whitespace-nowrap text-end">@can('stock')<button type="button" class="me-3 text-sm text-slate-500 hover:text-brand-600" data-reveal="{{ route('digital.reveal', $c->id) }}">{{ __('إظهار والسجل') }}</button>@if ($c->status === 'available')<button type="button" class="text-sm text-rose-600 hover:underline" onclick="act('dlg-void', '{{ route('digital.void', $c->id) }}')">{{ __('إلغاء') }}</button>@endif @endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ $n('available') + $n('sold') + $n('void') + $n('reserved') ? __('لا توجد رموز بهذه الحالة.') : __('لا توجد رموز بعد — استوردها بلصقها أو من ملف CSV.') }}</td></tr>
                @endforelse
                </tbody>
            </table>
            <div class="mt-3">{{ $codes->links() }}</div>
        </div>
    @endif

    <div class="card overflow-x-auto">
        <h2 class="mb-3 font-bold">{{ __('التسليمات') }}</h2>
        <table class="table">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('العميل') }}</th><th>{{ __('المستند') }}</th><th>{{ __('التسليم') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($deliveries as $d)
                <tr>
                    <td class="whitespace-nowrap text-sm tabular-nums" dir="ltr">{{ $d->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                    <td class="text-sm">{{ $d->party?->name ?? __('عميل نقدي') }}</td>
                    <td class="whitespace-nowrap text-sm">@if ($d->invoice)<a href="{{ route('invoices.show', $d->invoice) }}" class="hover:underline" dir="ltr">{{ $d->invoice->number }}</a>@elseif ($d->order)<a href="{{ route('online-orders.show', $d->order) }}" class="hover:underline" dir="ltr">{{ $d->order->number }}</a>@endif</td>
                    <td class="whitespace-nowrap text-sm">@if ($d->kind === 'codes')<span class="font-mono" dir="ltr">•••• {{ $d->code?->hint }}</span>@elseif ($d->kind === 'file'){{ __(':n من :max تحميل', ['n' => $d->downloads, 'max' => $d->max_downloads ?? '∞']) }}@else{{ __('ترخيص') }}@endif</td>
                    <td><span class="badge whitespace-nowrap">{{ $d->statusLabel() }}</span>@if ($d->emailed_at) <span class="text-xs text-slate-500">{{ __('أُرسل بالبريد') }}</span>@endif</td>
                    <td class="whitespace-nowrap text-end">
                        @unless ($d->isRevoked())
                            <a href="{{ $d->url() }}" target="_blank" rel="noopener" class="me-3 text-sm text-slate-500 hover:text-brand-600">{{ __('الصفحة') }}</a>
                            <button type="button" class="me-3 text-sm text-slate-500 hover:text-brand-600" onclick="act('dlg-email', '{{ route('digital.email', $d->id) }}', {email: @js($d->party?->email)})">{{ __('بريد') }}</button>
                            <a href="{{ DigitalGoods::whatsappUrl($d->party?->phone, DigitalGoods::whatsappText(collect([$d]), auth()->user()->establishment->name)) }}" target="_blank" rel="noopener" class="me-3 text-sm text-slate-500 hover:text-brand-600">{{ __('واتساب') }}</a>
                            @can('stock')<button type="button" class="text-sm text-rose-600 hover:underline" onclick="act('dlg-revoke', '{{ route('digital.revoke', $d->id) }}')">{{ __('إيقاف') }}</button>@endcan
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-8 text-center text-slate-500">{{ __('لا توجد تسليمات بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @can('stock')
        @if ($product->digital_kind === 'codes')
            <x-form-dialog id="dlg-codes" :label="__('استيراد رموز')" :action="route('digital.import', $product)" multipart wide :hint="__('رمز في كل سطر، أو ملف CSV أول عمود فيه الرمز. المكرر يُتجاوز، والرموز تُحفظ مشفّرة.')">
                <div class="sm:col-span-2"><label class="label" for="dc-codes">{{ __('الرموز') }}</label><textarea id="dc-codes" name="codes" rows="8" class="input font-mono" dir="ltr" placeholder="AB12-CD34-EF56&#10;GH78-IJ90-KL12"></textarea></div>
                <div class="sm:col-span-2"><label class="label" for="dc-file">{{ __('أو ملف CSV') }}</label><input id="dc-file" name="file" type="file" accept=".csv,.txt,text/csv,text/plain" class="input"></div>
                <div><label class="label" for="dc-cost">{{ __('تكلفة الرمز') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="dc-cost" name="cost" type="number" step="0.01" min="0" class="input" dir="ltr"></div>
                <div><label class="label" for="dc-exp">{{ __('تاريخ الانتهاء') }} <span class="text-xs font-normal text-slate-400">({{ __('اختياري') }})</span></label><input id="dc-exp" name="expires_on" type="date" class="input" dir="ltr"></div>
            </x-form-dialog>
            <x-form-dialog id="dlg-void" :label="__('إلغاء رمز')" action="#" :hint="__('الرمز الملغى لا يُباع. استخدمه للرمز التالف أو المكرر عند المورد.')">
                <div class="sm:col-span-2"><label class="label" for="dv-note">{{ __('السبب') }}</label><input id="dv-note" name="note" class="input" maxlength="200"></div>
            </x-form-dialog>
        @endif
        @if ($product->digital_kind === 'file')
            <x-form-dialog id="dlg-file" :label="__('ملف المنتج')" :action="route('digital.upload', $product)" multipart :hint="__('الحد 100 ميجابايت. يُحفظ خارج الموقع العام، ويُحمَّل برابط موقّع مؤقت فقط.')">
                <div class="sm:col-span-2"><label class="label" for="df-file">{{ __('الملف') }}</label><input id="df-file" name="file" type="file" required class="input"></div>
            </x-form-dialog>
        @endif
        <x-form-dialog id="dlg-revoke" :label="__('إيقاف التسليم')" action="#" :hint="__('يتوقف رابط التسليم، ويُلغى الرمز فلا يعود إلى المخزون.')">
            <div class="sm:col-span-2"><label class="label" for="dr-reason">{{ __('السبب') }}</label><input id="dr-reason" name="reason" class="input" maxlength="200"></div>
        </x-form-dialog>
    @endcan
    <x-form-dialog id="dlg-email" :label="__('إرسال بالبريد')" action="#">
        <div class="sm:col-span-2"><label class="label" for="de-email">{{ __('البريد الإلكتروني') }}</label><input id="de-email" name="email" type="email" required class="input" dir="ltr" maxlength="190"></div>
    </x-form-dialog>

    <dialog id="dlg-code" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800"><h3 class="text-lg font-bold">{{ __('الرمز وسجله') }}</h3><button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button></div>
        <div class="space-y-4 px-6 py-5">
            <code class="block rounded-xl bg-slate-100 px-3 py-2 text-center font-mono text-lg tracking-wider dark:bg-slate-800" dir="ltr" data-code></code>
            <ol class="space-y-2 text-sm" data-logs></ol>
        </div>
    </dialog>
    <script>
        // نوافذ إجراء (لا إضافة ولا تعديل): العنوان اسم الإجراء، والإرسال POST
        function act(id, url = null, values = {}) { openForm(id, values, url, 'POST'); const d = document.getElementById(id); d.querySelector('[data-title]').textContent = d.dataset.label; }
        document.querySelectorAll('[data-reveal]').forEach(b => b.addEventListener('click', async () => {
            const res = await fetch(b.dataset.reveal, {headers: {Accept: 'application/json'}}).catch(() => null);
            if (!res?.ok) { window.toast(__('تعذّر إظهار الرمز.'), 'error'); return; }
            const d = await res.json(), dlg = document.getElementById('dlg-code'), esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
            dlg.querySelector('[data-code]').textContent = d.code;
            dlg.querySelector('[data-logs]').innerHTML = d.logs.map(l => `<li class="flex justify-between gap-3"><span><b>${esc(l.action)}</b>${l.ref ? ` · <bdi dir="ltr">${esc(l.ref)}</bdi>` : ''}${l.note ? `<span class="block text-xs text-slate-500">${esc(l.note)}</span>` : ''}</span><span class="shrink-0 text-xs text-slate-500" dir="ltr">${esc(l.at)}${l.user ? ' · ' + esc(l.user) : ''}</span></li>`).join('');
            dlg.showModal();
        }));
    </script>
</x-layouts.app>
