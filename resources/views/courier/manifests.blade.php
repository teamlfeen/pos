{{-- كشوف التحميل (TAS-3370، المرحلة 3): كشف بين محطتين يُحمَّل بالمسح، ويُرسل، ويُستلم بالمسح في الوجهة --}}
@php $tz = config('app.display_timezone'); @endphp
<x-layouts.app :title="__('كشوف التحميل')">
    <x-slot:actions>
        @if ($points->count() > 1)
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-manifest", {from_point_id: @json($points->first()->id), to_point_id: @json($points->get(1)->id)})'>+ {{ __('كشف تحميل') }}</button>
        @endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="mb-3 flex flex-wrap items-center gap-2">
        <a href="{{ route('courier.manifests.index') }}" @class(['chip', 'chip-on' => ! $status])>{{ __('الكل') }} <span class="tab-count">{{ number_format($counts->sum()) }}</span></a>
        @foreach (\App\Models\Manifest::STATUSES as $k => $label)
            <a href="{{ route('courier.manifests.index', ['status' => $k]) }}" @class(['chip', 'chip-on' => $status === $k])>{{ __($label) }} <span class="tab-count">{{ number_format($counts->get($k, 0)) }}</span></a>
        @endforeach
    </div>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الكشف') }}</th><th>{{ __('من') }}</th><th>{{ __('إلى') }}</th><th>{{ __('الشحنات') }}</th><th>{{ __('المركبة والسائق') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($manifests as $m)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('courier.manifests.show', $m) }}" class="font-semibold tabular-nums hover:underline" dir="ltr">{{ $m->number }}</a>
                                <div class="text-xs text-slate-500"><span dir="ltr">{{ $m->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></div></td>
                            <td>{{ $m->from?->displayName() }}</td>
                            <td>{{ $m->to?->displayName() }}</td>
                            <td class="tabular-nums">{{ number_format($m->shipments_count) }}</td>
                            <td>{{ $m->vehicle ?: '—' }}@if ($m->driver_name)<div class="text-xs text-slate-500">{{ $m->driver_name }}</div>@endif</td>
                            <td class="whitespace-nowrap"><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $m->status === 'received'])>{{ $m->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ $status ? __('لا كشوف بهذه الحالة.') : __('لا كشوف بعد. افتح كشفًا من زر «+ كشف تحميل» ثم امسح القطع لتحميلها.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $manifests->links() }}</div>

    <x-form-dialog id="dlg-manifest" :label="__('كشف تحميل')" :action="route('courier.manifests.store')" :submit="__('فتح الكشف')">
        <div><label class="label" for="mf-from">{{ __('من محطة') }}</label>
            <select id="mf-from" name="from_point_id" class="input" required>@foreach ($points as $p)<option value="{{ $p->id }}">{{ $p->displayName() }} · {{ $p->typeLabel() }}</option>@endforeach</select></div>
        <div><label class="label" for="mf-to">{{ __('إلى محطة') }}</label>
            <select id="mf-to" name="to_point_id" class="input" required>@foreach ($points as $p)<option value="{{ $p->id }}">{{ $p->displayName() }} · {{ $p->typeLabel() }}</option>@endforeach</select></div>
        <div><label class="label" for="mf-vehicle">{{ __('رقم المركبة') }}</label><input id="mf-vehicle" name="vehicle" class="input" maxlength="40"></div>
        <div><label class="label" for="mf-driver">{{ __('السائق') }}</label><input id="mf-driver" name="driver_name" class="input" maxlength="120"></div>
        <div class="sm:col-span-2"><label class="label" for="mf-note">{{ __('ملاحظة') }}</label><input id="mf-note" name="note" class="input" maxlength="250"></div>
    </x-form-dialog>
</x-layouts.app>
