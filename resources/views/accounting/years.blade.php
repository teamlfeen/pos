@php use App\Support\Money; $owner = auth()->user()->isOwner(); $latest = $years->first(); @endphp
<x-layouts.app :title="__('السنوات المالية')" :subtitle="__('إقفال السنة يصفّر الإيرادات والمصروفات ويرحّل صافي الربح أو الخسارة للأرباح المحتجزة، ويقفل الدفاتر حتى نهايتها.')">
    @include('accounting._tabs')

    <div class="grid gap-4 lg:grid-cols-5">
        <div class="card lg:col-span-3">
            <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
                <div>
                    <h2 class="font-bold">{{ __('إقفال السنة') }} {{ $suggest['name'] }}</h2>
                    <p class="text-xs text-slate-500">{{ __('من') }} <bdi dir="ltr">{{ $suggest['start']->toDateString() }}</bdi> {{ __('حتى') }} <bdi dir="ltr">{{ $end->toDateString() }}</bdi>@unless ($yearOver) · {{ __('السنة لم تنتهِ بعد، والأرقام حتى اليوم') }}@endunless</p>
                </div>
                <form method="GET" class="flex items-end gap-2">
                    <div><label class="label !text-xs" for="yr-end">{{ __('نهاية السنة') }}</label><input id="yr-end" type="date" name="end" value="{{ $end->toDateString() }}" min="{{ $suggest['start']->toDateString() }}" max="{{ $today->toDateString() }}" class="input !w-40"></div>
                    <button class="btn btn-ghost">{{ __('معاينة') }}</button>
                </form>
            </div>

            <div class="mb-3 grid gap-3 sm:grid-cols-3">
                <x-stat :label="__('الإيرادات')" :value="$preview['revenue']" money />
                <x-stat :label="__('المصروفات والتكاليف')" :value="$preview['expenses']" money />
                <x-stat :label="$preview['net'] >= 0 ? __('صافي الربح') : __('صافي الخسارة')" :value="abs($preview['net'])" money :tone="$preview['net'] < 0 ? 'bad' : 'good'" :hint="__('يُرحّل إلى 3104 الأرباح المحتجزة')" />
            </div>

            <div class="overflow-x-auto">
                <table class="table !text-sm">
                    <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحساب') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th class="text-end">{{ __('قيد الإقفال') }}</th></tr></thead>
                    <tbody>
                    @forelse ($preview['accounts'] as $a)
                        <tr>
                            <td dir="ltr" class="text-start tabular-nums text-slate-500">{{ $a['code'] }}</td>
                            <td>{{ $a['name'] }}</td>
                            <td class="text-end">{{ Money::show($a['amount']) }}</td>
                            <td class="whitespace-nowrap text-end text-slate-500">{{ ($a['type'] === 'revenue') === ($a['amount'] >= 0) ? __('مدين') : __('دائن') }} {{ number_format(abs($a['amount']), 2) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-6 text-center text-slate-500">{{ __('لا توجد أرصدة إيرادات أو مصروفات في هذه الفترة.') }}</td></tr>
                    @endforelse
                    </tbody>
                    @if ($preview['accounts']->isNotEmpty())
                        <tfoot><tr class="border-t-2 border-slate-900 font-bold dark:border-white">
                            <td></td><td>{{ __('الأرباح المحتجزة') }}</td><td></td>
                            <td class="whitespace-nowrap text-end">{{ $preview['net'] >= 0 ? __('دائن') : __('مدين') }} {{ number_format(abs($preview['net']), 2) }}</td>
                        </tr></tfoot>
                    @endif
                </table>
            </div>

            @if ($owner)
                <form method="POST" action="{{ route('accounting.years.close') }}" class="mt-4 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-2 dark:border-slate-800" onsubmit="return confirm(@js(__('إقفال السنة المالية؟ ستُقفل الدفاتر حتى :date.', ['date' => $end->toDateString()])))">@csrf
                    <input type="hidden" name="end_date" value="{{ $end->toDateString() }}">
                    <div><label class="label" for="yr-name">{{ __('اسم السنة') }}</label><input id="yr-name" name="name" value="{{ old('name', $suggest['name']) }}" maxlength="60" class="input"></div>
                    <div><label class="label" for="yr-notes">{{ __('ملاحظات') }}</label><input id="yr-notes" name="notes" value="{{ old('notes') }}" maxlength="500" class="input" placeholder="{{ __('اختياري') }}"></div>
                    <label class="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" name="confirm" value="1" class="mt-1"> {{ __('راجعت ميزان المراجعة والجرد والضريبة لهذه السنة، وأريد إقفالها حتى') }} <bdi dir="ltr">{{ $end->toDateString() }}</bdi>.</label>
                    @error('end_date')<p class="text-sm text-rose-600 sm:col-span-2">{{ $message }}</p>@enderror
                    @error('confirm')<p class="text-sm text-rose-600 sm:col-span-2">{{ $message }}</p>@enderror
                    @error('name')<p class="text-sm text-rose-600 sm:col-span-2">{{ $message }}</p>@enderror
                    <div class="sm:col-span-2"><button class="btn btn-primary">{{ __('إقفال السنة المالية') }}</button></div>
                </form>
            @else
                <p class="mt-4 text-sm text-slate-500">{{ __('الإقفال من صلاحية المالك.') }}</p>
            @endif
        </div>

        <div class="card lg:col-span-2">
            <h2 class="mb-3 font-bold">{{ __('السنوات المقفلة') }}</h2>
            <div class="space-y-3">
                @forelse ($years as $y)
                    <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div class="font-semibold">{{ __('السنة') }} {{ $y->name }}</div>
                                <div class="text-xs text-slate-500"><bdi dir="ltr">{{ $y->start_date->toDateString() }}</bdi> ← <bdi dir="ltr">{{ $y->end_date->toDateString() }}</bdi></div>
                            </div>
                            <span class="badge">{{ __('مقفلة') }}</span>
                        </div>
                        <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                            <div><dt class="text-xs text-slate-500">{{ __('الإيرادات') }}</dt><dd class="font-semibold">{{ Money::show($y->revenue, false) }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ __('المصروفات') }}</dt><dd class="font-semibold">{{ Money::show($y->expenses, false) }}</dd></div>
                            <div><dt class="text-xs text-slate-500">{{ $y->net_profit >= 0 ? __('صافي الربح') : __('صافي الخسارة') }}</dt><dd class="font-bold">{{ Money::show(abs((float) $y->net_profit), false) }}</dd></div>
                        </dl>
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                            <span>@if ($y->entry)<a href="{{ route('accounting.entries.show', $y->entry) }}" class="font-medium text-slate-700 hover:underline dark:text-slate-300" dir="ltr">{{ $y->entry->number }}</a> · @endif{{ $y->closer?->name }} · {{ $y->closed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span>
                            @if ($owner && $latest && $latest->id === $y->id)
                                <form method="POST" action="{{ route('accounting.years.reopen', $y) }}" onsubmit="return confirm(@js(__('فتح السنة :name؟ سيُحذف قيد الإقفال ويعود تاريخ إقفال الدفاتر إلى ما كان عليه قبلها.', ['name' => $y->name])))">@csrf @method('DELETE')<button class="text-rose-600 hover:underline">{{ __('فتح السنة') }}</button></form>
                            @endif
                        </div>
                        @if ($y->notes)<p class="mt-1 text-xs text-slate-500">{{ $y->notes }}</p>@endif
                    </div>
                @empty
                    <p class="py-6 text-center text-sm text-slate-500">{{ __('لا توجد سنة مقفلة بعد.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
</x-layouts.app>
