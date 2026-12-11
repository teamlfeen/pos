{{-- خانات خزانة ذكية (TAS-3370): شبكة الخانات بمقاساتها وحالتها، وتعطيل الخانة المعطوبة أو إعادتها. والمرحلة 5: الإيداع برقم البوليصة،
     والشحنات في الخانات بمدة حفظها، والفتح اليدوي بسبب، وسحب المنتهية، وتوكن جهاز الخزانة، وسجل الخزانة --}}
@php
    $tz = config('app.display_timezone');
    $held = $compartments->flatten()->filter(fn ($c) => $c->shipment)->sortBy('code', SORT_NATURAL);
@endphp
<x-layouts.app :title="$point->displayName()">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-deposit')">{{ __('إيداع شحنة') }}</button>
        <form method="POST" action="{{ route('courier.network.device', $point) }}" onsubmit="return confirm(@js(__('يُبطل التوكن السابق، فيتوقف الجهاز المربوط به حتى تُدخل التوكن الجديد. متابعة؟')))">@csrf
            <button class="btn btn-ghost">{{ __('توكن جهاز الخزانة') }}</button>
        </form>
        <a href="{{ route('courier.network.index', ['type' => 'locker']) }}" class="btn btn-ghost">{{ __('الشبكة') }}</a>
    </x-slot:actions>
    @include('courier._nav')

    <div class="card mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
        <span class="font-semibold text-slate-900 dark:text-white">{{ $point->displayName() }} <span dir="ltr" class="text-xs font-normal">{{ $point->code }}</span></span>
        <span>{{ collect([$point->city, $point->district])->filter()->join('، ') }}</span>
        @if ($point->national_address)<span dir="ltr">{{ $point->national_address }}</span>@endif
        @foreach (\App\Models\LockerCompartment::STATUSES as $k => $label)
            <span><span @class(['inline-block size-2.5 rounded-full align-middle', 'border border-slate-400' => $k === 'free', 'bg-slate-400' => $k === 'reserved', 'bg-slate-900 dark:bg-white' => $k === 'occupied', 'border border-dashed border-slate-400' => $k === 'disabled'])></span>
                {{ __($label) }}: {{ $compartments->flatten()->where('status', $k)->count() }}</span>
        @endforeach
    </div>

    @if (session('device_token'))
        <div class="card mb-4 space-y-1 text-sm">
            <div class="font-bold">{{ __('توكن جهاز الخزانة') }}</div>
            <div class="text-slate-500">{{ __('أدخله في جهاز الخزانة (Authorization: Bearer). لن يظهر مرة أخرى.') }}</div>
            <code class="block select-all break-all rounded-lg border border-slate-200 p-2 dark:border-slate-700" dir="ltr">{{ session('device_token') }}</code>
        </div>
    @endif

    @forelse ($compartments as $size => $list)
        <div class="card mb-4">
            <div class="mb-3 font-bold">{{ __(\App\Models\LockerCompartment::SIZES[$size][0]) }} <span class="text-xs font-normal text-slate-500" dir="ltr">{{ $size }} · {{ implode('×', \App\Models\LockerCompartment::SIZES[$size][1]) }} cm</span></div>
            <div class="grid grid-cols-4 gap-2 sm:grid-cols-8 lg:grid-cols-12">
                @foreach ($list as $c)
                    <form method="POST" action="{{ route('courier.network.compartments.update', [$point, $c]) }}">@csrf @method('PUT')
                        <input type="hidden" name="status" value="{{ $c->status === 'disabled' ? 'free' : 'disabled' }}">
                        <button @disabled(! in_array($c->status, ['free', 'disabled'], true)) title="{{ __(\App\Models\LockerCompartment::STATUSES[$c->status]) }}{{ in_array($c->status, ['free', 'disabled'], true) ? ' — '.($c->status === 'disabled' ? __('اضغط لإعادتها') : __('اضغط لتعطيلها')) : '' }}"
                            @class(['w-full rounded-lg border px-1 py-2 text-center text-xs font-semibold tabular-nums', 'border-slate-300 dark:border-slate-600' => $c->status === 'free',
                                'border-slate-400 bg-slate-200 dark:bg-slate-700' => $c->status === 'reserved', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $c->status === 'occupied',
                                'border-dashed border-slate-400 text-slate-400 line-through' => $c->status === 'disabled'])
                            dir="ltr">{{ $c->code }}@if ($c->is_cold)<svg class="ms-0.5 inline size-3 align-[-2px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" role="img" aria-label="{{ __('مبرّدة') }}"><path d="M12 2v20M4 7l16 10M4 17L20 7M9 4l3 2 3-2M9 20l3-2 3 2"/></svg>@endif</button>
                    </form>
                @endforeach
            </div>
        </div>
    @empty
        <p class="card text-center text-sm text-slate-500">{{ __('لا خانات بعد. حدد عددها من «تعديل» في الشبكة.') }}</p>
    @endforelse

    <div class="card mb-4 !p-0">
        <div class="px-4 pt-4 font-bold">{{ __('الشحنات في الخانات') }} <span class="text-xs font-normal text-slate-500">{{ __('مدة الحفظ :n أيام', ['n' => $point->hold_days]) }}</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('الخانة') }}</th><th>{{ __('الشحنة') }}</th><th>{{ __('اسم المستلم') }}</th><th>{{ __('تُحفظ حتى') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($held as $c)
                        <tr>
                            <td class="font-semibold tabular-nums" dir="ltr">{{ $c->code }}</td>
                            <td><a href="{{ route('courier.shipments.show', $c->shipment) }}" class="tabular-nums hover:underline" dir="ltr">{{ $c->shipment->number }}</a></td>
                            <td>{{ $c->shipment->receiver_name }}</td>
                            <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $c->shipment->hold_until?->timezone($tz)->format('Y-m-d H:i') }}</td>
                            <td><span @class(['badge', '!bg-slate-900 !text-white dark:!bg-white dark:!text-slate-900' => $c->shipment->status === 'returning'])>{{ $c->shipment->status === 'returning' ? __('للسحب') : $c->shipment->statusLabel() }}</span></td>
                            <td class="whitespace-nowrap text-end">
                                @if ($c->shipment->status === 'returning')
                                    <form method="POST" action="{{ route('courier.network.compartments.collect', [$point, $c]) }}" class="inline">@csrf<button class="btn btn-ghost !px-3 !py-1.5">{{ __('سحب') }}</button></form>
                                @endif
                                <button type="button" class="btn btn-ghost !px-3 !py-1.5" onclick='openForm("dlg-open", null, @json(route("courier.network.compartments.open", [$point, $c])), "POST")'>{{ __('فتح') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">{{ __('لا شحنات في الخزانة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($events->isNotEmpty())
        <div class="card !p-0">
            <div class="px-4 pt-4 font-bold">{{ __('سجل الخزانة') }}</div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الوقت') }}</th><th>{{ __('الحدث') }}</th><th>{{ __('الخانة') }}</th><th>{{ __('الشحنة') }}</th><th>{{ __('المنفّذ') }}</th></tr></thead>
                    <tbody>
                        @foreach ($events as $e)
                            <tr>
                                <td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $e->created_at->timezone($tz)->format('Y-m-d H:i') }}</td>
                                <td>{{ __(\App\Models\LockerEvent::KINDS[$e->kind] ?? $e->kind) }}@if ($e->note)<div class="text-xs text-slate-500">{{ $e->note }}</div>@endif</td>
                                <td class="tabular-nums" dir="ltr">{{ $e->compartment?->code ?? '—' }}</td>
                                <td class="tabular-nums" dir="ltr">{{ $e->shipment?->number ?? '—' }}</td>
                                <td>{{ $e->user?->name ?? ($e->actor === 'customer' ? __('مستلم الشحنة') : __('جهاز الخزانة')) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <x-form-dialog id="dlg-deposit" :label="__('إيداع شحنة')" :title="__('إيداع شحنة في الخزانة')" :action="route('courier.network.deposit', $point)" :submit="__('إيداع')">
        <div class="sm:col-span-2"><label class="label" for="dp-code">{{ __('رقم البوليصة أو باركود القطعة') }}</label>
            <input id="dp-code" name="code" class="input tabular-nums" dir="ltr" required maxlength="40" autocomplete="off" autofocus>
            <p class="mt-1 text-xs text-slate-500">{{ __('تُختار أصغر خانة فارغة تتسع للشحنة، ويصل المستلمَ رمز الفتح.') }}</p></div>
    </x-form-dialog>
    <x-form-dialog id="dlg-open" :label="__('فتح الخانة')" :title="__('فتح الخانة يدويًا')" :action="route('courier.network.deposit', $point)" :submit="__('فتح')">
        <div class="sm:col-span-2"><label class="label" for="op-reason">{{ __('السبب') }}</label>
            <input id="op-reason" name="reason" class="input" required maxlength="250"></div>
    </x-form-dialog>
</x-layouts.app>
