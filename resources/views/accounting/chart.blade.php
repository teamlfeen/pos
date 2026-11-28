@php
    use App\Models\LedgerAccount;
    use App\Support\Money;
    $visible = $q === '' ? $rows : $rows->filter(fn ($r) => str_contains($r['account']->code, $q) || str_contains(mb_strtolower($r['account']->name.' '.$r['account']->name_en), mb_strtolower($q)));
    $nextCode = function (LedgerAccount $g) use ($rows) {
        $kids = $rows->filter(fn ($r) => $r['account']->parent_id === $g->id)->map(fn ($r) => $r['account']->code);
        $len = strlen($g->code) >= 4 ? strlen($g->code) + 2 : 4;
        $max = $kids->filter(fn ($c) => strlen($c) === $len)->max();

        return $max ? (string) ((int) $max + 1) : $g->code.str_pad('1', $len - strlen($g->code), '0', STR_PAD_LEFT);
    };
@endphp
<x-layouts.app :title="__('دليل الحسابات')" :subtitle="__('شجرة الحسابات بأرصدتها الحالية. الحسابات المعلّمة «نظام» يُرحِّل عليها البرنامج تلقائيًا، والحسابات المالية (الصناديق والبنوك) تُضاف تلقائيًا.')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-account', {parent_id: '', is_group: false}); accLock(false)">{{ __('+ حساب جديد') }}</button></x-slot:actions>
    @include('accounting._tabs')

    <form method="GET" class="card mb-4 flex flex-wrap items-end gap-2 !p-3">
        @if (request('branch'))<input type="hidden" name="branch" value="{{ request('branch') }}">@endif
        <div class="min-w-48 flex-1"><label class="label !text-xs">{{ __('بحث بالرمز أو الاسم') }}</label><input name="q" value="{{ $q }}" class="input" placeholder="{{ __('مثال: 1102 أو البنوك') }}"></div>
        <button class="btn btn-primary">{{ __('بحث') }}</button>
        @if ($q !== '')<a href="{{ route('accounting.chart', request()->only('branch')) }}" class="btn btn-ghost">{{ __('مسح') }}</a>@endif
    </form>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
        @foreach (LedgerAccount::TYPES as $type => $label)
            @php $root = $rows->first(fn ($r) => $r['account']->type === $type && ! $r['account']->parent_id); @endphp
            <x-stat :label="__($label)" :value="$root ? Money::show($root['account']->natural(max(0, $root['closing']), max(0, -$root['closing'])), false) : '—'" :icon="['asset' => 'box', 'liability' => 'scale', 'equity' => 'bank', 'revenue' => 'trend', 'expense' => 'down'][$type]" />
        @endforeach
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>{{ __('الرمز') }}</th><th>{{ __('الحساب') }}</th><th>{{ __('النوع') }}</th><th class="text-end">{{ __('الرصيد') }}</th><th class="text-end">{{ __('القيود') }}</th><th></th></tr></thead>
            <tbody>
            @foreach ($visible as $r)
                @php $a = $r['account']; $balance = $a->natural(max(0, $r['closing']), max(0, -$r['closing'])); @endphp
                <tr @class(['bg-slate-50 font-semibold dark:bg-slate-800/40' => $a->is_group && $r['depth'] === 0, 'opacity-50' => ! $a->is_active])>
                    <td dir="ltr" class="whitespace-nowrap text-start tabular-nums">{{ $a->code }}</td>
                    <td style="padding-inline-start: {{ 0.75 + $r['depth'] * 1.25 }}rem">
                        <div class="flex flex-wrap items-center gap-2">
                            @if ($a->is_group)<svg class="size-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 7h6l2 2h10v10H3z"/></svg>@endif
                            <span @class(['font-semibold' => $a->is_group])>{{ $a->name }}</span>
                            @if ($a->system_key && ! $a->is_group)<span class="badge" title="{{ __('يرحّل عليه النظام تلقائيًا') }}">{{ __('نظام') }}</span>@endif
                            @if ($a->financial_account_id)<span class="badge" title="{{ __('مربوط بحساب مالي في الإعدادات') }}">{{ __('حساب مالي') }}</span>@endif
                            @unless ($a->is_active)<span class="badge">{{ __('موقوف') }}</span>@endunless
                        </div>
                        @if ($a->name_en)<div class="text-xs text-slate-400" dir="ltr" style="text-align:right">{{ $a->name_en }}</div>@endif
                    </td>
                    <td class="whitespace-nowrap text-sm text-slate-500">{{ __(LedgerAccount::TYPES[$a->type]) }}{{ $a->is_group ? ' · '.__('مجموعة') : '' }}</td>
                    <td class="text-end">{{ Money::show($balance) }}</td>
                    <td class="text-end tabular-nums text-slate-500">{{ $a->is_group ? '' : ($usage[$a->id] ?? 0) }}</td>
                    <td class="whitespace-nowrap text-sm">
                        <a href="{{ route('accounting.statement', ['account' => $a->id] + request()->only('branch')) }}" class="me-3 text-slate-600 hover:underline dark:text-slate-300">{{ __('كشف') }}</a>
                        <button type="button" class="act" title="{{ __('تعديل') }}" aria-label="{{ __('تعديل') }}" onclick='openForm("dlg-account", {{ json_encode(['parent_id' => $a->parent_id, 'code' => $a->code, 'name' => $a->name, 'name_en' => $a->name_en, 'description' => $a->description, 'is_active' => $a->is_active, 'is_group' => $a->is_group]) }}, "{{ route('accounting.accounts.update', $a) }}"); accLock({{ $a->system_key || $a->financial_account_id ? 'true' : 'false' }})'><x-icon name="edit" class="size-4" /></button>
                        @if ($a->is_group)<button type="button" class="text-slate-600 hover:underline dark:text-slate-300" onclick='openForm("dlg-account", {parent_id: {{ $a->id }}, code: {{ json_encode($nextCode($a)) }}, is_group: false}); accLock(false)'>{{ __('+ فرعي') }}</button>@endif
                    </td>
                </tr>
            @endforeach
            @if ($visible->isEmpty())<tr><td colspan="6" class="py-8 text-center text-slate-500">{{ __('لا يوجد حساب يطابق البحث.') }}</td></tr>@endif
            </tbody>
        </table>
    </div>

    <x-form-dialog id="dlg-account" :label="__('حساب')" :action="route('accounting.accounts.store')" wide>
        <div class="sm:col-span-2" data-acc-free><label class="label">{{ __('تحت المجموعة') }}</label>
            <select name="parent_id" class="input" required>
                <option value="">{{ __('اختر…') }}</option>
                @foreach ($groups as $g)<option value="{{ $g->id }}">{{ str_repeat('— ', max(0, strlen($g->code) - 1)) }}{{ $g->code }} {{ $g->name }}</option>@endforeach
            </select>
        </div>
        <div data-acc-free><label class="label">{{ __('رمز الحساب') }}</label><input name="code" class="input" dir="ltr" inputmode="numeric" maxlength="20" required placeholder="{{ __('مثال: 5212') }}"></div>
        <div data-acc-free class="flex items-end gap-4 pb-2">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_group" value="1"> {{ __('مجموعة (للتجميع فقط)') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('فعّال') }}</label>
        </div>
        <div><label class="label">{{ __('اسم الحساب') }}</label><input name="name" class="input" required maxlength="255"></div>
        <div><label class="label">{{ __('الاسم بالإنجليزية (اختياري)') }}</label><input name="name_en" class="input" dir="ltr" maxlength="255"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('وصف (اختياري)') }}</label><input name="description" class="input" maxlength="500"></div>
        <p id="accLockNote" class="hidden sm:col-span-2 text-xs text-slate-500">{{ __('حساب نظام: يمكنك تغيير الاسم والوصف فقط، أما الرمز والموقع فثابتان لأن الترحيل التلقائي يعتمد عليهما.') }}</p>
    </x-form-dialog>
    <script>
        function accLock(locked) {
            document.querySelectorAll('#dlg-account [data-acc-free]').forEach(el => {
                el.classList.toggle('hidden', locked);
                el.querySelectorAll('input,select').forEach(i => i.disabled = locked);
            });
            document.getElementById('accLockNote').classList.toggle('hidden', !locked);
        }
        @if ($errors->any()) addEventListener('DOMContentLoaded', () => document.getElementById('dlg-account').showModal()); @endif
    </script>
</x-layouts.app>
