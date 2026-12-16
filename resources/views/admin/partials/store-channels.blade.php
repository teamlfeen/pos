{{-- قنوات البيع (TAS-3168): المتجر الإلكتروني ونطاقاته، والمنيو لكل فرع، ونقطة البيع وتطبيقاتها. كل رابط في نافذة جديدة --}}
@php
    $ch = $record['channels'];
    // القناة تظهر لمن يملك إضافتها أو له بيانات فيها (BUG-4209): لا منيو لمتجر إلكتروني وحده، ولا متجر لمطعم بلا إضافته
    $chStores = \App\Support\Addons::on($store, 'online_store') || $ch['stores']->isNotEmpty();
    $chMenus = \App\Support\Addons::on($store, 'restaurant') || \App\Support\Addons::on($store, 'digital_menu') || $ch['menus']->where('on', true)->isNotEmpty();
@endphp
<div @class(['grid gap-4 sm:grid-cols-2', 'lg:grid-cols-4' => $chStores && $chMenus, 'lg:grid-cols-3' => $chStores xor $chMenus]) data-channel-stats>
    @if ($chStores)<x-stat :label="__('المتاجر الإلكترونية')" :value="$ch['stores']->filter(fn ($r) => $r['store']->state() === 'open')->count().' / '.$ch['stores']->count()" :hint="__('مفتوح / الكل')" />@endif
    @if ($chMenus)<x-stat :label="__('المنيو المفعّل')" :value="$ch['menus']->where('on', true)->count().' / '.$ch['menus']->count()" />@endif
    <x-stat :label="__('صناديق نقطة البيع')" :value="$ch['registers']" />
    <x-stat :label="__('أجهزة التطبيقات النشطة')" :value="$ch['app'] + $ch['desktop']" :hint="__('تطبيق الموظف :a · سطح المكتب :d', ['a' => $ch['app'], 'd' => $ch['desktop']])" />
</div>

