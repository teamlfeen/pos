{{-- عضوية مشترك (TAS-3615): الحالة والرصيد، والعمليات (دخول يدوي، وتجميد وفكّه، وتعويض، وإلغاء)، وسجل العمليات بمن ومتى وقبل وبعد، والزيارات --}}
@php
    $st = $m->state();
    $tz = config('app.display_timezone');
    $today = \App\Services\GymMemberships::today()->toDateString();
    $wNeed = $m->party && \App\Services\GymMemberships::waiverVersion($m->party->establishment);
    $wSigned = $wNeed ? \App\Services\GymMemberships::waiverSigned($m->party) : null;
    $nat = $m->party?->identity['nationality'] ?? null;
@endphp
<x-layouts.app :title="$m->holderName()">
    <x-slot:actions>
        @if (in_array($st, ['active'], true))
            <form method="POST" action="{{ route('gym.checkin', $m) }}">@csrf<button class="btn btn-primary">{{ __('تسجيل دخول') }}</button></form>
        @endif
    </x-slot:actions>
    @include('gym._nav')

    <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
        <div class="space-y-4">
            <div class="card">
                <div class="flex flex-wrap items-start gap-3">
                    @if ($m->party?->photo)<img src="{{ $m->party->photoUrl() }}" alt="" class="size-20 shrink-0 rounded-2xl object-cover">@endif
                    <div class="min-w-0 flex-1">
                        <div class="text-lg font-bold">{{ $m->holderName() }}@if ($m->party?->is_lead) <span class="badge align-middle text-xs">{{ __('عميل محتمل') }}</span>@endif</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            @if ($m->party?->phone)<span dir="ltr">{{ $m->party->phone }}</span>@endif
                            <span>{{ __('رقم العضوية') }} <span class="tabular-nums" dir="ltr">{{ $m->number }}</span></span>
                            @if ($m->branch)<span>{{ $m->branch->label() }}</span>@endif
                            @if ($m->party?->national_id)<span>{{ __('الهوية') }} <span class="tabular-nums" dir="ltr">{{ $m->party->national_id }}</span></span>@endif
                            @if ($nat)<span>{{ __(\App\Models\Employee::NATIONALITIES[$nat] ?? $nat) }}</span>@endif
                            @if ($m->party?->birth_date)<span>{{ __(':n سنة', ['n' => $m->party->birth_date->age]) }}</span>@endif
                            @if ($m->party?->group)<span>{{ __('جهة العمل') }}: {{ $m->party->group->name }}</span>@endif
                            @if ($m->party)<a href="{{ route('parties.show', $m->party) }}" class="hover:underline">{{ __('ملف العضو') }}</a>@endif
                        </div>
                    </div>
                    <span @class(['badge text-sm', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $st === 'active'])>{{ __(\App\Models\GymMembership::STATES[$st]) }}</span>
                </div>
                <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    <div><dt class="text-slate-500">{{ __('الباقة') }}</dt><dd class="font-semibold">{{ $m->plan->displayName() }}@if ($m->plan->category) <span class="font-normal text-slate-500">· {{ $m->plan->displayCategory() }}</span>@endif</dd></div>
                    <div><dt class="text-slate-500">{{ __('من') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $m->starts_on->format('Y-m-d') }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('إلى') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $m->ends_on->format('Y-m-d') }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('المتبقي') }}</dt><dd class="font-semibold">{{ \App\Models\GymMembership::daysLabel($m->daysLeft()) }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('الزيارات') }}</dt><dd class="font-semibold tabular-nums">{{ $m->visits_used }}@if ($m->visits_total !== null) / {{ $m->visits_total }}@else <span class="font-normal text-slate-500">· {{ __('بلا حد') }}</span>@endif</dd></div>
                    <div><dt class="text-slate-500">{{ __('رصيد التجميد') }}</dt><dd class="font-semibold">{{ $m->freezeDaysLeft() ? \App\Models\GymPlan::countLabel($m->freezeDaysLeft(), 'day') : __('لا يوجد') }} @if ($m->freeze_times_total)<span class="font-normal text-slate-500">· {{ __('المرات :a من :b', ['a' => $m->freezesLeft(), 'b' => $m->freeze_times_total]) }}</span>@endif</dd></div>
                    <div><dt class="text-slate-500">{{ __('جلسات المدرب') }}</dt><dd class="font-semibold tabular-nums">{{ $m->pt_sessions_left }}</dd></div>
                    <div><dt class="text-slate-500">{{ __('آخر زيارة') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $m->last_checkin_at?->timezone($tz)->format('Y-m-d H:i') ?? '—' }}</dd></div>
                </dl>
                {{-- الخدمات المجانية (TAS-3621): رصيد كل خدمة، وزر يسجّل استهلاكها --}}
                @if ($m->perks)
                    <div class="mt-4 rounded-lg border border-slate-200 dark:border-slate-800" data-perks>
                        <div class="border-b border-slate-200 px-3 py-2 text-sm font-semibold dark:border-slate-800">{{ __('الخدمات المجانية') }}</div>
                        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($m->perks as $k => $row)
                                @php $left = $row['total'] - $row['used']; @endphp
                                <li class="flex items-center gap-3 px-3 py-2 text-sm">
                                    <span class="min-w-0 flex-1 truncate font-medium">{{ \App\Services\GymMemberships::localized($row, 'name') }}</span>
                                    <span class="tabular-nums text-slate-500">{{ __('استُخدم :a من :b', ['a' => $row['used'], 'b' => $row['total']]) }}</span>
                                    @if ($left > 0 && $m->status !== 'cancelled')
                                        <form method="POST" action="{{ route('gym.perk', $m) }}" onsubmit="return confirm(@js(__('تسجيل استخدام «:name» للعضو؟', ['name' => \App\Services\GymMemberships::localized($row, 'name')])))">@csrf<input type="hidden" name="perk" value="{{ $k }}"><button class="btn btn-ghost !py-1">{{ __('استخدام') }}</button></form>
                                    @else
                                        <span class="badge">{{ __('استُنفدت') }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($wNeed)
                    <div @class(['mt-4 flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-sm', 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200' => $wSigned, 'border-amber-400 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200' => ! $wSigned])>
                        @if ($wSigned)
                            <span>{{ __('وافق على إقرار التنازل :channel في :at', ['channel' => __(\App\Models\GymWaiver::CHANNELS[$wSigned->channel] ?? ''), 'at' => $wSigned->accepted_at->timezone($tz)->format('Y-m-d H:i')]) }}@if ($wSigned->user) · {{ $wSigned->user->name }}@endif</span>
                        @else
                            <span>{{ __('لم يوافق العضو على إقرار التنازل وإخلاء المسؤولية بعد.') }}</span>
                            <form method="POST" action="{{ route('gym.waiver.accept', $m) }}" onsubmit="return confirm(@js(__('هل قرأ العضو الإقرار ووافق عليه؟')))">@csrf<button class="btn btn-primary !py-1.5">{{ __('سجّل موافقته') }}</button></form>
                        @endif
                    </div>
                @endif
                @if ($m->hasFreeze())
                    <div class="mt-4 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700">
                        {{ __('تجميد من :a إلى :b', ['a' => $m->frozen_from->format('Y-m-d'), 'b' => $m->frozen_until->format('Y-m-d')]) }}
                    </div>
                @endif
                @if ($m->status === 'cancelled')
                    <div class="mt-4 rounded-lg border border-rose-300 px-3 py-2 text-sm text-rose-700 dark:border-rose-800 dark:text-rose-300">{{ __('أُلغيت: :r', ['r' => $m->cancel_reason]) }}</div>
                @endif
            </div>

            <div class="card !p-0">
                <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('سجل العضوية') }}</div>
                <div class="overflow-x-auto">
                    <table class="table w-full text-sm">
                        <thead><tr><th>{{ __('الإجراء') }}</th><th>{{ __('الأيام') }}</th><th>{{ __('النهاية قبل') }}</th><th>{{ __('النهاية بعد') }}</th><th>{{ __('المنفّذ') }}</th><th>{{ __('الوقت') }}</th></tr></thead>
                        <tbody>
                            @foreach ($m->logs as $l)
                                <tr>
                                    <td><div class="font-semibold">{{ __(\App\Models\GymMembershipLog::ACTIONS[$l->action] ?? $l->action) }}@if ($l->plan) <span class="font-normal text-slate-500">· {{ $l->plan->displayName() }}</span>@endif</div>@if ($note = $l->noteText())<div class="text-xs text-slate-500">{{ $note }}</div>@endif</td>
                                    <td class="tabular-nums" dir="ltr">{{ $l->days === null ? '—' : ($l->days > 0 ? '+'.$l->days : $l->days) }}</td>
                                    <td class="tabular-nums" dir="ltr">{{ $l->ends_before?->format('Y-m-d') ?? '—' }}</td>
                                    <td class="tabular-nums" dir="ltr">{{ $l->ends_after?->format('Y-m-d') ?? '—' }}</td>
                                    <td>{{ $l->user?->name ?? ($l->by === 'member' ? __('المشترك') : __('النظام')) }}</td>
                                    <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $l->created_at?->timezone($tz)->format('Y-m-d H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card !p-0">
                <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('آخر الزيارات') }}</div>
                @forelse ($m->checkins->take(20) as $c)
                    <div class="flex items-center gap-3 border-b border-slate-100 px-5 py-2 text-sm last:border-0 dark:border-slate-800">
                        <span @class(['size-2 rounded-full', 'bg-emerald-500' => $c->allowed, 'bg-rose-500' => ! $c->allowed])></span>
                        <span class="tabular-nums" dir="ltr">{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</span>
                        <span class="text-slate-500">{{ $c->branch?->label() }}</span>
                        <span class="ms-auto">{{ $c->allowed ? ($c->counted ? __('دخل النادي') : __('دخول متكرر')) : __(\App\Models\GymCheckin::REASONS[$c->reason] ?? '') }}</span>
                    </div>
                @empty
                    <p class="px-5 py-6 text-center text-sm text-slate-500">{{ __('لا زيارات بعد.') }}</p>
                @endforelse
            </div>
        </div>

        <div class="space-y-4">
            <div class="card space-y-2">
                <div class="font-bold">{{ __('إجراءات العضوية') }}</div>
                @if ($m->status !== 'cancelled')
                    @if ($m->hasFreeze())
                        <form method="POST" action="{{ route('gym.unfreeze', $m) }}">@csrf<button class="btn btn-ghost w-full">{{ __('فك التجميد') }}</button></form>
                    @elseif ($m->ends_on->toDateString() >= $today)
                        <button type="button" class="btn btn-ghost w-full" onclick='openForm("dlg-freeze", {from: @json($today), days: {{ max(1, min(7, $m->freezeDaysLeft())) }}})'>{{ __('تجميد') }}</button>
                    @endif
                    <button type="button" class="btn btn-ghost w-full" onclick='openForm("dlg-comp", {days: 1})'>{{ __('أيام تعويض') }}</button>
                    <button type="button" class="btn btn-ghost w-full !text-rose-600" onclick='openForm("dlg-cancel", {})'>{{ __('إلغاء العضوية') }}</button>
                @else
                    <form method="POST" action="{{ route('gym.reactivate', $m) }}">@csrf<button class="btn btn-ghost w-full">{{ __('إعادة التفعيل') }}</button></form>
                @endif
                <p class="text-xs text-slate-500">{{ __('للتجديد أو التمديد: بع باقة من فئته في نقطة البيع باسمه، فتُضاف مدتها بعد نهاية العضوية.') }}</p>
            </div>
            @if ($others->isNotEmpty())
                <div class="card !p-0">
                    <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('عضوياته الأخرى') }}</div>
                    @foreach ($others as $o)
                        <a href="{{ route('gym.show', $o) }}" class="flex items-center gap-2 border-b border-slate-100 px-5 py-2 text-sm last:border-0 hover:bg-slate-50 dark:border-slate-800 dark:hover:bg-slate-800/50">
                            <span class="min-w-0 flex-1 truncate">{{ $o->plan->displayCategory() ? $o->plan->displayCategory().' — ' : '' }}{{ $o->plan->displayName() }}</span>
                            <span class="badge">{{ $o->stateLabel() }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    <x-form-dialog id="dlg-freeze" :label="__('تجميد')" :title="__('تجميد العضوية')" :action="route('gym.freeze', $m)" :submit="__('تجميد')" :hint="__('تتأخر نهاية العضوية بقدر أيام التجميد. وفك التجميد مبكرًا يعيد الأيام غير المستخدمة.')">
        <div><label class="label" for="fz-from">{{ __('من') }}</label><input id="fz-from" name="from" type="date" class="input" required min="{{ $today }}" max="{{ $m->ends_on->format('Y-m-d') }}"></div>
        <div><label class="label" for="fz-days">{{ __('الأيام') }}</label><input id="fz-days" name="days" type="number" min="1" max="365" class="input tabular-nums" required><p class="mt-1 text-xs text-slate-500">{{ __('المتاح: :n', ['n' => $m->freezeDaysLeft() ? \App\Models\GymPlan::countLabel($m->freezeDaysLeft(), 'day') : __('لا يوجد')]) }}</p></div>
        <div class="sm:col-span-2"><label class="label" for="fz-note">{{ __('ملاحظة') }}</label><input id="fz-note" name="note" class="input" maxlength="150" placeholder="{{ __('سفر، إصابة…') }}"></div>
        @can('settings')<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="override" value="0"><input type="checkbox" name="override" value="1"> {{ __('تجاوز رصيد التجميد (للإدارة)') }}</label>@endcan
    </x-form-dialog>

    <x-form-dialog id="dlg-comp" :label="__('أيام تعويض')" :title="__('أيام تعويض')" :action="route('gym.compensate', $m)" :submit="__('إضافة')" :hint="__('تُضاف إلى نهاية العضوية، مثل إغلاق النادي أو عطل في المرافق.')">
        <div><label class="label" for="cp-days">{{ __('الأيام') }}</label><input id="cp-days" name="days" type="number" min="1" max="365" class="input tabular-nums" required></div>
        <div><label class="label" for="cp-note">{{ __('السبب') }}</label><input id="cp-note" name="note" class="input" required maxlength="200"></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-cancel" :label="__('إلغاء')" :title="__('إلغاء العضوية')" :action="route('gym.cancel', $m)" :submit="__('إلغاء العضوية')" :hint="__('لا يُرد المبلغ تلقائيًا: لرده أنشئ مرتجعًا من فاتورة الاشتراك.')">
        <div class="sm:col-span-2"><label class="label" for="cn-reason">{{ __('السبب') }}</label><input id="cn-reason" name="reason" class="input" required maxlength="200"></div>
    </x-form-dialog>
</x-layouts.app>
