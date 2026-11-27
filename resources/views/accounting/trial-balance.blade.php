@php use App\Support\Money; $t = $totals; $ok = abs($t['debit'] - $t['credit']) < 0.01 && abs($t['closing_debit'] - $t['closing_credit']) < 0.01; @endphp
<x-layouts.app title="ميزان المراجعة" :subtitle="'الأرصدة الافتتاحية وحركة الفترة والأرصدة الختامية لكل حساب — '.$range->label()">
    <x-slot:actions>
        <a href="{{ request()->fullUrlWithQuery(['export' => 'xlsx']) }}" class="btn btn-ghost">تصدير Excel</a>
        <button type="button" onclick="print()" class="btn btn-ghost">طباعة</button>
    </x-slot:actions>
    @include('accounting._tabs')
    <x-filter-bar :range="$range" :keep="['branch' => request('branch')]">
        <div><label class="label !text-xs">المستوى</label><select name="level" class="input !w-40">
            @foreach ([1 => 'الرئيسية فقط', 2 => 'حتى المستوى 2', 3 => 'حتى المستوى 3', 9 => 'كل الحسابات'] as $v => $label)<option value="{{ $v }}" @selected($level == $v)>{{ $label }}</option>@endforeach
        </select></div>
        <label class="flex items-center gap-2 pb-2 text-sm"><input type="checkbox" name="zero" value="1" @checked(request('zero'))> إظهار الحسابات الصفرية</label>
        <label class="flex items-center gap-2 pb-2 text-sm" title="بدونها يظهر الميزان قبل الإقفال (أرصدة الإيرادات والمصروفات للسنة)"><input type="checkbox" name="closing" value="1" @checked(request('closing'))> يشمل قيود إقفال السنة</label>
    </x-filter-bar>

    <div @class(['card mb-4 !p-3 text-sm font-semibold', 'text-emerald-700 dark:text-emerald-400' => $ok, 'text-rose-600' => ! $ok])>{{ $ok ? 'الميزان متوازن ✓ — مجموع المدين = مجموع الدائن' : 'الميزان غير متوازن — راجع القيود' }}</div>

    <div class="card overflow-x-auto">
        <table class="table !text-sm">
            <thead>
                <tr><th rowspan="2">الرمز</th><th rowspan="2" class="min-w-56">الحساب</th><th colspan="2" class="text-center">الرصيد الافتتاحي</th><th colspan="2" class="text-center">حركة الفترة</th><th colspan="2" class="text-center">الرصيد الختامي</th></tr>
                <tr><th class="text-end">مدين</th><th class="text-end">دائن</th><th class="text-end">مدين</th><th class="text-end">دائن</th><th class="text-end">مدين</th><th class="text-end">دائن</th></tr>
            </thead>
            <tbody>
            @forelse ($rows as $r)
                @php $a = $r['account']; @endphp
                <tr @class(['font-semibold bg-slate-50 dark:bg-slate-800/40' => $a->is_group && $r['depth'] === 0, 'font-semibold' => $a->is_group])>
                    <td dir="ltr" class="text-start tabular-nums text-slate-500">{{ $a->code }}</td>
                    <td style="padding-inline-start: {{ 0.75 + $r['depth'] * 1.1 }}rem">@if ($a->is_group){{ $a->name }}@else<a class="hover:underline" href="{{ route('accounting.statement', ['account' => $a->id, 'from' => $range->from->toDateString(), 'to' => $range->to->toDateString()] + request()->only('branch')) }}">{{ $a->name }}</a>@endif</td>
                    <td class="text-end">{{ Money::show(max(0, $r['opening'])) }}</td>
                    <td class="text-end">{{ Money::show(max(0, -$r['opening'])) }}</td>
                    <td class="text-end">{{ Money::show($r['debit']) }}</td>
                    <td class="text-end">{{ Money::show($r['credit']) }}</td>
                    <td class="text-end">{{ Money::show(max(0, $r['closing'])) }}</td>
                    <td class="text-end">{{ Money::show(max(0, -$r['closing'])) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-8 text-center text-slate-500">لا توجد حركة في هذه الفترة.</td></tr>
            @endforelse
            </tbody>
            <tfoot><tr class="border-t-2 border-slate-900 font-bold dark:border-white">
                <td colspan="2">الإجمالي</td>
                <td class="text-end">{{ Money::show($t['opening_debit']) }}</td><td class="text-end">{{ Money::show($t['opening_credit']) }}</td>
                <td class="text-end">{{ Money::show($t['debit']) }}</td><td class="text-end">{{ Money::show($t['credit']) }}</td>
                <td class="text-end">{{ Money::show($t['closing_debit']) }}</td><td class="text-end">{{ Money::show($t['closing_credit']) }}</td>
            </tr></tfoot>
        </table>
    </div>
</x-layouts.app>
