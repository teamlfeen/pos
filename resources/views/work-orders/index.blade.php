{{-- أوامر الشغل: تابات بالحالة (المفتوحة افتراضيًا)، وبحث بالرقم أو الجهاز أو العميل، وأمر جديد من نافذة --}}
@php $st = \App\Models\WorkOrder::STATUSES; $open = (int) collect($counts)->except(['delivered', 'cancelled'])->sum(); @endphp
<x-layouts.app :title="__('أوامر الشغل')">
    <x-slot:actions>@can('settings')<button type="button" class="btn btn-ghost" onclick='openForm("dlg-terms", {terms: @json(implode("\n", \App\Models\WorkOrder::terms(auth()->user()->establishment)))}, "{{ route('work-orders.terms') }}")'>{{ __('شروط المركز') }}</button>@endcan<button type="button" class="btn btn-primary" onclick="openForm('dlg-wo')">+ {{ __('أمر شغل') }}</button></x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <x-stat :label="__('جديد')" :value="(int) ($counts['new'] ?? 0)" :tone="($counts['new'] ?? 0) ? 'warn' : null" />
        <x-stat :label="__('قيد العمل')" :value="(int) ($counts['in_progress'] ?? 0)" />
        <x-stat :label="__('جاهز للتسليم')" :value="(int) ($counts['ready'] ?? 0)" :tone="($counts['ready'] ?? 0) ? 'good' : null" />
        <x-stat :label="__('مُسلَّم')" :value="(int) ($counts['delivered'] ?? 0)" />
    </div>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <div class="flex flex-wrap gap-1.5">
                @foreach (['open' => __('المفتوحة').' '.$open, 'all' => __('الكل')] + collect($st)->map(fn ($l) => __($l))->all() as $k => $l)
                    <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" data-ws="same" @class(['chip', 'chip-on' => $status === $k])>{{ $l }}</a>
                @endforeach
            </div>
            <form method="GET" class="ms-auto flex min-w-0 flex-1 basis-64 gap-2 sm:max-w-sm">
                <input type="hidden" name="status" value="{{ $status }}">
                <input name="q" value="{{ request('q') }}" class="input" type="search" placeholder="{{ __('رقم الأمر أو الجهاز أو العميل أو الجوال') }}" aria-label="{{ __('بحث') }}">
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الرقم') }}</th><th>{{ __('العميل') }}</th><th>{{ __('الجهاز / المركبة') }}</th><th>{{ __('الفني') }}</th><th>{{ __('الموعد') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                @forelse ($orders as $o)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('work-orders.show', $o) }}" class="font-semibold hover:underline">{{ $o->number }}</a><div class="text-xs text-slate-500">{{ $o->created_at->timezone(config('app.display_timezone'))->format('m-d H:i') }}</div></td>
                        <td>{{ $o->customerLabel() }}@if ($o->phone())<div class="text-xs text-slate-500" dir="ltr">{{ $o->phone() }}</div>@endif</td>
                        <td>{{ $o->item }}@if ($o->identifier)<div class="text-xs text-slate-500" dir="auto">{{ $o->identifier }}</div>@endif</td>
                        <td>{{ $o->technician?->name ?? '—' }}</td>
                        <td class="whitespace-nowrap">@if ($o->promised_on)<span @class(['text-rose-600 font-semibold' => $o->isOpen() && $o->promised_on->isPast() && ! $o->promised_on->isToday()])>{{ $o->promised_on->format('Y-m-d') }}</span>@else — @endif</td>
                        <td><span @class(['badge whitespace-nowrap', 'badge-warn' => $o->status === 'new', 'badge-good' => $o->status === 'ready', 'badge-bad' => $o->status === 'cancelled'])>{{ __($st[$o->status]) }}</span>
                            @if ($o->invoiceRequest?->status === 'accepted')<div class="text-xs text-emerald-700 dark:text-emerald-400">{{ __('مفوتر') }}</div>@elseif ($o->invoiceRequest?->status === 'pending')<div class="text-xs text-slate-500">{{ __('بانتظار الصندوق') }}</div>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-slate-500">{{ __('لا توجد أوامر شغل.') }} <button type="button" class="font-semibold underline" onclick="openForm('dlg-wo')">{{ __('أنشئ أول أمر') }}</button></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </div>

    <x-form-dialog id="dlg-wo" :label="__('أمر شغل')" :action="route('work-orders.store')" :hint="__('استلام جهاز أو مركبة للصيانة. التقرير والصور والقطع تُضاف من صفحة الأمر.')" wide :tabs="true">
        <div class="fd-sec">{{ __('العميل') }}</div>
        @if ($branches->count() > 1)
            <div class="sm:col-span-2"><label class="label" for="wo-branch">{{ __('الفرع') }}</label><select id="wo-branch" name="branch_id" class="input">@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        @else
            <input type="hidden" name="branch_id" value="{{ $branches->first()?->id }}">
        @endif
        <div class="sm:col-span-2"><label class="label" for="wo-party">{{ __('العميل') }}</label>
            <select id="wo-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('عميل غير مسجل (اكتب اسمه وجواله)') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}">{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
        <div data-wo-walkin><label class="label" for="wo-cname">{{ __('اسم العميل') }}</label><input id="wo-cname" name="customer_name" class="input" maxlength="120"></div>
        <div data-wo-walkin><label class="label" for="wo-cphone">{{ __('جوال العميل') }}</label><input id="wo-cphone" name="customer_phone" class="input" dir="ltr" inputmode="tel" placeholder="05xxxxxxxx"></div>
        <div class="fd-sec">{{ __('الجهاز والعطل') }}</div>
        <div><label class="label" for="wo-item">{{ __('الجهاز / المركبة') }}</label><input id="wo-item" name="item" class="input" required maxlength="150" placeholder="{{ __('مثال: آيفون 13، تويوتا كامري 2020') }}"></div>
        <div><label class="label" for="wo-id">{{ __('الرقم التسلسلي / اللوحة') }}</label><input id="wo-id" name="identifier" class="input" dir="auto" maxlength="60"></div>
        <div><label class="label" for="wo-type">{{ __('نوع العمل') }}</label><select id="wo-type" name="tasks[0][type]" class="input">@foreach (\App\Models\WorkOrder::TASK_TYPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div class="max-sm:hidden"></div>
        <div class="sm:col-span-2"><label class="label" for="wo-problem">{{ __('العطل كما وصفه العميل') }}</label><textarea id="wo-problem" name="problem" rows="3" class="input" required maxlength="2000"></textarea></div>
        <div><label class="label" for="wo-tech">{{ __('الفني') }}</label><select id="wo-tech" name="technician_id" class="input"><option value="">{{ __('— لاحقًا —') }}</option>@foreach ($technicians as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select></div>
        <div><label class="label" for="wo-date">{{ __('موعد التسليم المتوقع') }}</label><input id="wo-date" name="promised_on" type="date" class="input" min="{{ now(config('app.display_timezone'))->toDateString() }}"></div>
        <div><label class="label" for="wo-est">{{ __('التكلفة التقديرية') }}</label><input id="wo-est" name="estimate" type="number" min="0" step="0.01" class="input tabular-nums" dir="ltr"></div>
        <div><label class="label" for="wo-notes">{{ __('ملاحظات الاستلام') }}</label><input id="wo-notes" name="notes" class="input" maxlength="2000" placeholder="{{ __('ملحقات، خدوش، رمز القفل…') }}"></div>
    </x-form-dialog>
    @can('settings')
        <x-form-dialog id="dlg-terms" :label="__('شروط المركز')" :action="route('work-orders.terms')" :hint="__('تُطبع في ورقة موافقة العميل. كل سطر بند.')" wide>
            <div class="sm:col-span-2"><textarea name="terms" rows="8" class="input" maxlength="5000"></textarea></div>
        </x-form-dialog>
    @endcan
    <script>
        (() => {
            const p = document.getElementById('wo-party'), sync = () => document.querySelectorAll('[data-wo-walkin]').forEach((d) => d.hidden = !!p.value);
            p.addEventListener('change', sync); sync();
            @if ($errors->any()) addEventListener('DOMContentLoaded', () => document.getElementById('dlg-wo').showModal()); @endif
        })();
    </script>
</x-layouts.app>
