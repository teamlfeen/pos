{{-- كشف تسوية مدفوعات المتجر الإلكتروني (TAS-2771) للطباعة: للمنشأة ولوحة المنصة --}}
@php
    use App\Models\StoreWalletEntry;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $est = $payout->establishment;
    // مستند المرجع (TAS-3426): للأدمن عرض للقراءة مقيّد بحركات الكشف، وللمنشأة صفحة الفاتورة عندها
    $docLink = fn ($inv) => $admin ? route('admin.store-payments.invoice', [$payout, $inv]) : route('invoices.show', $inv);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('كشف التسوية') }} {{ $payout->number }}</title>
    <script>if (localStorage.theme === 'dark' || (!('theme' in localStorage) && matchMedia('(prefers-color-scheme: dark)').matches)) document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css'])
    <style>@media print { .no-print { display: none !important; } html.dark { color-scheme: light; } body { background: #fff !important; color: #000 !important; } @page { size: A4; margin: 12mm; } }</style>
</head>
<body class="bg-slate-100 p-4 font-sans text-slate-800 dark:bg-slate-950 dark:text-slate-100">
    <div class="mx-auto max-w-3xl">
        <div class="no-print mb-3 flex gap-2">
            <a href="{{ $admin ? route('admin.store-payments.index', ['tab' => 'payouts']) : route('online-stores.payouts') }}" class="btn btn-ghost">{{ __('رجوع') }}</a>
            <button onclick="print()" class="btn btn-primary">{{ __('طباعة') }}</button>
        </div>
        <div class="card space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><h1 class="text-xl font-extrabold">{{ __('كشف تسوية مدفوعات المتجر الإلكتروني') }}</h1><div class="text-sm text-slate-500">{{ $est->name }}@if ($est->vat_number) · {{ __('الرقم الضريبي') }} <bdi dir="ltr">{{ $est->vat_number }}</bdi>@endif</div></div>
                <div class="text-end"><div class="text-lg font-bold"><bdi dir="ltr">{{ $payout->number }}</bdi></div><span class="badge {{ $payout->statusBadge() }}">{{ $payout->statusLabel() }}</span></div>
            </div>
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">{{ __('الفترة') }}</dt><dd><bdi dir="ltr">{{ $payout->period_from?->format('Y-m-d') }} → {{ $payout->period_to?->format('Y-m-d') }}</bdi></dd></div>
                <div><dt class="text-slate-500">{{ __('الحساب المستلم') }}</dt><dd>{{ $payout->holder }}<x-bank :iban="$payout->iban" :name="$payout->bank_name" size="sm" class="ms-2" /><div><bdi dir="ltr" class="font-mono text-xs">{{ $payout->iban }}</bdi></div></dd></div>
                <div><dt class="text-slate-500">{{ __('التحويل') }}</dt><dd>@if ($payout->paid_at)<bdi dir="ltr">{{ $payout->paid_at->tz($tz)->format('Y-m-d') }}</bdi> · <bdi dir="ltr" class="font-mono text-xs">{{ $payout->reference }}</bdi>@else{{ __('لم يُنفّذ بعد') }}@endif</dd></div>
            </dl>
            {{-- على الجوال يتمرر الجدول أفقيًا فتبقى المراجع وملاحظاتها مقروءة (TAS-3426) --}}
            <div class="-mx-1 overflow-x-auto px-1"><table class="table min-w-[38rem] text-sm">
                <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المرجع') }}</th><th class="text-end">{{ __('المبلغ') }}</th></tr></thead>
                <tbody>
                    @foreach ($payout->entries->sortBy('id') as $e)
                        <tr><td class="whitespace-nowrap"><bdi dir="ltr">{{ $e->created_at->tz($tz)->format('Y-m-d') }}</bdi></td><td class="whitespace-nowrap">{{ __(StoreWalletEntry::KINDS[$e->kind] ?? $e->kind) }}</td><td><x-wallet-ref :entry="$e" :link="$docLink" /></td><td class="text-end tabular-nums" dir="ltr">{{ $f($e->amount) }}</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            <dl class="ms-auto max-w-xs space-y-1.5 text-sm">
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('مدفوعات العملاء') }}</dt><dd class="tabular-nums">{{ $f($payout->gross) }}</dd></div>
                @if ((float) $payout->refunds)<div class="flex justify-between"><dt class="text-slate-500">{{ __('المسترد') }}</dt><dd class="tabular-nums" dir="ltr">-{{ $f($payout->refunds) }}</dd></div>@endif
                <div class="flex justify-between"><dt class="text-slate-500">{{ __('الرسوم') }}</dt><dd class="tabular-nums" dir="ltr">-{{ $f($payout->fees) }}</dd></div>
                @if ((float) $payout->shipping)<div class="flex justify-between"><dt class="text-slate-500">{{ __('تكلفة الشحنات') }}</dt><dd class="tabular-nums" dir="ltr">-{{ $f($payout->shipping) }}</dd></div>@endif
                @if ((float) $payout->transfer_fee)<div class="flex justify-between" data-transfer-fee><dt class="text-slate-500">{{ __('رسوم التحويل') }}</dt><dd class="tabular-nums" dir="ltr">-{{ $f($payout->transfer_fee) }}</dd></div>@endif
                @if ((float) $payout->transfer_vat)<div class="flex justify-between" data-transfer-vat><dt class="text-slate-500">{{ __('ضريبة رسوم التحويل') }}</dt><dd class="tabular-nums" dir="ltr">-{{ $f($payout->transfer_vat) }}</dd></div>@endif
                <div class="flex justify-between border-t border-slate-200 pt-1.5 text-base font-bold dark:border-slate-800"><dt>{{ __('الصافي المحوَّل') }}</dt><dd class="tabular-nums">{{ $f($payout->net) }} <x-sar /></dd></div>
            </dl>
            @if ((float) $payout->transfer_fee)
                {{-- فاتورة رسوم التحويل من المنصة إلى المنشأة: ضريبية مبسطة إن كان للمنصة رقم ضريبي --}}
                <section class="rounded-xl border border-slate-200 p-4 text-sm dark:border-slate-800" data-fee-invoice>
                    <div class="mb-2 flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="font-bold">{{ $payout->platform_vat_number ? __('فاتورة ضريبية مبسطة: رسوم التحويل') : __('فاتورة رسوم التحويل') }}</h2>
                        <bdi dir="ltr" class="text-xs text-slate-500">FEE-{{ $payout->number }}</bdi>
                    </div>
                    <dl class="grid gap-2 sm:grid-cols-2">
                        <div><dt class="text-slate-500">{{ __('المورّد') }}</dt><dd>{{ \App\Support\Brand::name() }}@if ($payout->platform_vat_number) · {{ __('الرقم الضريبي') }} <bdi dir="ltr">{{ $payout->platform_vat_number }}</bdi>@endif</dd></div>
                        <div><dt class="text-slate-500">{{ __('العميل') }}</dt><dd>{{ $est->name }}</dd></div>
                    </dl>
                    <table class="table mt-2 text-sm">
                        <thead><tr><th>{{ __('البند') }}</th><th class="text-end">{{ __('المبلغ') }}</th>@if ($payout->platform_vat_number)<th class="text-end">{{ __('الضريبة') }}</th>@endif<th class="text-end">{{ __('الإجمالي') }}</th></tr></thead>
                        <tbody><tr>
                            <td>{{ __('رسوم تحويل التسوية :number', ['number' => $payout->number]) }}</td>
                            <td class="text-end tabular-nums">{{ $f($payout->transfer_fee) }}</td>
                            @if ($payout->platform_vat_number)<td class="text-end tabular-nums">{{ $f($payout->transfer_vat) }}</td>@endif
                            <td class="text-end font-semibold tabular-nums">{{ $f((float) $payout->transfer_fee + (float) $payout->transfer_vat) }} <x-sar /></td>
                        </tr></tbody>
                    </table>
                </section>
            @endif
        </div>
    </div>
</body>
</html>
