{{-- تبويبات المحاسبة + فلتر الفرع (يحافظ على باقي الفلاتر) --}}
@php
    $tabs = [
        'accounting.home' => 'نظرة عامة', 'accounting.journal' => 'دفتر اليومية', 'accounting.chart' => 'دليل الحسابات',
        'accounting.statement' => 'كشف حساب', 'accounting.trial-balance' => 'ميزان المراجعة', 'accounting.income' => 'قائمة الدخل', 'accounting.balance-sheet' => 'الميزانية', 'accounting.cost-centers' => 'مراكز التكلفة', 'accounting.branch-profit' => 'ربح الفروع', 'accounting.budgets' => 'الموازنات', 'accounting.assets' => 'الأصول الثابتة', 'accounting.prepaids' => 'المصروفات المقدمة', 'accounting.vat' => 'الضريبة', 'accounting.years' => 'إقفال السنة',
    ];
    if (\App\Http\Controllers\LfeenPointsStatementController::visible((int) auth()->user()->establishment_id)) {
        $tabs['accounting.lfeen-points'] = 'نقاط لفين';
    }
    $keep = request()->only(['branch', 'from', 'to']);
@endphp
<div class="print:hidden mb-4 flex flex-wrap items-center justify-between gap-2">
    <nav class="flex max-w-full gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
        @foreach ($tabs as $route => $label)
            <a href="{{ route($route, $keep) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1.5', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => request()->routeIs($route, $route.'.*'), 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => ! request()->routeIs($route, $route.'.*')])>{{ __($label) }}</a>
        @endforeach
    </nav>
    @if (($branches ?? collect())->count() > 1)
        <form method="GET" class="flex items-center gap-2">
            @foreach (request()->except(['branch', 'page']) as $k => $v)@if (is_string($v) && $v !== '')<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
            <label class="text-xs text-slate-500" for="acc-branch">{{ __('الفرع') }}</label>
            <select id="acc-branch" name="branch" class="input !w-44 !py-1.5" onchange="this.form.submit()">
                <option value="">{{ __('كل الفروع (المنشأة)') }}</option>
                @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(request('branch') == $b->id)>{{ $b->name }}</option>@endforeach
            </select>
        </form>
    @endif
</div>
