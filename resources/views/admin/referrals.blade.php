{{-- إحالات التجار (TAS-3951): السجل بحالاته، وصرف المكافآت النقدية المستحقة إلى الحساب البنكي المعتمد للمحيل --}}
@php
    $tz = config('app.display_timezone');
    $f = fn ($v) => number_format((float) $v, 2);
    $tabs = ['cash_due' => 'نقدية بانتظار الصرف'] + \App\Models\StoreReferral::STATES;
@endphp
<x-layouts.admin :title="__('إحالات التجار')" :subtitle="__('المتاجر التي سجّلت من رابط تاجر آخر، ومكافأة المحيل: شهر مجاني يُضاف تلقائيًا، أو مبلغ نقدي يُصرف من هنا بعد مدة الضمان.')">
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-referral-stats>
        <x-stat :label="__('إحالات مسجّلة')" :value="$stats['signed']" icon="users" />
        <x-stat :label="__('دفعت اشتراكها')" :value="$stats['paid']" tone="good" />
        <x-stat :label="__('نقدية بانتظار الصرف')" :value="$f($stats['cash_due'])" :money="true" />
        <x-stat :label="__('شهور مجانية أُضيفت')" :value="$stats['months']" />
    </div>

    <form method="GET" class="card mt-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="state" value="{{ $state }}">
        <div class="min-w-60 flex-1"><label class="label" for="r-q">{{ __('بحث') }}</label><input id="r-q" name="q" value="{{ $q }}" class="input" placeholder="{{ __('اسم المتجر') }}"></div>
        <button class="btn btn-primary">{{ __('عرض') }}</button>
    </form>

    <div class="mt-4 flex flex-wrap gap-2" role="tablist">
        @foreach ($tabs as $k => $label)
            <a href="?{{ http_build_query(array_filter(['state' => $k, 'q' => $q])) }}" role="tab" aria-selected="{{ $state === $k ? 'true' : 'false' }}" @class(['btn !py-1.5 text-sm', 'btn-primary' => $state === $k, 'btn-ghost' => $state !== $k])>{{ __($label) }}</a>
        @endforeach
    </div>

    <section class="card mt-4 overflow-x-auto p-0" data-referral-rows>
        <table class="table">
            <thead><tr><th>{{ __('المحيل') }}</th><th>{{ __('المتجر الجديد') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('المكافأة') }}</th><th>{{ __('الحساب البنكي') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($rows as $r)
                @php $s = $r->state(); $bank = $banks[$r->referrer_id] ?? null; @endphp
                <tr>
                    <td><a class="font-semibold underline-offset-2 hover:underline" href="{{ route('admin.stores.show', $r->referrer_id) }}">{{ $r->referrer?->name ?? '#'.$r->referrer_id }}</a></td>
                    <td><a class="underline-offset-2 hover:underline" href="{{ route('admin.stores.show', $r->referred_id) }}">{{ $r->referred?->name ?? '#'.$r->referred_id }}</a>
                        <span class="block text-xs text-slate-500 tabular-nums">{{ $r->created_at?->timezone($tz)->format('d/m/Y') }}</span></td>
                    <td><span class="badge">{{ __(\App\Models\StoreReferral::STATES[$s]) }}</span>
                        @if ($s === 'pending')<span class="block text-xs text-slate-500">{{ __('حتى :date', ['date' => $r->available_at->timezone($tz)->format('d/m/Y')]) }}</span>@endif
                        @if ($s === 'paid')<span class="block text-xs text-slate-500" dir="ltr">{{ $r->paid_reference }} · {{ $r->paid_at?->timezone($tz)->format('d/m/Y') }}</span>@endif</td>
                    <td>{{ match ($r->reward) { 'cash' => __(':amount ريال', ['amount' => $f($r->amount)]), 'month' => __('شهر مجاني'), default => '—' } }}</td>
                    <td>@if ($r->reward === 'cash')
                            @if ($bank)<span class="font-mono text-xs" dir="ltr">{{ \App\Support\Iban::format($bank->iban) }}</span><span class="block text-xs text-slate-500">{{ $bank->holder }} · {{ __(['approved' => 'معتمد', 'pending' => 'قيد المراجعة', 'rejected' => 'مرفوض'][$bank->status] ?? $bank->status) }}</span>
                            @else<span class="text-xs text-slate-500">{{ __('لم يضف حسابًا بنكيًا') }}</span>@endif
                        @else — @endif</td>
                    <td>@if ($r->reward === 'cash' && $s === 'due')
                            <form method="POST" action="{{ route('admin.referrals.pay', $r) }}" class="flex items-center gap-2" data-referral-pay>
                                @csrf
                                <input name="reference" class="input !py-1.5 w-36" required maxlength="100" placeholder="{{ __('مرجع التحويل') }}" aria-label="{{ __('مرجع التحويل') }}">
                                <button class="btn btn-primary !py-1.5 text-sm">{{ __('تم الصرف') }}</button>
                            </form>
                        @endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-8 text-center text-slate-500">{{ __('لا إحالات هنا.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    {{ $rows->links() }}
</x-layouts.admin>
