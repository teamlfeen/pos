@php
    $customer = $role === 'customer';
    $route = $customer ? 'customers' : 'suppliers';
    $tabs = $customer
        ? ['' => 'كل العملاء', 'individuals' => 'أفراد', 'companies' => 'شركات', 'debtors' => 'عليهم مبالغ', 'over-limit' => 'تجاوزوا حد الائتمان', 'birthdays' => '🎂 '.__('أعياد الميلاد').(($birthdaysWeek ?? 0) ? ' ('.$birthdaysWeek.')' : '')]
        : ['' => 'كل الموردين', 'companies' => 'شركات', 'individuals' => 'أفراد', 'payable' => 'لهم مستحقات'];
    $f = fn ($v) => number_format((float) $v, 2);
    $dlg = $customer ? 'dlg-customer' : 'dlg-supplier';
    $edit = fn ($party) => json_encode($party->formValues($role));
    $birthdays ??= collect();
    $est = auth()->user()->establishment;
    $canCreate = auth()->user()->canRoute('parties.store', 'POST');
    $bdWhen = fn ($b) => ($b['days'] === 0 ? __('اليوم') : ($b['days'] === 1 ? __('غدًا') : __('بعد :days أيام', ['days' => $b['days']]))).' · '.$b['date']->format('m-d');
