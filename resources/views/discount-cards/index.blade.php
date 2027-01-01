{{-- بطاقات الخصم (TAS-2984): الأرقام، والحالات، والبحث بالرقم أو الاسم أو الجوال، والإصدار اليدوي. البيع المدفوع من نقطة البيع بصنف الخطة --}}
@php
    $cur = \App\Support\Currency::symbol(auth()->user()->establishment->currency);
    $states = ['active' => 'سارية', 'expiring' => 'تنتهي خلال 30 يومًا', 'expired' => 'منتهية', 'cancelled' => 'ملغاة'];
@endphp
<x-layouts.app :title="__('بطاقات الخصم')">
    <x-slot:actions>
        @if ($plans->where('is_active', true)->isNotEmpty())
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-issue", {count: 1, plan: {{ json_encode($plans->where("is_active", true)->first()->public_id) }}})'>+ {{ __('إصدار بطاقة') }}</button>
        @endif
    </x-slot:actions>
    @include('discount-cards._nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('البطاقات السارية')" :value="number_format($stats['active'])" :href="route('discount-cards.index', ['state' => 'active'])" />
        <x-stat :label="__('تنتهي خلال 30 يومًا')" :value="number_format($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :href="route('discount-cards.index', ['state' => 'expiring'])" />
        <x-stat :label="__('مرات الاستخدام')" :value="number_format($stats['uses'])" />
        <x-stat :label="__('وفّر الأعضاء')" :value="number_format($stats['saved'], 2).' '.$cur" money />
    </div>

    @if ($plans->isEmpty())
        <div class="card mb-4 text-center">
            <div class="font-bold">{{ __('ابدأ بخطة عضوية') }}</div>
            <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">{{ __('الخطة تحدد مدة البطاقة وسعرها وعدد بطاقاتها، ويُنشأ لها صنف يُباع من نقطة البيع والمتجر الإلكتروني فتصدر البطاقة تلقائيًا باسم العميل.') }}</p>
            @can('settings')<a href="{{ route('discount-cards.network.plans') }}" class="btn btn-primary mt-3">{{ __('إضافة خطة') }}</a>@endcan
        </div>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $q }}" class="input w-64 max-w-full" placeholder="{{ __('رقم البطاقة أو الاسم أو الجوال') }}" aria-label="{{ __('بحث') }}">
        @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
        <div class="flex flex-wrap gap-1.5">
            <a href="{{ route('discount-cards.index', array_filter(['q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => ! $state])>{{ __('الكل') }}</a>
            @foreach ($states as $k => $l)<a href="{{ route('discount-cards.index', array_filter(['state' => $k, 'q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => $state === $k])>{{ __($l) }}</a>@endforeach
        </div>
    </form>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table w-full">
                <thead><tr><th>{{ __('رقم البطاقة') }}</th><th>{{ __('حامل البطاقة') }}</th><th>{{ __('الخطة') }}</th><th>{{ __('صالحة حتى') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('الاستخدام') }}</th><th class="text-end">{{ __('التوفير') }}</th></tr></thead>
                <tbody>
                    @forelse ($cards as $c)
                        @php $st = $c->state(); @endphp
                        <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="location.href=@js(route('discount-cards.show', $c))">
                            <td class="whitespace-nowrap"><a href="{{ route('discount-cards.show', $c) }}" class="font-semibold tabular-nums" dir="ltr">{{ $c->displayNumber() }}</a></td>
                            <td><div>{{ $c->holder() }}</div>@if ($ph = $c->holder_phone ?: $c->party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $ph }}</div>@endif</td>
                            <td>{{ $c->plan->displayName() }}</td>
                            <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $c->ends_on->format('Y-m-d') }}</td>
                            <td><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $st === 'active'])>{{ __(\App\Models\DiscountCard::STATUSES[$st]) }}</span></td>
                            <td class="text-end tabular-nums">{{ $c->uses_count }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums">{{ number_format((float) $c->saved_total, 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="py-10 text-center text-slate-500">{{ __('لا بطاقات.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $cards->links() }}</div>

    <x-form-dialog id="dlg-issue" :label="__('بطاقة')" :title="__('إصدار بطاقة')" :action="route('discount-cards.store')" :submit="__('إصدار')" :hint="__('للإهداء أو عضويات الشركات. البيع المدفوع من نقطة البيع بصنف الخطة.')">
            <div class="sm:col-span-2"><label class="label" for="is-plan">{{ __('الخطة') }}</label><select id="is-plan" name="plan" class="input" required>@foreach ($plans->where('is_active', true) as $p)<option value="{{ $p->public_id }}">{{ $p->displayName() }} — {{ $p->months }} {{ __('شهر') }}@if ($p->members > 1) · {{ __(':n بطاقات', ['n' => $p->members]) }}@endif</option>@endforeach</select></div>
            <div class="sm:col-span-2"><label class="label" for="is-party">{{ __('العميل') }}</label><select id="is-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('بلا عميل مسجل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->phone) — {{ $p->phone }}@endif</option>@endforeach</select></div>
            <div><label class="label" for="is-name">{{ __('اسم حامل البطاقة') }}</label><input id="is-name" name="holder_name" class="input" maxlength="120"></div>
            <div><label class="label" for="is-phone">{{ __('جوال حامل البطاقة') }}</label><input id="is-phone" name="holder_phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
            <div><label class="label" for="is-count">{{ __('عدد الاشتراكات') }}</label><input id="is-count" name="count" type="number" min="1" max="200" class="input tabular-nums" required></div>
            <div><label class="label" for="is-start">{{ __('تبدأ في') }}</label><input id="is-start" name="starts_on" type="date" class="input"></div>
    </x-form-dialog>
</x-layouts.app>
