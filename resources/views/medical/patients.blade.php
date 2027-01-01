{{-- ملفات المرضى (TAS-2979): بحث بالاسم أو الجوال أو الهوية أو رقم الملف، وملف جديد من نافذة (?new=1 يفتحها) --}}
<x-layouts.app :title="__('ملفات المرضى')">
    <x-slot:actions>
        <a href="{{ route('medical.index') }}" class="btn btn-ghost">{{ __('الاستقبال والزيارات') }}</a>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-patient")'>+ {{ __('مريض') }}</button>
    </x-slot:actions>

    <div class="card">
        <div class="mb-3 flex flex-wrap items-center gap-2">
            <form method="GET" class="flex min-w-0 flex-1 basis-56 gap-2 sm:max-w-sm">
                <input name="q" value="{{ $q }}" class="input" type="search" placeholder="{{ __('الاسم أو الجوال أو الهوية أو رقم الملف') }}" aria-label="{{ __('بحث') }}">
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('رقم الملف') }}</th><th>{{ __('المريض') }}</th><th>{{ __('الجوال') }}</th><th>{{ __('رقم الهوية') }}</th><th>{{ __('العمر') }}</th></tr></thead>
                <tbody>
                @forelse ($patients as $p)
                    <tr class="cursor-pointer hover:bg-slate-50 dark:hover:bg-slate-800/50" onclick="if (!event.target.closest('a')) this.querySelector('a').click()">
                        <td dir="ltr" class="whitespace-nowrap text-start"><a href="{{ route('medical.patients.show', $p->id) }}" class="font-semibold hover:underline">{{ $p->patientProfile?->file_no }}</a></td>
                        <td>{{ $p->name }}@if ($p->patientProfile?->allergies)<span class="badge badge-bad ms-1">{{ __('حساسية') }}</span>@endif</td>
                        <td dir="ltr" class="whitespace-nowrap text-start">{{ $p->phone ?: '—' }}</td>
                        <td dir="ltr" class="whitespace-nowrap text-start tabular-nums">{{ $p->national_id ?: '—' }}</td>
                        <td class="whitespace-nowrap tabular-nums">{{ $p->birth_date ? __(':n سنة', ['n' => (int) $p->birth_date->diffInYears(now())]) : '—' }}</td>
                    </tr>
                @empty
                    <x-empty-row cols="5">{{ $q ? __('لا نتائج مطابقة.') : __('لا ملفات مرضى بعد.') }}</x-empty-row>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $patients->links() }}</div>
    </div>

    <x-form-dialog id="dlg-patient" :label="__('مريض')" :action="route('medical.patients.store')" :hint="__('يُنشأ للمريض رقم ملف، ويُضاف إلى العملاء.')" wide :tabs="true">
        @include('medical._patient-fields', ['px' => 'pt'])
    </x-form-dialog>

    @if (request('new') && ! $errors->any())<script>addEventListener('DOMContentLoaded', () => openForm('dlg-patient'))</script>@endif
</x-layouts.app>
