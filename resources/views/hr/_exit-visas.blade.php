@php use App\Models\EmployeeExitVisa; $visas = $e->exitVisas->sortByDesc('id')->values(); $tzToday = now(config('app.display_timezone'))->toDateString(); @endphp
{{-- سجل تأشيرات الخروج والعودة في ملف الموظف (القائمة أولًا، والنوافذ في hr._exit-visa-dialogs) --}}
<div class="mt-6">
    <div class="mb-2 flex items-center justify-between gap-2">
        <h3 class="font-bold">{{ __('تأشيرة الخروج والعودة') }}</h3>
        @can('hr-employees-manage')@if (! $e->openExitVisa())<button type="button" class="btn btn-ghost !px-2 !py-1 text-sm" onclick="openForm('dlg-visa', {type: 'single'})">{{ __('+ تأشيرة') }}</button>@endif @endcan
    </div>
    @forelse ($visas->take(5) as $v)
        @php $state = $v->state(); $open = in_array($state, ['issued', 'out', 'overdue'], true); @endphp
        <div @class(['mb-2 rounded-xl border p-3 text-sm', 'border-rose-200 bg-rose-50/60 dark:border-rose-900 dark:bg-rose-950/30' => $state === 'overdue',
            'border-amber-200 bg-amber-50/60 dark:border-amber-900 dark:bg-amber-950/30' => $state === 'out', 'border-slate-200 dark:border-slate-800' => ! in_array($state, ['out', 'overdue'], true)])>
            <div class="flex items-start justify-between gap-2">
                <span class="font-semibold">{{ __('تأشيرة :type', ['type' => $v->typeLabel()]) }} @if ($v->number)<span class="text-xs font-normal text-slate-500" dir="ltr">{{ $v->number }}</span>@endif</span>
                <span class="badge shrink-0 {{ $v->stateBadge() }}">{{ $v->stateLabel() }}</span>
            </div>
            <dl class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                <dt class="text-slate-500">{{ __('الإصدار') }}</dt><dd class="tabular-nums" dir="ltr">{{ $v->issued_on?->format('Y-m-d') ?? '—' }}</dd>
                <dt class="text-slate-500">{{ __('الخروج') }}</dt><dd class="tabular-nums" dir="ltr">{{ $v->departs_on?->format('Y-m-d') ?? '—' }}</dd>
                <dt class="text-slate-500">{{ __('المدة') }}</dt><dd>{{ __(':count يوم', ['count' => $v->duration_days]) }}</dd>
                <dt class="text-slate-500">{{ __('العودة المتوقعة') }}</dt><dd><span class="tabular-nums" dir="ltr">{{ $v->return_by?->format('Y-m-d') ?? '—' }}</span>@if ($open && $v->daysLeft() !== null && $state !== 'issued') <span class="text-xs text-slate-500">{{ $v->daysLeft() < 0 ? __('منذ :count يوم', ['count' => abs($v->daysLeft())]) : __('بعد :count يوم', ['count' => $v->daysLeft()]) }}</span>@endif</dd>
                @if ($v->returned_on)<dt class="text-slate-500">{{ __('عاد في') }}</dt><dd class="tabular-nums" dir="ltr">{{ $v->returned_on->format('Y-m-d') }}</dd>@endif
                @if ($v->notes)<dt class="text-slate-500">{{ __('ملاحظات') }}</dt><dd>{{ $v->notes }}</dd>@endif
            </dl>
            @can('hr-employees-manage')
            @if ($open)
                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 dark:border-slate-800">
                    <button type="button" class="btn btn-ghost !px-2 !py-1 text-xs" onclick='openForm("dlg-visa", {{ json_encode(['type' => $v->type, 'number' => $v->number, 'issued_on' => $v->issued_on?->toDateString(), 'departs_on' => $v->departs_on?->toDateString(), 'duration_days' => $v->duration_days, 'notes' => $v->notes]) }}, "{{ route('hr.exit-visas.update', $v) }}")'>{{ __('تعديل') }}</button>
                    @if ($state === 'issued')
                        <form method="POST" action="{{ route('hr.exit-visas.action', [$v, 'cancel']) }}" onsubmit="return confirm(@js(__('إلغاء هذه التأشيرة؟')))">@csrf<button class="btn btn-ghost !px-2 !py-1 text-xs">{{ __('إلغاء التأشيرة') }}</button></form>
                    @else
                        <form method="POST" action="{{ route('hr.exit-visas.action', [$v, 'return']) }}" class="ms-auto flex items-center gap-1.5">@csrf
                            <input type="date" name="returned_on" value="{{ $tzToday }}" max="{{ $tzToday }}" class="input !h-8 !w-36 !py-0 text-xs" aria-label="{{ __('تاريخ العودة') }}" required>
                            <button class="btn btn-primary !px-2 !py-1 text-xs">{{ __('تسجيل العودة') }}</button>
                        </form>
                    @endif
                </div>
            @endif
            @endcan
        </div>
    @empty
        <p class="text-sm text-slate-500">{{ __('لا توجد تأشيرات مسجلة.') }}</p>
    @endforelse
</div>
