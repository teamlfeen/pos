{{-- خانات خزانة ذكية (TAS-3370): شبكة الخانات بمقاساتها وحالتها، وتعطيل الخانة المعطوبة أو إعادتها --}}
<x-layouts.app :title="$point->displayName()">
    <x-slot:actions>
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
</x-layouts.app>
