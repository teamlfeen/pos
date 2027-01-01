{{-- جولات المندوبين (TAS-3370، المرحلة 3): جولة لكل مندوب من محطة، بشحناتها وتحصيلها --}}
@php
    $tz = config('app.display_timezone');
    $money = fn ($v) => number_format((float) $v, 2);
@endphp
<x-layouts.app :title="__('جولات المندوبين')">
    <x-slot:actions>
        @if ($drivers->isNotEmpty() && $points->isNotEmpty())
            <button type="button" class="btn btn-primary" onclick='openForm("dlg-run", {driver_id: @json($drivers->first()->id), service_point_id: @json($points->first()->id)})'>+ {{ __('جولة') }}</button>
        @endif
    </x-slot:actions>
    @include('courier._nav')

    <div class="mb-3 flex flex-wrap items-center gap-2">
        <a href="{{ route('courier.runs.index') }}" @class(['chip', 'chip-on' => ! $status])>{{ __('الكل') }} <span class="tab-count">{{ number_format($counts->sum()) }}</span></a>
        @foreach (\App\Models\CourierRun::STATUSES as $k => $label)
            <a href="{{ route('courier.runs.index', ['status' => $k]) }}" @class(['chip', 'chip-on' => $status === $k])>{{ __($label) }} <span class="tab-count">{{ number_format($counts->get($k, 0)) }}</span></a>
        @endforeach
    </div>

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الجولة') }}</th><th>{{ __('المندوب') }}</th><th>{{ __('المحطة') }}</th><th>{{ __('الشحنات') }}</th><th>{{ __('التحصيل النقدي') }}</th><th>{{ __('الحالة') }}</th></tr></thead>
                <tbody>
                    @forelse ($runs as $r)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('courier.runs.show', $r) }}" class="font-semibold tabular-nums hover:underline" dir="ltr">{{ $r->number }}</a>
                                <div class="text-xs text-slate-500"><span dir="ltr">{{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></div></td>
                            <td>{{ $r->driver?->name }}</td>
                            <td>{{ $r->point?->displayName() }}</td>
                            <td class="tabular-nums">{{ number_format($r->shipments_count) }}</td>
                            <td class="whitespace-nowrap tabular-nums">{{ $money($r->cod_collected) }} {{ $cur }}
                                @if ($r->status === 'closed' && $r->shortage() != 0)<div class="text-xs font-semibold text-rose-600">{{ __('فرق :amount', ['amount' => $money($r->shortage())]) }}</div>@endif</td>
                            <td class="whitespace-nowrap"><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $r->status === 'out'])>{{ $r->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ $status ? __('لا جولات بهذه الحالة.') : __('لا جولات بعد. افتح جولة لمندوب من زر «+ جولة» ثم امسح شحناته.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-4">{{ $runs->links() }}</div>
    @if ($drivers->isEmpty())<p class="mt-3 text-sm text-slate-500">{{ __('لا مندوبين بعد: أضف موظفًا بدور له صلاحية التوصيل.') }}</p>@endif

    <x-form-dialog id="dlg-run" :label="__('جولة')" :action="route('courier.runs.store')" :submit="__('فتح الجولة')">
        <div><label class="label" for="rn-driver">{{ __('المندوب') }}</label>
            <select id="rn-driver" name="driver_id" class="input" required>@foreach ($drivers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></div>
        <div><label class="label" for="rn-point">{{ __('يخرج من') }}</label>
            <select id="rn-point" name="service_point_id" class="input" required>@foreach ($points as $p)<option value="{{ $p->id }}">{{ $p->displayName() }} · {{ $p->typeLabel() }}</option>@endforeach</select></div>
    </x-form-dialog>
</x-layouts.app>
