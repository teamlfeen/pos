{{-- إيراد الإضافات حسب النوع (TAS-2882): $revenue من AddonLedger::revenue و$period و$events --}}
@php
    $f = fn ($v) => number_format((float) $v, 2);
    $types = ['once' => 'شراء لمرة واحدة', 'monthly' => 'شهري', 'yearly' => 'سنوي'];
    $tz = config('app.display_timezone');
@endphp
<div class="mb-4 flex flex-wrap items-center gap-1.5 text-sm" data-revenue-period>
    @foreach (['month' => 'هذا الشهر', '30' => 'آخر 30 يومًا', 'year' => 'هذه السنة', 'all' => 'كل المدة'] as $k => $label)
        <a href="?tab=revenue&period={{ $k }}" @class(['chip', 'chip-on' => $period === $k])>{{ __($label) }}</a>
    @endforeach
</div>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4" data-revenue-cards>
    <x-stat :label="__('إيراد الإضافات')" :value="$revenue['total']" money :hint="__(':n عملية دفع', ['n' => $revenue['count']])" />
    @foreach ($types as $c => $label)
        @php $t = $revenue['types'][$c]; @endphp
        <x-stat :label="__($label)" :value="$t['total']" money data-revenue-type="{{ $c }}"
            :hint="$c === 'once' ? __(':n عملية شراء', ['n' => $t['count']]) : __('جديد :new · تجديد :renew', ['new' => $f($t['new']), 'renew' => $f($t['renewal'])])" />
    @endforeach
</div>

<div class="mt-4 grid gap-4 xl:grid-cols-3">
    <section class="card overflow-x-auto p-0 xl:col-span-2">
        <h2 class="px-5 pt-4 font-bold">{{ __('الإيراد لكل إضافة') }}</h2>
        <table class="table mt-2" data-revenue-addons>
            <thead><tr><th>{{ __('الإضافة') }}</th>@foreach ($types as $label)<th class="text-end">{{ __($label) }}</th>@endforeach<th class="text-end">{{ __('الإجمالي') }}</th><th class="text-end">{{ __('العمليات') }}</th></tr></thead>
            <tbody>
            @forelse ($revenue['addons'] as $key => $r)
                <tr class="whitespace-nowrap">
                    <td class="font-semibold">{{ __(\App\Support\Addons::name($key)) }}</td>
                    @foreach ($types as $c => $label)<td class="text-end tabular-nums"><bdi>{{ $r[$c] > 0 ? $f($r[$c]) : '—' }}</bdi></td>@endforeach
                    <td class="text-end font-bold tabular-nums"><bdi>{{ $f($r['total']) }}</bdi></td>
                    <td class="text-end tabular-nums">{{ $r['count'] }}</td>
                </tr>
            @empty
                <x-empty-row cols="6">{{ __('لا يوجد إيراد إضافات في هذه الفترة.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card" data-revenue-states>
        <h2 class="font-bold">{{ __('الإضافات لدى المتاجر الآن') }}</h2>
        <dl class="mt-3 space-y-2 text-sm">
            @foreach (['free' => 'مجانية مفعّلة', 'once' => 'مشتراة لمرة واحدة', 'monthly' => 'اشتراك شهري', 'yearly' => 'اشتراك سنوي', 'trial' => 'في التجربة'] as $c => $label)
                <div class="flex items-center justify-between gap-3"><dt>{{ __($label) }}</dt><dd class="font-bold tabular-nums">{{ $revenue['active'][$c] ?? 0 }}</dd></div>
            @endforeach
            <div class="flex items-center justify-between gap-3 border-t border-slate-200 pt-2 dark:border-slate-800"><dt>{{ __('متأخرة السداد') }}</dt><dd class="font-bold tabular-nums">{{ $revenue['states']['overdue'] }}</dd></div>
            <div class="flex items-center justify-between gap-3"><dt>{{ __('منتهية') }}</dt><dd class="font-bold tabular-nums">{{ $revenue['states']['expired'] }}</dd></div>
        </dl>
    </section>
</div>

<section class="card mt-4 overflow-x-auto p-0" data-revenue-events>
    <h2 class="px-5 pt-4 font-bold">{{ __('آخر الحركات') }}</h2>
    <table class="table mt-2">
        <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('المتجر') }}</th><th>{{ __('الإضافة') }}</th><th>{{ __('الحركة') }}</th><th>{{ __('المبلغ') }}</th><th>{{ __('حتى') }}</th></tr></thead>
        <tbody>
        @forelse ($events as $e)
            <tr class="whitespace-nowrap">
                <td><bdi>{{ $e->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                <td>@if ($e->establishment)<a class="underline" href="{{ route('admin.stores.show', $e->establishment) }}">{{ $e->establishment->displayName() }}</a>@endif</td>
                <td>{{ __(\App\Support\Addons::name($e->addon_key)) }}</td>
                <td><span class="badge {{ $e->badge() }}">{{ $e->label() }}</span></td>
                <td><bdi>{{ (float) $e->amount > 0 ? $f($e->amount) : '—' }}</bdi></td>
                <td><bdi>{{ $e->ends_at?->timezone($tz)->format('Y-m-d') ?? '—' }}</bdi></td>
            </tr>
        @empty
            <x-empty-row cols="6">{{ __('لا توجد حركات بعد.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</section>