@if ($chStores)
<section class="card mt-4 overflow-x-auto p-0" id="online-stores" data-record-stores="{{ $ch['stores']->count() }}">
    <div class="px-5 pt-4">
        <h2 class="font-bold">{{ __('المتجر الإلكتروني') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('حالة كل متجر ورابطه، واعتماد الدفع الإلكتروني فيه، وطلباته ومبيعاتها (بلا الملغاة وغير المدفوعة).') }}</p>
    </div>
    <table class="table mt-2">
        <thead><tr><th>{{ __('المتجر') }}</th><th>{{ __('الفرع') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الرابط') }}</th><th>{{ __('الدفع الإلكتروني') }}</th><th>{{ __('الطلبات') }}</th><th>{{ __('المبيعات') }}</th></tr></thead>
        <tbody>
        @forelse ($ch['stores'] as $row)
            @php $s = $row['store']; @endphp
            <tr data-record-store="{{ $s->slug }}">
                <td class="font-medium">{{ $s->name }}</td>
                <td>{{ $s->branch?->name ?? '—' }}</td>
                <td><span @class(['badge', 'badge-good' => $s->state() === 'open', 'badge-warn' => $s->state() !== 'open']) data-state="{{ $s->state() }}">{{ __(\App\Models\OnlineStore::STATES[$s->state()]) }}</span></td>
                <td class="max-w-64"><a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="block truncate underline" dir="ltr" data-record-link>{{ preg_replace('#^https?://#', '', $row['url']) }}</a></td>
                <td>@if ($s->payments_status)<a href="{{ route('admin.store-payments.index') }}" target="_blank" rel="noopener" class="badge {{ \App\Services\StoreApproval::STATUSES[$s->payments_status][1] ?? '' }}">{{ __(\App\Services\StoreApproval::STATUSES[$s->payments_status][0] ?? $s->payments_status) }}</a>@else<span class="text-slate-500">{{ __('لم يُطلب') }}</span>@endif</td>
                <td class="tabular-nums">{{ number_format($row['orders']) }}</td>
                <td class="whitespace-nowrap"><bdi>{{ number_format($row['sales'], 2) }}</bdi> <x-sar /></td>
            </tr>
        @empty
            <x-empty-row cols="7">{{ __('لم ينشئ التاجر متجرًا إلكترونيًا.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</section>

@endif

@if ($chMenus)
<section class="card mt-4 overflow-x-auto p-0" id="branch-menus" data-record-menus="{{ $ch['menus']->where('on', true)->count() }}">
    <div class="px-5 pt-4">
        <h2 class="font-bold">{{ __('المنيو الإلكتروني للفروع') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('يُفتح المنيو لفرع المطعم، أو لفرع التجزئة بإضافة المنيو الرقمي. بلا طرق طلب مفعّلة يكون المنيو للعرض فقط.') }}</p>
    </div>
    <table class="table mt-2">
        <thead><tr><th>{{ __('الفرع') }}</th><th>{{ __('النوع') }}</th><th>{{ __('المنيو') }}</th><th>{{ __('الرابط') }}</th><th>{{ __('طرق الطلب') }}</th><th>{{ __('الطلبات') }}</th></tr></thead>
        <tbody>
        @forelse ($ch['menus'] as $row)
            @php $b = $row['branch']; @endphp
            <tr data-record-menu="{{ $b->id }}" data-on="{{ $row['on'] ? 1 : 0 }}">
                <td class="font-medium">{{ $b->name }}@unless ($b->is_active) <span class="badge">{{ __('موقوف') }}</span>@endunless</td>
                <td class="whitespace-nowrap">{{ $b->siteTypeLabel() }}@if ($row['restaurant']) · {{ __('مطعم') }}@endif</td>
                <td><span @class(['badge', 'badge-good' => $row['on']])>{{ $row['on'] ? __('مفعّل') : __('غير مفعّل') }}</span></td>
                <td class="max-w-64">@if ($row['url'])<a href="{{ $row['url'] }}" target="_blank" rel="noopener" class="block truncate underline" dir="ltr" data-record-link>{{ preg_replace('#^https?://#', '', $row['url']) }}</a>@else — @endif</td>
                <td>@if (! $row['on']) — @elseif ($row['methods']){{ implode(__('، '), $row['methods']) }}@else<span class="text-slate-500">{{ __('للعرض فقط') }}</span>@endif</td>
                <td class="whitespace-nowrap"><span class="tabular-nums">{{ number_format($row['orders']) }}</span>@if ($row['last_at']) <span class="text-xs text-slate-500">· {{ __('آخرها') }} <bdi>{{ \Illuminate\Support\Carbon::parse($row['last_at'])->timezone($tz)->format('Y-m-d') }}</bdi></span>@endif</td>
            </tr>
        @empty
            <x-empty-row cols="6">{{ __('لا توجد فروع.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</section>
@endif

<section class="card mt-4 overflow-x-auto p-0" id="store-domains" data-record-domains="{{ $ch['domains']->count() }}">
    <div class="px-5 pt-4">
        <h2 class="font-bold">{{ __('النطاقات الخاصة') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('بلا نطاق خاص تعمل الروابط على نطاقات المنصة.') }}</p>
    </div>
    <table class="table mt-2">
        <thead><tr><th>{{ __('الغرض') }}</th><th>{{ __('النطاق') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('آخر فحص') }}</th></tr></thead>
        <tbody>
        @forelse ($ch['domains'] as $d)
            <tr>
                <td>{{ __(\App\Models\EstablishmentDomain::PURPOSES[$d->purpose][0] ?? $d->purpose) }}</td>
                <td><a href="https://{{ $d->domain }}" target="_blank" rel="noopener" class="underline" dir="ltr" data-record-link>{{ $d->domain }}</a></td>
                <td>@if ($d->verified_at)<span class="badge badge-good">{{ __('مفعّل') }}</span>@else<span class="badge badge-warn" title="{{ $d->error }}">{{ __('بانتظار الربط') }}</span>@endif</td>
                <td><bdi>{{ $d->checked_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</bdi></td>
            </tr>
        @empty
            <x-empty-row cols="4">{{ __('لا توجد نطاقات خاصة.') }}</x-empty-row>
        @endforelse
        </tbody>
    </table>
</section>
