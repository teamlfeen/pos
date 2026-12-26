{{-- بطاقة خصم (TAS-2984): الحالة والخطة والحامل والمدة والمصدر، ورابطها وواتساب والمحفظة، والتجديد والإلغاء، والاستخدامات عند الشركاء --}}
@php $cur = \App\Support\Currency::symbol($card->establishment->currency); $st = $card->state(); $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('بطاقة :n', ['n' => $card->displayNumber()])">
    <x-slot:actions>
        <a href="{{ $card->publicUrl() }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('صفحة البطاقة') }}</a>
        @if ($card->holder_phone || $card->party?->phone)<a href="{{ route('discount-cards.whatsapp', $card) }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('إرسال واتساب') }}</a>@endif
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-holder", {{ json_encode(["party_id" => $card->party_id, "holder_name" => $card->holder_name, "holder_phone" => $card->holder_phone]) }}, {{ json_encode(route("discount-cards.update", $card)) }})'>{{ __('تعديل الحامل') }}</button>
        <form method="POST" action="{{ route('discount-cards.renew', $card) }}" onsubmit="return confirm(@js(__('تجديد البطاقة :m شهرًا؟', ['m' => $card->plan->months])))">@csrf<button class="btn btn-primary">{{ __('تجديد') }}</button></form>
    </x-slot:actions>
    @include('discount-cards._nav')

    <div class="grid gap-4 lg:grid-cols-[22rem_1fr]">
        <div class="space-y-4">
            <div class="rounded-2xl bg-slate-900 p-5 text-white dark:bg-white dark:text-slate-900">
                <div class="flex items-start justify-between gap-2"><div class="font-bold">{{ $card->plan->displayName() }}</div><span class="rounded-full bg-white/20 px-2.5 py-0.5 text-xs font-bold dark:bg-slate-900/10">{{ __(\App\Models\DiscountCard::STATUSES[$st]) }}</span></div>
                <div class="mt-6 text-lg font-bold tracking-widest tabular-nums" dir="ltr">{{ $card->displayNumber() }}</div>
                <div class="mt-3 flex justify-between gap-2 text-sm"><span class="truncate">{{ $card->holder() }}</span><span class="tabular-nums" dir="ltr">{{ $card->starts_on->format('Y-m-d') }} → {{ $card->ends_on->format('Y-m-d') }}</span></div>
            </div>
            <div class="card space-y-2 text-sm">
                <div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('المصدر') }}</span><span>{{ __(\App\Models\DiscountCard::SOURCES[$card->source] ?? '') }}@if ($card->invoice) · <a href="{{ route('invoices.show', $card->invoice) }}" class="underline" dir="ltr">{{ $card->invoice->number }}</a>@endif</span></div>
                @if ($card->party)<div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('العميل') }}</span><span>{{ $card->party->name }}</span></div>@endif
                @if ($ph = $card->holder_phone ?: $card->party?->phone)<div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('الجوال') }}</span><span dir="ltr">{{ $ph }}</span></div>@endif
                @if ($card->plan->renewable && $card->status === 'active')
                    <div class="flex items-center justify-between gap-2"><span class="text-slate-500">{{ __('التجديد التلقائي') }}</span>
                        <form method="POST" action="{{ route('discount-cards.auto-renew', $card) }}">@csrf<input type="hidden" name="on" value="{{ $card->auto_renew ? 0 : 1 }}"><button class="btn btn-ghost !px-2 !py-1 text-xs">{{ $card->auto_renew ? __('مفعّل · إيقاف') : __('موقوف · تشغيل') }}</button></form></div>
                    @if ($renewal = \App\Services\DiscountCards::openRenewal($card))
                        <div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('طلب تجديد مفتوح') }}</span><a href="{{ route('online-orders.show', $renewal) }}" class="underline">{{ $renewal->number }}</a></div>
                    @elseif ($card->party?->phone)
                        <form method="POST" action="{{ route('discount-cards.auto-renew', $card) }}" onsubmit="return confirm(@js(__('إنشاء طلب تجديد الآن؟ يُدفع من الرصيد المدفوع مسبقًا إن كفى، وإلا يصل العميل رابط الدفع.')))">@csrf<input type="hidden" name="now" value="1"><button class="btn btn-ghost w-full !py-1.5 text-sm">{{ __('طلب التجديد الآن') }}</button></form>
                    @endif
                @endif
                <div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('مرات الاستخدام') }}</span><span class="tabular-nums">{{ $card->uses_count }}</span></div>
                <div class="flex justify-between gap-2"><span class="text-slate-500">{{ __('التوفير') }}</span><span class="tabular-nums">{{ number_format((float) $card->saved_total, 2) }} {{ $cur }}</span></div>
                @if ($card->status === 'cancelled')<div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('أُلغيت في :d: :r', ['d' => $card->cancelled_at?->timezone($tz)->format('Y-m-d'), 'r' => $card->cancel_reason]) }}</div>@endif
            </div>
            @include('wallet.buttons', ['pass' => $pass])
            @if ($card->status !== 'cancelled')
                <form method="POST" action="{{ route('discount-cards.cancel', $card) }}" class="card space-y-2" onsubmit="return confirm(@js(__('إلغاء البطاقة؟ تتوقف مزاياها عند كل الشركاء.')))">@csrf
                    <div><label class="label" for="cn-reason">{{ __('سبب الإلغاء') }}</label>
                    <input id="cn-reason" name="reason" class="input" maxlength="200" required></div>
                    <button class="btn btn-ghost w-full !text-rose-600">{{ __('إلغاء البطاقة') }}</button>
                </form>
            @endif
        </div>

        <div class="card !p-0">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('الاستخدامات') }}</div>
            <div class="overflow-x-auto">
                <table class="table w-full">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الشريك') }}</th><th>{{ __('الميزة') }}</th><th class="text-end">{{ __('الفاتورة') }}</th><th class="text-end">{{ __('الخصم') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($card->uses as $u)
                            <tr @class(['opacity-50 line-through' => $u->voided_at])>
                                <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $u->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                                <td>{{ $u->partner?->name }}@if ($u->branch)<div class="text-xs text-slate-500">{{ $u->branch->name }}</div>@endif</td>
                                <td>{{ $u->benefit?->title ?? '—' }}@if ($u->reference)<div class="text-xs text-slate-500" dir="ltr">{{ $u->reference }}</div>@endif</td>
                                <td class="text-end tabular-nums">{{ number_format((float) $u->bill_amount, 2) }}</td>
                                <td class="text-end tabular-nums">{{ number_format((float) $u->discount_amount, 2) }}</td>
                                <td class="text-end">@if (! $u->voided_at && auth()->user()->can('settings'))<form method="POST" action="{{ route('discount-cards.uses.void', [$card, $u->id]) }}" onsubmit="return confirm(@js(__('إلغاء هذا الاستخدام؟')))">@csrf<button class="btn btn-ghost !px-2 !py-1 !text-xs">{{ __('إلغاء') }}</button></form>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لم تُستخدم البطاقة بعد.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <x-form-dialog id="dlg-holder" :label="__('حامل البطاقة')" :title="__('تعديل حامل البطاقة')" :action="route('discount-cards.update', $card)">
        <div class="sm:col-span-2"><label class="label" for="hd-party">{{ __('العميل') }}</label><select id="hd-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('بلا عميل مسجل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->phone) — {{ $p->phone }}@endif</option>@endforeach</select></div>
        <div><label class="label" for="hd-name">{{ __('اسم حامل البطاقة') }}</label><input id="hd-name" name="holder_name" class="input" maxlength="120"></div>
        <div><label class="label" for="hd-phone">{{ __('جوال حامل البطاقة') }}</label><input id="hd-phone" name="holder_phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
    </x-form-dialog>
</x-layouts.app>
