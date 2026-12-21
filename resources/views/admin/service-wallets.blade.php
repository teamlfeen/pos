{{-- أرصدة الخدمات للمنشآت (TAS-3762) --}}
@php $f = fn ($v) => number_format((float) $v, 2); @endphp
<x-layouts.admin :title="__('رصيد الخدمات')" :subtitle="__('رصيد كل منشأة تدفع منه الاشتراك والإضافات والرسائل وبوالص الشحن، مع حركاته والتعديل والاسترداد.')">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-wallet-stats>
        <x-stat :label="__('مجموع الأرصدة')" :value="$f($stats['balance'])" :money="true" icon="wallet" />
        <x-stat :label="__('منشآت لها رصيد')" :value="$stats['wallets']" icon="users" />
        <x-stat :label="__('الشحن هذا الشهر')" :value="$f($stats['topups'])" :money="true" tone="good" />
        <x-stat :label="__('المدفوع من الأرصدة هذا الشهر')" :value="$f($stats['spent'])" :money="true" />
    </div>

    <form method="GET" class="card mt-5 flex flex-wrap items-end gap-3">
        <div class="min-w-60 flex-1"><label class="label" for="w-q">{{ __('بحث') }}</label><input id="w-q" name="q" value="{{ $q }}" class="input" placeholder="{{ __('اسم المتجر') }}"></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>@if ($q !== '')<a href="{{ route('admin.service-wallets.index') }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
    </form>

    <section class="card mt-5 overflow-x-auto p-0" data-wallets>
        <table class="table">
            <thead><tr><th>{{ __('المتجر') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th>{{ __('طريقة التجديد') }}</th><th>{{ __('الشحن التلقائي') }}</th><th>{{ __('آخر تحديث') }}</th></tr></thead>
            <tbody>
            @forelse ($wallets as $w)
                <tr>
                    <td><a class="font-semibold underline-offset-2 hover:underline" href="{{ route('admin.service-wallets.show', $w->establishment) }}">{{ $w->establishment?->name ?? '#'.$w->establishment_id }}</a></td>
                    <td class="text-end tabular-nums font-semibold" dir="ltr">{{ $f($w->balance) }}</td>
                    <td>{{ __(\App\Models\ServiceWallet::RENEW_SOURCES[$w->renew_source] ?? $w->renew_source) }}</td>
                    <td>{{ $w->auto_topup ? __(':amount ريال تحت :below', ['amount' => $f($w->auto_topup_amount), 'below' => $f($w->auto_topup_below)]) : '—' }}</td>
                    <td class="whitespace-nowrap tabular-nums">{{ $w->updated_at?->timezone(config('app.display_timezone'))->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا أرصدة بعد.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="px-5 pb-4">{{ $wallets->links() }}</div>
    </section>
</x-layouts.admin>