@endphp
<x-layouts.app :title="$customer ? __('العملاء') : __('الموردين')">
    <x-slot:actions>@if (auth()->user()->can($customer ? 'sell' : 'purchase') && auth()->user()->canRoute('imports.index'))<a href="{{ route('imports.index', ['type' => $customer ? 'customers' : 'suppliers']) }}" class="btn btn-ghost">{{ __('استيراد') }}</a>@endif @if ($canCreate)<button type="button" class="btn btn-primary" onclick='openForm("{{ $dlg }}")'>+ {{ $customer ? __('عميل') : __('مورد') }}</button>@endif</x-slot:actions>
    @if ($customer)
        @include('partials.addon-suggest', ['only' => ['deposits', 'price_lists'], 'where' => 'customers'])
    @endif
    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        @if ($customer)
            <x-stat :label="__('العملاء')" :value="$summary['count']" :hint="__(':count شركة', ['count' => $summary['companies']])" />
            <x-stat :label="__('مستحق لنا')" :value="$summary['receivable']" money tone="warn" :hint="__(':count عميل عليهم مبالغ', ['count' => $summary['debtors']])" />
            <x-stat :label="__('تجاوزوا حد الائتمان')" :value="$summary['over_limit']" :tone="$summary['over_limit'] ? 'bad' : null" :hint="__('البيع الآجل لهم موقوف')" />
            <x-stat :label="__('مبيعات العملاء هذا الشهر')" :value="$summary['month']" money :hint="__(':count فاتورة باسم عميل', ['count' => $summary['month_count']])" />
        @else
            <x-stat :label="__('الموردين')" :value="$summary['count']" :hint="__(':count شركة', ['count' => $summary['companies']])" />
            <x-stat :label="__('مستحق علينا')" :value="$summary['payable']" money tone="bad" :hint="__(':count مورد لهم مستحقات', ['count' => $summary['creditors']])" />
            <x-stat :label="__('مشتريات هذا الشهر')" :value="$summary['month']" money :hint="__(':count فاتورة مشتريات', ['count' => $summary['month_count']])" />
            @canany(['purchase', 'reports'])
            <div class="card flex flex-col justify-center gap-2 !p-4">
                @can('purchase')<a href="{{ route('purchases.index') }}" class="btn btn-ghost">{{ __('فواتير المشتريات') }}</a>@endcan
                @can('reports')<a href="{{ route('reports.show', 'purchases-by-supplier') }}" class="btn btn-ghost">{{ __('تقرير المشتريات حسب المورد') }}</a>@endcan
            </div>
            @endcanany
        @endif
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach ($tabs as $key => $label)
            <a href="{{ route($route, array_filter(['tab' => $key, 'q' => $q, 'cf' => $cf])) }}" @class(['btn', 'btn-primary' => $tab == $key, 'btn-ghost' => $tab != $key])>{{ __($label) }}</a>
        @endforeach
        <form method="GET" class="ms-auto flex flex-wrap gap-2">
            @if ($tab)<input type="hidden" name="tab" value="{{ $tab }}">@endif
            @include('partials.custom-filters', ['fields' => $cfFilters, 'selected' => $cf])
            <input name="q" value="{{ $q }}" class="input w-64" placeholder="{{ __('الاسم، الجوال، الرمز، الرقم الضريبي') }}">
        </form>
        <a href="{{ route($route, array_filter(['tab' => $tab, 'q' => $q, 'cf' => $cf, 'export' => 'xlsx'])) }}" class="btn btn-ghost" title="{{ __('تصدير القائمة الحالية (بنفس التصفية والبحث) إلى Excel') }}">{{ __('تصدير Excel') }}</a>
        <div data-cols-slot="{{ $customer ? 'customers' : 'suppliers' }}"></div>
    </div>

    @if ($customer && $tab === 'birthdays')
        <div class="card mb-4 grid gap-4 !p-4 lg:grid-cols-2">
            <div>
                <h2 class="font-semibold">{{ __('أعياد ميلاد العملاء خلال 30 يومًا') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('من تاريخ الميلاد في بيانات العميل (الأفراد). زر «تهنئة واتساب» يفتح الرسالة جاهزة باسم العميل ويسجّل أنها أُرسلت، ويظهر تنبيه «أعياد ميلاد اليوم» في الجرس كل صباح.') }}</p>
            </div>
            @can('settings')
                <form method="POST" action="{{ route('customers.birthday-message') }}" class="space-y-2">@csrf @method('PUT')
                    <label class="label" for="bd-msg">{{ __('نص الرسالة') }}</label>
                    <textarea id="bd-msg" name="birthday_message" rows="3" maxlength="500" class="input">{{ $birthdayTemplate }}</textarea>
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs text-slate-500">{name} {{ __('الاسم الأول') }} · {full_name} {{ __('الاسم الكامل') }} · {store} {{ __('اسم المنشأة') }} · {points} {{ __('نقاط الهدية') }}</span><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
                </form>
            @else
                <div class="rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60">{{ $birthdayTemplate }}</div>
            @endcan
        </div>
    @endif

    <div class="card overflow-x-auto">
        <table class="table" data-cols="{{ $customer ? 'customers' : 'suppliers' }}">
            <thead><tr>
                <th>{{ __('الرمز') }}</th><th>{{ __('الاسم') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الجوال') }}</th><th>{{ __('الرقم الضريبي') }}</th>
                @if ($customer)
                    <th class="text-end">{{ __('الفواتير') }}</th><th class="text-end">{{ __('إجمالي المبيعات') }}</th><th>{{ __('آخر شراء') }}</th><th class="text-end">{{ __('حد الائتمان') }}</th><th class="text-end">{{ __('مستحق لنا') }}</th>
                @else
                    <th class="text-end">{{ __('الفواتير') }}</th><th class="text-end">{{ __('إجمالي المشتريات') }}</th><th>{{ __('آخر توريد') }}</th><th class="text-end">{{ __('مستحق له') }}</th>
                @endif
                <th></th>
            </tr></thead>
            <tbody>
            @forelse ($parties as $party)
                @php $over = $customer && (float) $party->credit_limit > 0 && $party->balance > $party->credit_limit; @endphp
                <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/40" data-peek="{{ route('parties.show', [$party, 'as' => $customer ? 'customer' : 'supplier']) }}">
                    <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->code }}</td>
                    <td class="font-medium">
                        <a href="{{ route('parties.show', $party) }}" data-peek-link class="hover:underline">{{ $party->name }}</a>
                        @if ($party->is_customer && $party->is_supplier)<span class="badge ms-1">{{ $customer ? __('ومورد') : __('وعميل') }}</span>@endif
                        @if ($customer && ($bd = $birthdays->get($party->id)))<span @class(['badge ms-1 whitespace-nowrap', 'badge-warn' => $bd['days'] === 0])>🎂 {{ $bdWhen($bd) }}{{ $bd['age'] ? ' · '.__(':age سنة', ['age' => $bd['age']]) : '' }}{{ $bd['greeted'] ? ' · ✓ '.__('تمت التهنئة') : '' }}</span>@endif
                        @if ($cfList = \App\Models\CustomField::shown(\App\Models\CustomField::for($party->establishment_id, $customer ? 'customer' : 'supplier'), $party->custom_fields, true))<div class="mt-0.5 text-xs font-normal text-slate-500">{{ collect($cfList)->map(fn ($v, $k) => $k.': '.$v)->join(' · ') }}</div>@endif
                        @if ($customer && ($party->priceList || $party->group))<div class="mt-0.5 text-xs font-normal text-slate-500">{{ collect([$party->group?->name, $party->priceList ? __('قائمة:').' '.$party->priceList->name : ($party->group?->priceList ? __('قائمة:').' '.$party->group->priceList->name : null)])->filter()->join(' · ') }}</div>@endif
                    </td>
                    <td>{{ __(\App\Models\Party::KINDS[$party->kind]) }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->phone ?? '—' }}</td>
                    <td dir="ltr" class="text-end tabular-nums">{{ $party->vat_number ?? '—' }}</td>
                    @if ($customer)
                        <td class="text-end tabular-nums">{{ $party->sales_count }}</td>
                        <td class="text-end tabular-nums">{{ $f($party->sales_total) }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->last_sale_at ? \Illuminate\Support\Carbon::parse($party->last_sale_at)->timezone(config('app.display_timezone'))->format('Y-m-d') : '—' }}</td>
                        <td class="text-end tabular-nums text-slate-500">{{ (float) $party->credit_limit > 0 ? $f($party->credit_limit) : __('بدون حد') }}</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-amber-600' => $party->balance > 0 && ! $over, 'text-rose-600' => $over])>
                            {{ $f(max(0, $party->balance)) }}@if ($over)<span class="badge badge-bad ms-1">{{ __('تجاوز الحد') }}</span>@endif
                        </td>
                    @else
                        <td class="text-end tabular-nums">{{ $party->purchases_count }}</td>
                        <td class="text-end tabular-nums">{{ $f($party->purchases_sum_total) }}</td>
                        <td class="whitespace-nowrap tabular-nums text-slate-500">{{ $party->last_purchase_at ? \Illuminate\Support\Carbon::parse($party->last_purchase_at)->timezone(config('app.display_timezone'))->format('Y-m-d') : '—' }}</td>
                        <td @class(['text-end font-semibold tabular-nums', 'text-rose-600' => $party->balance < 0])>{{ $f(max(0, -$party->balance)) }}</td>
                    @endif
                    <td class="whitespace-nowrap text-end">
                        @if ($customer && ($birthdays->get($party->id)['days'] ?? null) === 0 && ($gift = \App\Services\Loyalty::birthdayGift($party->id, now(config('app.display_timezone'))->year)))
                            <span class="badge me-1" title="{{ __('هدية عيد الميلاد من برنامج الولاء') }}">🎁 +{{ __(':points نقطة', ['points' => number_format($gift->points)]) }}</span>
                        @endif
                        @if ($customer && ($bd = $birthdays->get($party->id)) && ($wa = \App\Services\Birthdays::whatsappUrl($est, $party)))
                            <a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost !px-2.5 !py-1 me-2 text-xs" onclick="fetch('{{ route('parties.birthday-greeted', $party, false) }}', {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content}})">{{ __('تهنئة واتساب') }}</a>
                        @endif
                        <a href="{{ route('parties.show', $party) }}" class="text-sm text-slate-500 hover:text-brand-600">{{ __('كشف الحساب') }}</a>
                        <button type="button" class="ms-2 text-sm text-slate-500 hover:text-brand-600" onclick='openForm("{{ $dlg }}", {{ $edit($party) }}, "{{ route('parties.update', $party) }}")'>{{ __('تعديل') }}</button>
                    </td>
                </tr>
            @empty
                <x-empty-row :cols="$customer ? 11 : 10" :icon="$customer ? 'users' : 'truck'" :hint="$customer ? __('أضف عملاءك أو استوردهم، أو سجّلهم أثناء البيع.') : __('أضف مورديك لتسجيل المشتريات وأوامر الشراء.')">{{ $customer ? __('لا يوجد عملاء بعد') : __('لا يوجد موردون بعد') }}<x-slot:action>@if ($canCreate)<button type="button" class="btn btn-primary" onclick='openForm("{{ $dlg }}")'>+ {{ $customer ? __('عميل') : __('مورد') }}</button>@endif</x-slot:action></x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $parties->links() }}</div>
    </div>

    @include($customer ? 'partials.customer-dialog' : 'partials.supplier-dialog')
</x-layouts.app>
