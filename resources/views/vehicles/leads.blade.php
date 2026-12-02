@php use App\Models\VehicleLead; $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('طلبات السيارات')">
    <x-slot:subtitle>{{ __('طلبات العملاء من صفحات السيارات في المتجر: تجربة قيادة، وتمويل، ونقل سيارة إلى فرعهم.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('vehicles.index') }}" class="btn btn-ghost">{{ __('سيارات المعرض') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        @foreach (VehicleLead::KINDS as $k => $l)
            <x-stat :label="__($l)" :value="(int) ($counts[$k] ?? 0)" :href="route('vehicles.leads', ['kind' => $k])" />
        @endforeach
    </div>

    <div class="card min-w-0">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div class="tabs" role="tablist">
                @foreach (['open' => 'مفتوحة', 'done' => 'منتهية', 'all' => 'الكل'] as $k => $l)
                    <a href="{{ route('vehicles.leads', array_filter(['tab' => $k, 'kind' => $kind])) }}" role="tab" class="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}">{{ __($l) }}</a>
                @endforeach
            </div>
            @if ($kind)<a href="{{ route('vehicles.leads', ['tab' => $tab]) }}" class="text-sm underline">{{ __('كل الأنواع') }} ✕</a>@endif
        </div>

        @if ($leads->isEmpty())
            <x-empty :hint="__('تصل هنا من زر «احجز تجربة قيادة» و«قدّم طلب التمويل» و«انقلها إلى فرعك» في صفحة السيارة.')">{{ __('لا توجد طلبات') }}</x-empty>
        @else
            <div class="overflow-x-auto">
                <table class="table" data-leads>
                    <thead><tr><th>{{ __('الطلب') }}</th><th>{{ __('العميل') }}</th><th>{{ __('السيارة') }}</th><th>{{ __('التفاصيل') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                    <tbody>
                        @foreach ($leads as $l)
                            @php $d = $l->details ?? []; $wa = 'https://wa.me/966'.substr($l->phone, 1); @endphp
                            <tr>
                                <td><div class="font-semibold">{{ $l->kindLabel() }}</div><div class="text-xs text-slate-500 tabular-nums">{{ $l->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</div></td>
                                <td>
                                    <div class="font-semibold">{{ $l->name }}</div>
                                    <div class="flex gap-2 text-xs"><a class="underline tabular-nums" dir="ltr" href="tel:{{ $l->phone }}">{{ $l->phone }}</a><a class="underline" href="{{ $wa }}" target="_blank" rel="noopener">{{ __('واتساب') }}</a></div>
                                </td>
                                <td>
                                    @if ($l->product)<a class="font-semibold underline" href="{{ route('vehicles.show', $l->product) }}">{{ $l->product->label() }}</a>@endif
                                    @if ($l->variant)<div class="text-xs text-slate-500">{{ implode(' · ', array_values((array) $l->variant->variant_values)) }}</div>@endif
                                    @if ($l->branch)<div class="text-xs text-slate-500">{{ __('الفرع: :b', ['b' => $l->branch->name]) }}</div>@endif
                                </td>
                                <td class="text-xs">
                                    @if ($l->kind === 'test_drive')
                                        {{ $l->preferred_on ? $l->preferred_on->format('Y-m-d') : __('أي يوم') }}@if ($l->preferred_time) · {{ __(VehicleLead::TIMES[$l->preferred_time] ?? '') }}@endif
                                    @elseif ($l->kind === 'finance' && $d)
                                        <div>{{ $d['provider'] }} · {{ __(':n شهرًا', ['n' => $d['term']]) }} · {{ __('دفعة :p%', ['p' => rtrim(rtrim(number_format($d['down_pct'], 2), '0'), '.')]) }}</div>
                                        <div class="font-semibold tabular-nums">{{ __('القسط :m شهريًا', ['m' => number_format($d['monthly'], 2)]) }} <x-sar /></div>
                                        @if (! empty($d['salary']))<div class="text-slate-500">{{ __('الراتب :s', ['s' => number_format($d['salary'])]) }}@if (! empty($d['employer'])) · {{ $d['employer'] }}@endif</div>@endif
                                    @endif
                                    @if ($l->note)<div class="mt-1 text-slate-500">«{{ $l->note }}»</div>@endif
                                </td>
                                <td class="min-w-56">
                                    <form method="POST" action="{{ route('vehicles.leads.update', $l) }}" class="space-y-1.5">
                                        @csrf @method('PUT')
                                        <div class="flex gap-1.5">
                                            <select name="status" class="input !py-1.5" aria-label="{{ __('الحالة') }}">@foreach (VehicleLead::STATUSES as $k => $s)<option value="{{ $k }}" @selected($l->status === $k)>{{ __($s) }}</option>@endforeach</select>
                                            <button class="btn btn-ghost !px-3">{{ __('حفظ') }}</button>
                                        </div>
                                        @if ($l->kind === 'test_drive')<input type="date" name="preferred_on" class="input !py-1.5" value="{{ $l->preferred_on?->format('Y-m-d') }}" aria-label="{{ __('موعد التجربة') }}">@endif
                                        <input name="staff_note" class="input !py-1.5" maxlength="500" value="{{ $l->staff_note }}" placeholder="{{ __('ملاحظة الموظف') }}" aria-label="{{ __('ملاحظة الموظف') }}">
                                        @if ($l->handler)<div class="text-[11px] text-slate-500">{{ __('آخر تحديث: :u', ['u' => $l->handler->name]) }}</div>@endif
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $leads->links() }}</div>
        @endif
    </div>
</x-layouts.app>
