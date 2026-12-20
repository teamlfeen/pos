{{-- مشتركو النادي (TAS-3615): الأرقام، والحالات، والبحث بالرقم أو الاسم أو الجوال، والإضافة اليدوية (نقل من نظام سابق). البيع المدفوع من نقطة البيع بصنف الباقة --}}
@php
    $states = ['active' => 'نشطة', 'expiring' => 'تنتهي خلال 7 أيام', 'frozen' => 'مجمّدة', 'expired' => 'منتهية', 'cancelled' => 'ملغاة'];
@endphp
<x-layouts.app :title="__('مشتركو النادي')">
    <x-slot:actions>
        <a href="{{ route('gym.reception') }}" class="btn btn-ghost">{{ __('الاستقبال والدخول') }}</a>
        @if (auth()->user()->canRoute('parties.store', 'POST'))
            <button type="button" class="btn btn-ghost" onclick='openForm("dlg-customer")'>+ {{ __('عضو جديد') }}</button>
        @endif
        @if ($plans->isNotEmpty())
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-member", {plan: {{ json_encode($plans->first()->public_id) }}})'>+ {{ __('اشتراك جديد') }}</button>
        @endif
    </x-slot:actions>
    @include('gym._nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('العضويات النشطة')" :value="number_format($stats['active'])" :href="route('gym.index', ['state' => 'active'])" />
        <x-stat :label="__('تنتهي خلال 7 أيام')" :value="number_format($stats['expiring'])" :tone="$stats['expiring'] ? 'warn' : null" :href="route('gym.index', ['state' => 'expiring'])" />
        <x-stat :label="__('مجمّدة الآن')" :value="number_format($stats['frozen'])" :href="route('gym.index', ['state' => 'frozen'])" />
        <x-stat :label="__('زيارات اليوم')" :value="number_format($stats['today'])" :href="route('gym.checkins')" />
    </div>

    @if ($plans->isEmpty())
        <div class="card mb-4 text-center">
            <div class="font-bold">{{ __('ابدأ بباقات النادي') }}</div>
            <p class="mx-auto mt-1 max-w-lg text-sm text-slate-500">{{ __('الباقة تحدد الفئة والمدة والسعر وحد الزيارات والتجميد، ولها صنف يُباع من نقطة البيع وبوابة المشتركين.') }}</p>
            @can('settings')<a href="{{ route('gym.plans') }}" class="btn btn-primary mt-3">{{ __('إضافة باقة') }}</a>@endcan
        </div>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $q }}" class="input w-80 max-w-full" placeholder="{{ __('رقم العضوية أو الاسم أو الجوال') }}" aria-label="{{ __('بحث') }}">
        @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
        <div class="flex flex-wrap gap-1.5">
            <a href="{{ route('gym.index', array_filter(['q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => ! $state])>{{ __('الكل') }}</a>
            @foreach ($states as $k => $l)<a href="{{ route('gym.index', array_filter(['state' => $k, 'q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => $state === $k])>{{ __($l) }}</a>@endforeach
        </div>
    </form>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table w-full">
                <thead><tr><th>{{ __('المشترك') }}</th><th>{{ __('رقم العضوية') }}</th><th>{{ __('الباقة') }}</th><th>{{ __('تنتهي في') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('الزيارات') }}</th></tr></thead>
                <tbody>
                    @forelse ($members as $m)
                        @php $st = $m->state(); @endphp
                        <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="location.href=@js(route('gym.show', $m))">
                            <td><a href="{{ route('gym.show', $m) }}" class="font-semibold">{{ $m->holderName() }}</a>@if ($m->party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $m->party->phone }}</div>@endif</td>
                            <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $m->number }}</td>
                            <td>{{ $m->plan->displayName() }}@if ($m->plan->category)<div class="text-xs text-slate-500">{{ $m->plan->displayCategory() }}</div>@endif</td>
                            <td class="whitespace-nowrap"><span class="tabular-nums" dir="ltr">{{ $m->ends_on->format('Y-m-d') }}</span>@if (in_array($st, ['active', 'frozen'], true))<div class="text-xs text-slate-500">{{ \App\Models\GymMembership::daysLabel($m->daysLeft()) }}</div>@endif</td>
                            <td><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $st === 'active'])>{{ __(\App\Models\GymMembership::STATES[$st]) }}</span></td>
                            <td class="text-end tabular-nums">{{ $m->visits_used }}@if ($m->visits_total !== null)<span class="text-slate-500">/{{ $m->visits_total }}</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا مشتركين.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $members->links() }}</div>

    <x-form-dialog id="dlg-member" :label="__('اشتراك')" :title="__('إضافة مشترك')" :action="route('gym.store')" :submit="__('إضافة')" :hint="__('لنقل المشتركين من نظام سابق أو لاشتراك دُفع خارج النظام. البيع المدفوع من نقطة البيع بصنف الباقة، فتصدر فاتورته.')">
        <div class="sm:col-span-2"><label class="label" for="gm-party">{{ __('المشترك') }}</label><select id="gm-party" name="party_id" class="input" data-picker="customer" required><option value="">{{ __('اختر العميل') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->phone) — {{ $p->phone }}@endif</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="gm-plan">{{ __('الباقة') }}</label><select id="gm-plan" name="plan" class="input" required>@foreach ($plans as $p)<option value="{{ $p->public_id }}">{{ $p->category ? $p->displayCategory().' — ' : '' }}{{ $p->displayName() }} · {{ $p->periodLabel() }}</option>@endforeach</select></div>
        <div><label class="label" for="gm-start">{{ __('تبدأ في') }}</label><input id="gm-start" name="starts_on" type="date" class="input"><p class="mt-1 text-xs text-slate-500">{{ __('فارغ = تمديد العضوية القائمة في الفئة، أو من اليوم.') }}</p></div>
        <div><label class="label" for="gm-branch">{{ __('الفرع') }}</label><select id="gm-branch" name="branch_id" class="input"><option value="">—</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->label() }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="gm-note">{{ __('السبب') }}</label><input id="gm-note" name="note" class="input" required maxlength="200" placeholder="{{ __('منقول من النظام السابق') }}"></div>
    </x-form-dialog>
    @if (auth()->user()->canRoute('parties.store', 'POST'))
        @include('partials.customer-dialog')
    @endif
</x-layouts.app>
