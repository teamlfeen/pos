<x-layouts.app :title="__('الفواتير')">
    <x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx', 'page' => null]) }}" class="btn btn-ghost" title="{{ __('تصدير الفواتير بالتصفية نفسها إلى Excel') }}">{{ __('تصدير Excel') }}</a></x-slot:actions>
    @php $sale = $totals['sale'] ?? null; $cn = $totals['credit_note'] ?? null; @endphp
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat :label="__('المبيعات')" :value="(float) ($sale->t ?? 0)" money icon="cart" :hint="__(':count فاتورة · ضريبة :vat', ['count' => (int) ($sale->c ?? 0), 'vat' => number_format((float) ($sale->v ?? 0), 2)])" />
        <x-stat :label="__('المرتجعات')" :value="(float) ($cn->t ?? 0)" money icon="return" :tone="($cn->t ?? 0) > 0 ? 'bad' : null" :hint="__(':count إشعار دائن', ['count' => (int) ($cn->c ?? 0)])" />
        <x-stat :label="__('الصافي')" :value="(float) ($sale->t ?? 0) - (float) ($cn->t ?? 0)" money icon="wallet" />
    </div>

    @if ($pendingLinks->isNotEmpty())
        {{-- طلبات على رابط دفع لم يُدفع (TAS-3017): تصدر فواتيرها تلقائيًا بعد الدفع --}}
        <section class="card mb-4 space-y-2" data-pending-links>
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-bold">{{ __('بانتظار الدفع بالرابط') }} <span class="badge badge-warn">{{ $pendingLinks->count() }}</span></h2><p class="text-xs text-slate-500">{{ __('تصدر الفاتورة تلقائيًا بعد نجاح الدفع.') }}</p></div>
            @foreach ($pendingLinks as $pl)
                @php $plp = \App\Http\Controllers\PosController::payLinkPayload($pl); @endphp
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                    <bdi dir="ltr" class="font-semibold tabular-nums">{{ $pl->reference() }}</bdi>
                    <span class="min-w-0 truncate">{{ $pl->party?->name ?? '—' }} · <bdi dir="ltr" class="tabular-nums">{{ $pl->phone }}</bdi></span>
                    <span class="text-xs text-slate-500">{{ $pl->register?->name }} · {{ __('صالح حتى :time', ['time' => '']) }}<bdi dir="ltr" class="tabular-nums">{{ $plp['expires_at'] }}</bdi></span>
                    <span class="ms-auto font-semibold tabular-nums">{{ number_format((float) $pl->amount, 2) }}</span>
                    <span class="flex gap-1.5">
                        <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" onclick="navigator.clipboard.writeText(@js($plp['url'])).then(() => window.toast?.(@js(__('نُسخ رابط الدفع.')), 'success'))">{{ __('نسخ الرابط') }}</button>
                        <a href="{{ $plp['whatsapp'] }}" target="_blank" rel="noopener" class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('إرسال واتساب') }}</a>
                        @can('sell')<button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" data-cancel-link="{{ route('pos.pay-links.cancel', $pl) }}">{{ __('إلغاء الرابط') }}</button>@endcan
                    </span>
                </div>
            @endforeach
            <script>
                document.querySelectorAll('[data-cancel-link]').forEach(b => b.addEventListener('click', async () => {
                    if (!confirm(@js(__('إلغاء رابط الدفع؟ يبقى الطلب مسودة «لم يتم الدفع» تكمل دفعها بطريقة أخرى.')))) return;
                    const r = await fetch(b.dataset.cancelLink, {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json'}});
                    if (r.ok) location.reload(); else window.toast?.(@js(__('تعذّر الإلغاء.')), 'error');
                }));
            </script>
        </section>
    @endif

    @if ($unpaidDrafts->isNotEmpty())
        {{-- مسودات «لم يتم الدفع» (TAS-3279): لم تصدر فواتيرها (لا قيد ولا رفع للهيئة) حتى يكمل الكاشير دفعها --}}
        <section class="card mb-4 space-y-2" data-unpaid-drafts>
            <div class="flex flex-wrap items-center justify-between gap-2"><h2 class="font-bold">{{ __('مسودات لم يتم دفعها') }} <span class="badge badge-warn">{{ $unpaidDrafts->count() }}</span></h2><p class="text-xs text-slate-500">{{ __('لم يكتمل دفعها بالرابط أو بالتقسيط. أكمل دفعها من نقطة البيع، وتصدر الفاتورة عندها.') }}</p></div>
            @foreach ($unpaidDrafts as $ud)
                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-slate-100 pt-2 text-sm dark:border-slate-800" data-draft-row="{{ $ud->id }}">
                    <bdi dir="ltr" class="font-semibold tabular-nums">{{ $ud->reference() }}</bdi>
                    <span class="min-w-0 truncate">@if ($ud->party && $ud->party->name !== $ud->party->phone){{ $ud->party->name }} · @endif<bdi dir="ltr" class="tabular-nums">{{ $ud->phone }}</bdi></span>
                    <span class="text-xs text-slate-500">{{ $ud->register?->name }} · <bdi dir="ltr" class="tabular-nums">{{ $ud->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi></span>
                    <span class="badge">{{ __('لم يتم الدفع') }}</span>
                    <span class="ms-auto font-semibold tabular-nums">{{ number_format((float) $ud->amount, 2) }}</span>
                    @can('sell')
                        <span class="flex gap-1.5">
                            <a href="{{ route('pos', ['register' => $ud->cash_register_id, 'draft' => $ud->id]) }}" class="btn btn-primary !px-3 !py-1 text-xs">{{ __('إكمال الدفع') }}</a>
                            <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" data-discard-draft="{{ route('pos.pay-links.discard', $ud) }}">{{ __('حذف') }}</button>
                        </span>
                    @endcan
                </div>
            @endforeach
            <script>
                document.querySelectorAll('[data-discard-draft]').forEach(b => b.addEventListener('click', async () => {
                    if (!confirm(@js(__('حذف المسودة؟ لن تصدر لها فاتورة.')))) return;
                    const r = await fetch(b.dataset.discardDraft, {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, Accept: 'application/json'}});
                    const x = await r.json().catch(() => ({}));
                    if (r.ok) location.reload(); else window.toast?.(x.message || @js(__('تعذّر الحذف.')), 'error');
                }));
            </script>
        </section>
    @endif

    <form method="GET" class="card mb-4 flex flex-wrap items-center gap-2 !p-3">
        <input name="q" value="{{ $filters['q'] ?? '' }}" class="input min-w-56 flex-1" placeholder="{{ __('رقم الفاتورة أو اسم العميل') }}">
        <select name="branch_id" class="input w-auto"><option value="">{{ __('كل الفروع') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}" @selected(($filters['branch_id'] ?? '') == $b->id)>{{ $b->name }}</option>@endforeach</select>
        <select name="kind" class="input w-auto"><option value="">{{ __('بيع ومرتجع') }}</option><option value="sale" @selected(($filters['kind'] ?? '') === 'sale')>{{ __('بيع') }}</option><option value="credit_note" @selected(($filters['kind'] ?? '') === 'credit_note')>{{ __('مرتجع') }}</option><option value="prepayment" @selected(($filters['kind'] ?? '') === 'prepayment')>{{ __('دفعات مقدمة') }}</option>@if ($pos)<option value="offline" @selected(($filters['kind'] ?? '') === 'offline')>{{ __('بيع بدون اتصال') }}</option>@endif</select>
        @if (count($channels) > 1)<select name="channel" class="input w-auto" aria-label="{{ __('القناة') }}"><option value="">{{ __('كل القنوات') }}</option>@foreach (array_intersect_key(App\Models\Invoice::CHANNELS, array_flip($channels)) as $k => $l)<option value="{{ $k }}" @selected(($filters['channel'] ?? '') === $k)>{{ __($l) }}</option>@endforeach</select>@endif
        <select name="receipt" class="input w-auto"><option value="">{{ __('سند الاستلام: الكل') }}</option><option value="pending" @selected(($filters['receipt'] ?? '') === 'pending')>{{ __('غير مستلم') }}</option><option value="signed" @selected(($filters['receipt'] ?? '') === 'signed')>{{ __('مستلم') }}</option></select>
        <select name="zatca_status" class="input w-auto"><option value="">{{ __('كل حالات الهيئة') }}</option>@foreach (App\Models\Invoice::ZATCA_STATUSES as $k => [$l])<option value="{{ $k }}" @selected(($filters['zatca_status'] ?? '') === $k)>{{ __($l) }}</option>@endforeach</select>
        <x-date-range :from="$filters['from'] ?? ''" :to="$filters['to'] ?? ''" submit class="w-60" /><button class="btn btn-primary">{{ __('تصفية') }}</button>
    </form>

    <div class="card overflow-x-auto">
        <table class="table" data-cols="invoices">
            <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('التاريخ') }}</th><th>{{ __('النوع') }}</th>@if (count($channels) > 1)<th>{{ __('المصدر') }}</th>@endif<th>{{ __('العميل') }}</th><th>{{ $pos ? __('الفرع / الصندوق') : __('الفرع') }}</th><th>{{ $pos ? __('الكاشير') : __('الموظف') }}</th><th>{{ __('الدفع') }}</th><th>{{ __('الهيئة') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($invoices as $inv)
                <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-peek="{{ route('invoices.show', $inv) }}">
                    <td dir="ltr" class="whitespace-nowrap text-start font-medium"><a class="text-brand-600 hover:underline" href="{{ route('invoices.show', $inv) }}" data-peek-link>{{ $inv->number }}</a></td>
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $inv->issued_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</td>
                    <td>@if ($inv->kind === 'credit_note')<span class="badge bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">{{ __('مرتجع') }}</span>@elseif ($inv->kind === 'prepayment')<span class="badge whitespace-nowrap bg-sky-100 text-sky-700 dark:bg-sky-900/40 dark:text-sky-300">{{ __('دفعة مقدمة') }}</span>@elseif ($inv->kind === 'prepayment_refund')<span class="badge whitespace-nowrap bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">{{ __('رد دفعة مقدمة') }}</span>@else<span class="badge bg-slate-100 dark:bg-slate-800">{{ $inv->type === 'standard' ? __('ضريبية') : __('مبسطة') }}</span>@endif @if ($rs = $inv->returnState())<span class="badge whitespace-nowrap {{ $rs === 'full' ? 'badge-bad' : 'badge-warn' }}">{{ $rs === 'full' ? __('مرتجعة بالكامل') : __('مرتجعة جزئيًا') }}</span>@endif @if ($inv->offline_at)<span class="badge whitespace-nowrap border border-slate-300 dark:border-slate-600" title="{{ __('بِيعت دون اتصال') }}">{{ __('بدون اتصال') }}</span>@endif</td>
                    @if (count($channels) > 1)<td class="whitespace-nowrap">{{ __(App\Models\Invoice::CHANNELS[$inv->channel()]) }}</td>@endif
                    <td>{{ $inv->buyer_name ?? __('عميل نقدي') }}</td>
                    <td class="text-slate-500">{{ $inv->branch->name }}@if ($inv->cashRegister) · {{ $inv->cashRegister->name }}@endif</td>
                    <td>{{ $inv->user->name }}</td>
                    <td>@php $ps = ['paid' => ['مدفوعة', 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'], 'partial' => ['جزئي', 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300'], 'unpaid' => ['آجل', 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300']][$inv->payment_status] ?? [$inv->payment_status, '']; @endphp<span class="badge {{ $ps[1] }}">{{ __($ps[0]) }}</span></td>
                    <td>@php [$zl, $zc] = $inv->zatcaBadge(); @endphp<span class="badge whitespace-nowrap {{ $zc ?: 'bg-slate-100 dark:bg-slate-800' }}">{{ $inv->zatca_status === 'not_applicable' ? 'QR' : __($zl) }}</span></td>
                    <td class="text-end font-semibold tabular-nums">{{ number_format((float) $inv->total, 2) }}</td>
                    <td class="whitespace-nowrap text-end"><a href="{{ route('invoices.print', $inv) }}" target="_blank" class="act" title="{{ __('طباعة') }}" aria-label="{{ __('طباعة') }}"><x-icon name="print" class="size-4" /></a></td>
                </tr>
            @empty
                <x-empty-row :cols="count($channels) > 1 ? 11 : 10">{{ __('لا توجد فواتير بعد') }}<x-slot:action>@can('sell')@if ($pos)<a href="{{ route('pos') }}" class="btn btn-primary">{{ __('فتح نقطة البيع') }}</a>@elseif (in_array('store', $channels, true))<a href="{{ route('online-orders.index') }}" class="btn btn-primary">{{ __('طلبات المتجر') }}</a>@endif @endcan</x-slot:action></x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $invoices->links() }}</div>
    </div>
</x-layouts.app>
