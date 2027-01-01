@php use App\Models\VehicleLead; $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('طلبات السيارات')">
    <x-slot:subtitle>{{ __('طلبات العملاء من المتجر: الشراء، وتجربة القيادة، والتمويل، والنقل إلى فرعهم، وعروض الأسعار، ومواعيد الصيانة.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('vehicles.index') }}" class="btn btn-ghost">{{ __('سيارات المعرض') }}</a>
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-6">
        @foreach (VehicleLead::KINDS as $k => $l)
            <x-stat :label="__($l)" :value="(int) ($counts[$k] ?? 0)" :href="route('vehicles.leads', ['kind' => $k])" />
        @endforeach
    </div>

    <div class="card min-w-0">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <div class="tabs" role="tablist">
                @foreach (['open' => 'مفتوحة', 'done' => 'مغلقة', 'all' => 'الكل'] as $k => $l)
                    <a href="{{ route('vehicles.leads', array_filter(['tab' => $k, 'kind' => $kind])) }}" role="tab" class="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}">{{ __($l) }}</a>
                @endforeach
            </div>
            @if ($kind)<a href="{{ route('vehicles.leads', ['tab' => $tab]) }}" class="text-sm underline">{{ __('كل الأنواع') }} ✕</a>@endif
        </div>

        @if ($leads->isEmpty())
            <x-empty :hint="__('تصل هنا من «طلب شراء» و«احجز تجربة قيادة» و«قدّم طلب التمويل» و«انقلها إلى فرعك» في صفحة السيارة، ومن صفحات المعرض: حاسبة التمويل وطلب الشراء وموعد الصيانة.')">{{ __('لا توجد طلبات') }}</x-empty>
        @else
            <ul class="divide-y divide-slate-100 dark:divide-slate-800" data-leads>
                @foreach ($leads as $l)
                    @php $d = $l->details ?? []; $wa = 'https://wa.me/966'.substr($l->phone, 1); @endphp
                    <li class="grid gap-3 py-4 text-sm lg:grid-cols-[9rem_11rem_minmax(0,1fr)_minmax(0,1fr)_15rem] lg:gap-5" data-lead>
                        <div class="flex items-baseline justify-between gap-2 lg:block">
                            <div class="font-semibold">{{ $l->kindLabel() }}</div>
                            <div class="text-xs text-slate-500 tabular-nums">{{ $l->created_at->setTimezone($tz)->format('Y-m-d H:i') }}</div>
                        </div>
                        <div>
                            <div class="font-semibold">{{ $l->name }}</div>
                            <div class="flex gap-3 text-xs"><a class="underline tabular-nums" dir="ltr" href="tel:{{ $l->phone }}">{{ $l->phone }}</a><a class="underline" href="{{ $wa }}" target="_blank" rel="noopener">{{ __('واتساب') }}</a></div>
                        </div>
                        <div class="min-w-0">
                            @if ($l->kind === 'purchase' && count($d['items'] ?? []) > 0)
                                {{-- طلب الشراء (TAS-3952): السيارات بعددها --}}
                                @foreach ($d['items'] as $it)<div><bdi class="font-semibold">{{ $it['name'] }}</bdi> <span class="tabular-nums">× {{ $it['qty'] }}</span></div>@endforeach
                            @elseif ($l->kind === 'service' && $d)
                                <div class="font-semibold"><bdi>{{ $d['make'] }} {{ $d['model'] }} {{ $d['year'] }}</bdi></div>
                                <div class="text-xs text-slate-500">@if (! empty($d['plate'])){{ __('اللوحة: :p', ['p' => $d['plate']]) }}@endif @if (! empty($d['mileage'])) · {{ __(':n كم', ['n' => number_format($d['mileage'])]) }}@endif</div>
                            @elseif ($l->product)<a class="font-semibold underline" href="{{ route('vehicles.show', $l->product) }}">{{ $l->product->label() }}</a>@endif
                            @if ($l->variant)<div class="text-xs text-slate-500"><bdi>{{ implode(' · ', array_values((array) $l->variant->variant_values)) }}</bdi></div>@endif
                            @if ($l->branch)<div class="text-xs text-slate-500">{{ __('الفرع: :b', ['b' => $l->branch->name]) }}</div>@endif
                        </div>
                        <div class="min-w-0 text-xs">
                            @if ($l->kind === 'purchase' && $d)
                                <div class="font-semibold">{{ __(VehicleLead::PAYS[$d['pay']] ?? '') }} · {{ ($d['buyer'] ?? 'person') === 'company' ? __('شركة: :c', ['c' => $d['company']]) : __('فرد') }}</div>
                                @if (! empty($d['salary']))<div class="text-slate-500">{{ __('الراتب :s', ['s' => number_format($d['salary'])]) }}@if (! empty($d['employer'])) · <bdi>{{ $d['employer'] }}</bdi>@endif</div>@endif
                            @endif
                            @if (in_array($l->kind, ['test_drive', 'service'], true))
                                <div class="font-semibold">{{ $l->preferred_on ? $l->preferred_on->format('Y-m-d') : __('أي يوم') }}@if ($l->preferred_time) · {{ __(VehicleLead::TIMES[$l->preferred_time] ?? '') }}@endif</div>
                            @elseif ($l->kind === 'finance' && $d)
                                <div><bdi>{{ $d['provider'] }}</bdi> · {{ __(':n شهرًا', ['n' => $d['term']]) }} · {{ __('دفعة :p%', ['p' => rtrim(rtrim(number_format($d['down_pct'], 2), '0'), '.')]) }}</div>
                                <div class="font-semibold tabular-nums">{{ __('القسط :m شهريًا', ['m' => number_format($d['monthly'], 2)]) }} <x-sar /></div>
                                @if (! empty($d['balloon']))<div class="text-slate-500 tabular-nums">{{ __('الدفعة الأخيرة :b', ['b' => number_format($d['balloon'])]) }}</div>@endif
                                @if (isset($d['obligations']))<div class="text-slate-500 tabular-nums">{{ __('الالتزامات :o شهريًا', ['o' => number_format($d['obligations'])]) }}</div>@endif
                                @if (! empty($d['salary']))<div class="text-slate-500">{{ __('الراتب :s', ['s' => number_format($d['salary'])]) }}@if (! empty($d['employer'])) · <bdi>{{ $d['employer'] }}</bdi>@endif</div>@endif
                            @endif
                            @if (! empty($d['city']) || ! empty($d['source']))<div class="text-slate-500">{{ implode(' · ', array_filter([$d['city'] ?? null, ! empty($d['source']) ? __('عرفنا من: :s', ['s' => __(VehicleLead::SOURCES[$d['source']] ?? '')]) : null])) }}</div>@endif
                            @if ($l->note)<div class="mt-1 text-slate-500">«{{ $l->note }}»</div>@endif
                        </div>
                        <form method="POST" action="{{ route('vehicles.leads.update', $l) }}" class="space-y-1.5">
                            @csrf @method('PUT')
                            <div class="flex gap-1.5">
                                <select name="status" class="input !py-1.5" aria-label="{{ __('الحالة') }}">@foreach (VehicleLead::STATUSES as $k => $s)<option value="{{ $k }}" @selected($l->status === $k)>{{ __($s) }}</option>@endforeach</select>
                                <button class="btn btn-ghost !px-3">{{ __('حفظ') }}</button>
                            </div>
                            @if (in_array($l->kind, ['test_drive', 'service'], true))<input type="date" name="preferred_on" class="input !py-1.5" value="{{ $l->preferred_on?->format('Y-m-d') }}" aria-label="{{ __('موعد التجربة') }}">@endif
                            <input name="staff_note" class="input !py-1.5" maxlength="500" value="{{ $l->staff_note }}" placeholder="{{ __('ملاحظة الموظف') }}" aria-label="{{ __('ملاحظة الموظف') }}">
                            @if ($l->handler)<div class="text-[11px] text-slate-500">{{ __('آخر تحديث: :u', ['u' => $l->handler->name]) }}</div>@endif
                        </form>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $leads->links() }}</div>
        @endif
    </div>
</x-layouts.app>
