@php
    use App\Models\GiftCard;
    $f = fn ($v) => number_format((float) $v, 2);
    $u = auth()->user();
    $tabs = ['active' => 'السارية', 'redeemed' => 'المستخدمة', 'expired' => 'المنتهية', 'cancelled' => 'الملغاة', 'all' => 'الكل'];
@endphp
<x-layouts.app :title="__('بطاقات الهدايا والقسائم')" :subtitle="__('رصيد مدفوع مقدمًا يستخدمه حامله في أي فرع كطريقة دفع. يبقى التزامًا على المنشأة حتى يُستخدم أو تنتهي صلاحيته.')">
    <x-slot:actions>
        @can('reports')<a href="{{ route('reports.show', 'gift-cards') }}" class="btn btn-ghost">{{ __('التقرير') }}</a>@endcan
        @can('settings')<button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-gc-settings').showModal()">{{ __('الإعدادات') }}</button>@endcan
        @can('price-override')<button type="button" class="btn btn-ghost" onclick="openForm('dlg-promo')">+ {{ __('قسائم ترويجية') }}</button>@endcan
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-sell')">+ {{ __('بيع بطاقة هدية') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat :label="__('الأرصدة القائمة (التزام 2109)')" :value="$summary['outstanding']" money :hint="__(':count بطاقة سارية', ['count' => $summary['active']])" />
        <x-stat :label="__('المبيع والمشحون هذا الشهر')" :value="$summary['sold_month']" money :hint="\App\Platform\PosControls::words(__('دخل الصندوق بدون ضريبة — الضريبة على فاتورة الاستخدام'), __('مقبوض بدون ضريبة — الضريبة على فاتورة الاستخدام'))" />
        <x-stat :label="__('المستخدم في الفواتير هذا الشهر')" :value="$summary['redeemed_month']" money />
        <x-stat :label="__('تنتهي خلال 30 يومًا')" :value="$summary['expiring']" :tone="$summary['expiring'] ? 'warn' : null" :hint="__('أرصدة منتهية هذه السنة :amount', ['amount' => $f($summary['breakage_year'])])" />
    </div>

    <form method="GET" action="{{ route('gift-cards.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 !p-3" id="gc-check">
        <div class="min-w-64 flex-1"><label class="label !text-xs" for="gc-q">{{ __('رقم البطاقة أو اسم الحامل أو الجوال') }}</label>
            <input id="gc-q" name="q" value="{{ request('q') }}" class="input text-lg tracking-wider" dir="ltr" autocomplete="off" placeholder="{{ __('امسح باركود البطاقة…') }}" autofocus></div>
        <div><label class="label !text-xs" for="gc-type">{{ __('النوع') }}</label><select id="gc-type" name="type" class="input !w-44"><option value="">{{ __('الكل') }}</option>@foreach (GiftCard::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ __($l) }}</option>@endforeach</select></div>
        <input type="hidden" name="status" value="{{ $status }}">
        <button class="btn btn-primary">{{ __('بحث') }}</button>
    </form>

    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach ($tabs as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['-mb-px border-b-2 px-3 py-2 text-sm', 'border-slate-900 font-semibold dark:border-white' => $status === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $status !== $k])>
                {{ __($l) }} <span class="text-xs text-slate-400 tabular-nums">{{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</span></a>
        @endforeach
        @if (request('batch'))<span class="ms-auto self-center text-sm">{{ __('الإصدار') }} <b dir="ltr">{{ request('batch') }}</b> · <a href="{{ route('gift-cards.batch', request('batch')) }}" target="_blank" class="underline">{{ __('طباعة الكل') }}</a> · <a href="{{ route('gift-cards.index') }}" class="text-slate-500 underline">{{ __('إلغاء الفلتر') }}</a></span>@endif
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('البطاقة') }}</th><th>{{ __('النوع') }}</th><th>{{ __('الحامل') }}</th><th>{{ __('الإصدار') }}</th><th class="text-end">{{ __('القيمة') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th>{{ __('الصلاحية') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('gift-cards.show', $c) }}" class="font-medium tabular-nums hover:underline" dir="ltr">{{ $c->displayCode() }}</a>@if ($c->batch)<div class="text-xs text-slate-500" dir="ltr">{{ $c->batch }}</div>@endif</td>
                    <td class="whitespace-nowrap text-sm">{{ __(GiftCard::TYPES[$c->type]) }}</td>
                    <td class="text-sm">{{ $c->party?->name ?? $c->recipient_name ?? '—' }}@if ($c->recipient_phone)<div class="text-xs text-slate-500" dir="ltr">{{ $c->recipient_phone }}</div>@endif</td>
                    <td class="whitespace-nowrap text-sm text-slate-500 tabular-nums">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}<div class="text-xs">{{ collect([$c->branch?->code ?? __('كل الفروع'), $c->user?->name])->filter()->implode(' · ') }}</div></td>
                    <td class="text-end tabular-nums text-slate-500">{{ $f($c->initial_amount) }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $f($c->balance) }}</td>
                    <td class="whitespace-nowrap text-sm tabular-nums">@if ($c->expires_on)<span @class(['text-rose-600' => $c->status === 'active' && $c->expires_on->lte(now()->addDays(30))])>{{ $c->expires_on->format('Y-m-d') }}</span>@else<span class="text-slate-400">{{ __('بدون') }}</span>@endif</td>
                    <td><span class="{{ GiftCard::TONES[$c->status] }}">{{ __(GiftCard::STATUSES[$c->status]) }}</span></td>
                    <td class="whitespace-nowrap text-sm"><a href="{{ route('gift-cards.print', $c) }}" target="_blank" class="act" title="{{ __('طباعة') }}" aria-label="{{ __('طباعة') }}"><x-icon name="print" class="size-4" /></a></td>
                </tr>
            @empty
                <x-empty-row cols="9">{{ request('q') ? __('لا توجد بطاقات تطابق البحث.') : __('لا توجد بطاقات.') }}</x-empty-row>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>

    <x-form-dialog id="dlg-sell" :label="__('بطاقة هدية')" :title="__('بيع بطاقة هدية')" :action="route('gift-cards.store')" wide>
        <div class="fd-sec">{{ __('البطاقة') }}</div>
        <div class="sm:col-span-2"><label class="label">{{ __('القيمة') }}</label>
            <div class="flex flex-wrap gap-2">
                @foreach ([50, 100, 200, 300, 500, 1000] as $v)<button type="button" class="btn btn-ghost tabular-nums" onclick="this.closest('form').amount.value={{ $v }}">{{ $v }}</button>@endforeach
                <input name="amount" type="number" step="0.01" min="1" max="{{ \App\Services\GiftCardService::MAX_AMOUNT }}" class="input !w-36 text-lg" required dir="ltr" value="{{ old('amount') }}" placeholder="{{ __('مبلغ آخر') }}" aria-label="{{ __('القيمة') }}">
            </div></div>
        <div><label class="label" for="sl-qty">{{ __('عدد البطاقات') }}</label><input id="sl-qty" name="quantity" type="number" min="1" max="100" value="{{ old('quantity', 1) }}" class="input" dir="ltr"><div class="mt-1 text-xs text-slate-500">{{ __('أكثر من بطاقة = إصدار واحد يُطبع معًا (هدايا موظفين، شركات).') }}</div></div>
        @include('gift-cards.validity', ['px' => 'sl'])
        <div class="fd-sec">{{ __('التصميم') }}</div>
        @include('gift-cards.design', ['selected' => $suggested])
        <div class="fd-sec">{{ __('المُهدى إليه') }}</div>
        @include('gift-cards.holder', ['px' => 'sl'])
        <div class="fd-sec">{{ __('الدفع') }}</div>
        @include('partials.pay-fields', ['prefix' => 'sl'])
        <p class="text-xs text-slate-500 sm:col-span-2">{{ \App\Platform\PosControls::words(__('يدخل المبلغ الصندوق كالتزام (2109) بدون فاتورة ضريبية — البطاقة قسيمة متعددة الأغراض، والضريبة تُحسب على فاتورة المشتريات عند استخدامها.'), __('يُقيَّد المبلغ التزامًا (2109) بدون فاتورة ضريبية — البطاقة قسيمة متعددة الأغراض، والضريبة تُحسب على فاتورة المشتريات عند استخدامها.')) }}</p>
    </x-form-dialog>

    @can('price-override')
        <x-form-dialog id="dlg-promo" :label="__('قسائم ترويجية')" :title="__('إصدار قسائم ترويجية')" :action="route('gift-cards.promo')" wide>
            <div class="fd-sec">{{ __('القسيمة') }}</div>
            <div><label class="label" for="pr-amount">{{ __('قيمة القسيمة') }}</label><input id="pr-amount" name="amount" type="number" step="0.01" min="1" class="input text-lg" required dir="ltr"></div>
            <div><label class="label" for="pr-qty">{{ __('العدد') }}</label><input id="pr-qty" name="quantity" type="number" min="1" max="500" value="1" class="input" dir="ltr"></div>
            <div><label class="label" for="pr-branch">{{ __('الفرع') }}</label><select id="pr-branch" name="branch_id" class="input"><option value="">{{ __('كل الفروع (المنشأة)') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->name }}</option>@endforeach</select></div>
            @include('gift-cards.validity', ['px' => 'pr'])
            <div class="sm:col-span-2"><label class="label" for="pr-note">{{ __('سبب الإصدار') }}</label><input id="pr-note" name="note" class="input" required maxlength="255" placeholder="{{ __('مثال: حملة اليوم الوطني، تعويض عميل عن تأخير طلب') }}"></div>
            <div class="fd-sec">{{ __('التصميم') }}</div>
            @include('gift-cards.design', ['selected' => $suggested])
            <div class="fd-sec">{{ __('المُهدى إليه') }}</div>
            @include('gift-cards.holder', ['px' => 'pr'])
            <p class="text-xs text-slate-500 sm:col-span-2">{{ __('بدون قبض: تُقيَّد مصروف قسائم ترويجية (5224) مقابل الالتزام. القسيمة التي تنتهي دون استخدام تعكس المصروف، ولا يُرد رصيدها نقدًا.') }}</p>
        </x-form-dialog>
    @endcan

    @can('settings')
        <dialog id="dlg-gc-settings" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('gift-cards.settings') }}" class="space-y-4 p-6">@csrf @method('PUT')
                <h3 class="text-lg font-bold">{{ __('إعدادات بطاقات الهدايا') }}</h3>
                <div><label class="label" for="st-months">{{ __('مدة الصلاحية الافتراضية (شهر)') }}</label><input required id="st-months" name="validity_months" type="number" min="0" max="120" value="{{ $settings['validity_months'] }}" class="input" dir="ltr"><div class="mt-1 text-xs text-slate-500">{{ __('0 = بدون انتهاء. الرصيد المنتهي يتحول لإيراد (4221) تلقائيًا كل ليلة.') }}</div></div>
                <label class="flex items-start gap-2 text-sm"><input type="hidden" name="require_pin" value="0"><input type="checkbox" name="require_pin" value="1" @checked($settings['require_pin']) class="mt-1"> {{ __('رمز سري من 4 أرقام لكل بطاقة جديدة (يُطلب عند الاستخدام، ويُطبع تحت طبقة الخدش أو يُرسل للحامل)') }}</label>
                @php($pp = \App\Wallet\Prepaid::settings(auth()->user()->establishment))
                <fieldset class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-800" data-prepaid-settings>
                    <legend class="px-1 text-sm font-bold">{{ __('الرصيد المدفوع مسبقًا') }}</legend>
                    <label class="flex items-start gap-2 text-sm"><input type="hidden" name="prepaid_on" value="0"><input type="checkbox" name="prepaid_on" value="1" @checked($pp['on']) class="mt-1"> {{ __('يشحن العميل رصيده بنفسه من «رصيدي ومكافآتي» في المتجر الإلكتروني، بالدفع الإلكتروني المفعّل، ويدفع به في المتجر والفروع') }}</label>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div><label class="label" for="st-pmin">{{ __('أقل مبلغ للشحن') }}</label><input id="st-pmin" name="prepaid_min" type="number" min="1" step="0.01" value="{{ $pp['min'] }}" class="input" dir="ltr"></div>
                        <div><label class="label" for="st-pmax">{{ __('أعلى مبلغ للشحن') }}</label><input id="st-pmax" name="prepaid_max" type="number" min="1" step="0.01" value="{{ $pp['max'] }}" class="input" dir="ltr"></div>
                    </div>
                    <div class="text-xs text-slate-500">{{ __('بطاقة رصيد واحدة لكل عميل بلا انتهاء، تُقيَّد على التزام البطاقات (2109). ويظهر زر «شحن الرصيد» في بطاقة العميل على Apple Wallet.') }}</div>
                </fieldset>
                <div><div class="label">{{ __('تصميم البطاقات الجديدة') }}</div>
                    @include('gift-cards.design', ['selected' => $settings['design'] ?? 'auto', 'auto' => true])
                    <div class="mt-1 text-xs text-slate-500">{{ __('«حسب النشاط» يختار الرسم من نشاط المنشأة الرئيسي: أكواب للمقهى، وسيارات لمغسلة السيارات، وهكذا. ويمكن تغييره لكل بطاقة عند البيع.') }}</div></div>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
            </form>
        </dialog>
    @endcan

    @if (session('print_url'))<script>addEventListener('DOMContentLoaded', () => window.printDialog.open(@js(session('print_url'))))</script>@endif
    @if ($errors->any() && old('amount'))<script>addEventListener('DOMContentLoaded', () => document.getElementById(@js(old('note') !== null ? 'dlg-promo' : 'dlg-sell')).showModal())</script>@endif
</x-layouts.app>
