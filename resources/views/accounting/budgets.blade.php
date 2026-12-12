@php
    use App\Models\Budget;
    use App\Support\Money;
    $fmt = fn ($v) => number_format((float) $v, 2);
    $pct = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').$v.'%';
@endphp
<x-layouts.app :title="__('الموازنات التقديرية')" :subtitle="__('خطة سنوية لكل قسم أو فرع شهرًا بشهر، ومقارنتها بالفعلي من القيود')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-budget')">{{ __('+ موازنة جديدة') }}</button>
    </x-slot:actions>
    @include('accounting._tabs')

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($list as $b)
            @php $net = $b->ytd['net'] ?? null; @endphp
            <div class="card flex flex-col gap-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('accounting.budgets.show', $b) }}" class="text-lg font-bold hover:underline">{{ $b->name }}</a>
                        <div class="text-xs text-slate-500">{{ __(Budget::SCOPES[$b->scope]) }} · {{ __('سنة') }} {{ $b->year }} · {{ $b->user?->name }}@if ($b->approver) · {{ __('اعتمدها') }} {{ $b->approver->name }}@endif</div>
                    </div>
                    <span class="{{ $b->statusBadge() }}">{{ __(Budget::STATUSES[$b->status]) }}</span>
                </div>
                @if ($net)
                    <div class="grid grid-cols-3 gap-3 text-sm">
                        <div><div class="text-xs text-slate-500">{{ __('صافي الربح المخطط') }} {{ $b->year === $year ? __('(حتى الآن)') : '' }}</div><div class="font-semibold tabular-nums">{{ Money::show($net['budget'], false) }}</div></div>
                        <div><div class="text-xs text-slate-500">{{ __('الفعلي') }}</div><div class="font-semibold tabular-nums">{{ Money::show($net['actual'], false) }}</div></div>
                        <div><div class="text-xs text-slate-500">{{ __('الانحراف') }}</div><div @class(['font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $net['favorable'] === true, 'text-rose-600 dark:text-rose-400' => $net['favorable'] === false])><bdi dir="ltr">{{ $pct($net['pct']) }}</bdi></div></div>
                    </div>
                    @php $inc = $b->ytd['income']; $cost = $b->ytd['cost']; @endphp
                    <div class="space-y-2 text-xs">
                        @foreach ([[$inc, 'تحقيق الإيرادات'], [$cost, 'استهلاك المصروفات']] as [$r, $l])
                            <div>
                                <div class="mb-1 flex justify-between text-slate-500"><span>{{ __($l) }}</span><bdi dir="ltr">{{ $r['used'] !== null ? $r['used'].'%' : '—' }}</bdi></div>
                                <div class="h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"><div class="h-full rounded-full bg-slate-900 dark:bg-white" style="width: {{ min(100, max(0, $r['used'] ?? 0)) }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-sm text-slate-500">{{ __('سنة قادمة — إجمالي البنود') }} {{ $fmt($b->annual) }}.</p>
                @endif
                <div class="mt-auto flex flex-wrap gap-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <a href="{{ route('accounting.budgets.show', $b) }}" class="btn btn-ghost !py-1.5">{{ __('المقارنة بالفعلي') }}</a>
                    <a href="{{ route('accounting.budgets.edit', $b) }}" class="btn btn-ghost !py-1.5">{{ $b->isApproved() ? __('عرض البنود') : __('تعديل البنود') }}</a>
                    @unless ($b->isApproved())
                        <form method="POST" action="{{ route('accounting.budgets.destroy', $b) }}" class="ms-auto" onsubmit="return confirm(@js(__('حذف :name؟', ['name' => $b->name])))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 text-rose-600">{{ __('حذف') }}</button></form>
                    @endunless
                </div>
            </div>
        @empty
            <div class="card py-12 text-center lg:col-span-2">
                <p class="mb-1 font-semibold">{{ __('لا توجد موازنات بعد') }}</p>
                <p class="mb-4 text-sm text-slate-500">{{ __('أنشئ موازنة للأقسام أو للفروع، واملأها من الفعلي (السنة السابقة أو متوسط آخر 3 أشهر) مع نسبة نمو، ثم عدّل كل مركز.') }}</p>
                <button type="button" class="btn btn-primary" onclick="openForm('dlg-budget')">{{ __('+ موازنة جديدة') }}</button>
            </div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-budget" :label="__('موازنة')" :action="route('accounting.budgets.store')">
        <div><label class="label" for="bg-year">{{ __('السنة') }}</label><input id="bg-year" name="year" type="number" min="2020" max="2100" value="{{ $year }}" class="input" dir="ltr" required></div>
        <div><label class="label" for="bg-scope">{{ __('مراكز التكلفة') }}</label><select required id="bg-scope" name="scope" class="input">@foreach (Budget::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="bg-name">{{ __('الاسم') }}</label><input id="bg-name" name="name" maxlength="120" class="input" placeholder="{{ __('مثلًا: موازنة الأقسام :year', ['year' => $year]) }}"></div>
        <div><label class="label" for="bg-method">{{ __('التعبئة المبدئية') }}</label><select required id="bg-method" name="method" class="input">@foreach (Budget::METHODS as $k => $l)<option value="{{ $k }}" @selected($k === 'average')>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="bg-growth">{{ __('نسبة النمو %') }}</label><input id="bg-growth" name="growth" type="number" step="0.5" min="-90" max="500" value="10" class="input" dir="ltr"></div>
        <div><label class="label" for="bg-control">{{ __('رقابة المصروفات') }}</label><select id="bg-control" name="control" class="input">@foreach (App\Accounting\Budgets::CONTROLS as $k => $l)<option value="{{ $k }}" @selected($k === 'warn')>{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="bg-tol">{{ __('نسبة السماح فوق الموازنة %') }}</label><input id="bg-tol" name="tolerance_pct" type="number" step="0.5" min="0" max="100" value="0" class="input" dir="ltr"></div>
        <div class="sm:col-span-2"><label class="label" for="bg-notes">{{ __('ملاحظات') }}</label><input id="bg-notes" name="notes" maxlength="255" class="input" placeholder="{{ __('اختياري') }}"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('النمو يُطبّق على الإيرادات والمصروفات معًا؛ وبعد الإنشاء يمكنك تعديل أي خلية أو توزيع مبلغ سنوي على الأشهر.') }}</p>
    </x-form-dialog>
</x-layouts.app>
