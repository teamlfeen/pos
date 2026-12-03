{{-- المبدّل بين لوحة الفروع ولوحة كل متجر إلكتروني (TAS-2885)، بالفترة نفسها، بجوار عنوان اللوحة (titleAside، طلب حسن #35) --}}
@if ($stores->isNotEmpty())
    @php $keep = array_filter(request()->only('range', 'from', 'to')); @endphp
    <nav class="flex min-w-0 max-w-full gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" aria-label="{{ __('عرض لوحة التحكم') }}" data-dash-switch>
        <a href="{{ route('dashboard', $keep) }}" @class(['flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => ! $active, 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => $active]) @if (! $active) aria-current="page" @endif>
            <x-icon name="receipt" class="!size-4" />{{ __('الفروع') }}
        </a>
        @foreach ($stores as $s)
            <a href="{{ route('dashboard', $keep + ['store' => $s->public_id]) }}" @class(['flex shrink-0 items-center gap-2 whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $active?->is($s), 'text-slate-500 hover:text-slate-900 dark:hover:text-white' => ! $active?->is($s)]) @if ($active?->is($s)) aria-current="page" @endif>
                <x-icon name="cart" class="!size-4" />{{ $stores->count() > 1 ? __('المتجر: :name', ['name' => $s->name]) : __('المتجر الإلكتروني') }}
            </a>
        @endforeach
    </nav>
@endif
