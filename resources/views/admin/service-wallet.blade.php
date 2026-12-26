{{-- رصيد خدمات منشأة واحدة (TAS-3762): الحركات، والتعديل بسبب أو الشحن بتحويل بنكي، والاسترداد --}}
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
@endphp
<x-layouts.admin :title="__('رصيد الخدمات — :name', ['name' => $store->name])" :subtitle="__('الحركات بنوعها، والتعديل اليدوي بسبب، والاسترداد. كل حركة تُرحَّل قيدًا في دفاتر المنشأة.')">
    <div class="grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('الرصيد')" :value="$f($wallet->balance)" :money="true" icon="wallet" data-admin-balance="{{ (float) $wallet->balance }}" />
        <x-stat :label="__('المتاح في محفظة المدفوعات')" :value="$f($storeAvailable)" :money="true" />
        <x-stat :label="__('طريقة التجديد')" :value="__(\App\Models\ServiceWallet::RENEW_SOURCES[$wallet->renew_source] ?? $wallet->renew_source)" :hint="$wallet->use_store_wallet ? __('يكمل من محفظة المدفوعات') : null" />
    </div>

    <section class="card mt-5" data-adjust>
        <h2 class="font-bold">{{ __('تعديل الرصيد') }}</h2>
        <form method="POST" action="{{ route('admin.service-wallets.adjust', $store) }}" class="mt-4 grid gap-3 sm:grid-cols-[12rem_9rem_12rem_1fr_auto] sm:items-end">
            @csrf
            <div><label class="label" for="sw-kind">{{ __('العملية') }}</label>
                <select id="sw-kind" name="kind" class="input" required><option value="bank" @selected(old('kind') === 'bank')>{{ __('شحن بتحويل بنكي') }}</option><option value="adjust" @selected(old('kind') === 'adjust')>{{ __('تعديل (+/−)') }}</option></select></div>
            <div><label class="label" for="sw-amount">{{ __('المبلغ') }}</label><input id="sw-amount" name="amount" type="number" step="0.01" class="input" dir="ltr" value="{{ old('amount') }}" required></div>
            <div><label class="label" for="sw-ref">{{ __('مرجع التحويل') }}</label><input id="sw-ref" name="reference" class="input" maxlength="100" dir="ltr" value="{{ old('reference') }}"></div>
            <div><label class="label" for="sw-note">{{ __('السبب') }}</label><input id="sw-note" name="note" class="input" maxlength="200" value="{{ old('note') }}" placeholder="{{ __('يظهر للتاجر في سجل الحركات') }}" required></div>
            <button class="btn btn-primary">{{ __('تسجيل') }}</button>
        </form>
        @if ($errors->any())<p class="mt-2 text-sm text-rose-600">{{ $errors->first() }}</p>@endif
    </section>

    <section class="card mt-5 overflow-x-auto p-0" data-admin-entries>
        <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-5">
            <h2 class="font-bold">{{ __('سجل الحركات') }}</h2>
            <form method="GET"><select name="type" class="input !w-auto" onchange="this.form.submit()" aria-label="{{ __('النوع') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach (\App\Models\ServiceWalletEntry::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ __($l) }}</option>@endforeach</select></form>
        </div>
        <table class="table mt-3">
            <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('النوع') }}</th><th>{{ __('التفاصيل') }}</th><th class="text-end">{{ __('المبلغ') }}</th><th class="text-end">{{ __('الرصيد بعدها') }}</th><th>{{ __('الاسترداد') }}</th></tr></thead>
            <tbody>
            @forelse ($entries as $e)
                <tr data-entry="{{ $e->type }}">
                    <td class="whitespace-nowrap tabular-nums">{{ $e->created_at?->timezone($tz)->format('d/m/Y H:i') }}</td>
                    <td><span @class(['badge whitespace-nowrap', 'badge-good' => (float) $e->amount > 0])>{{ $e->label() }}</span></td>
                    <td class="min-w-48 whitespace-normal">{{ $e->note }}@if ($e->reference) <span class="text-xs text-slate-500" dir="ltr">{{ $e->note ? '· ' : '' }}{{ $e->reference }}</span>@endif @if (! $e->note && ! $e->reference)—@endif @if ($e->by_name ?? $e->user?->name)<span class="block text-xs text-slate-500">{{ $e->by_name ?? $e->user?->name }}</span>@endif</td>
                    <td class="text-end tabular-nums font-semibold" dir="ltr">{{ (float) $e->amount > 0 ? '+' : '' }}{{ $f($e->amount) }}</td>
                    <td class="text-end tabular-nums" dir="ltr">{{ $f($e->balance_after) }}</td>
                    <td class="min-w-56">
                        @if ($e->refundable() > 0)
                            <form method="POST" action="{{ route('admin.service-wallets.refund', [$store, $e]) }}" class="flex items-center gap-1" data-refund-form>
                                @csrf
                                <input name="amount" type="number" step="0.01" min="0.01" max="{{ $e->refundable() }}" value="{{ $e->refundable() }}" class="input !w-24" dir="ltr" aria-label="{{ __('المبلغ') }}" required>
                                <input name="note" class="input !w-32" maxlength="200" placeholder="{{ __('السبب') }}" aria-label="{{ __('السبب') }}" required>
                                <button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ __('رد') }}</button>
                            </form>
                        @elseif ((float) $e->refunded > 0)
                            <span class="text-xs text-slate-500">{{ __('رُدّ :amount ريال', ['amount' => $f($e->refunded)]) }}</span>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-8 text-center text-slate-500">{{ __('لا حركات بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="px-5 pb-4">{{ $entries->links() }}</div>
    </section>
</x-layouts.admin>
