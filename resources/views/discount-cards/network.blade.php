{{-- شبكة الشركاء (TAS-2984): البحث والفلترة بالفئة، وبطاقة لكل شريك (الفروع والمزايا والاستخدام والحالة)، ورابط الدليل العام --}}
<x-layouts.app :title="__('شبكة الشركاء')">
    <x-slot:actions>
        @if ($settings['public'])<a href="{{ route('discount.directory', $est->public_id) }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('الدليل العام') }}</a>@endif
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-partner", {is_active: 1, sort: 0})'>+ {{ __('شريك') }}</button>
    </x-slot:actions>
    @include('discount-cards._nav')

    @if ($categories->isEmpty())
        <div class="card mb-4 flex flex-wrap items-center gap-3">
            <p class="min-w-0 flex-1 text-sm">{{ __('أضف الفئات الجاهزة (المطاعم، والمتاجر، والطبية بفروعها، والسيارات، والترفيه، والسفر…) لتصنيف الشركاء في الدليل.') }}</p>
            <form method="POST" action="{{ route('discount-cards.network.categories.starter') }}">@csrf<button class="btn btn-primary">{{ __('إضافة الفئات الجاهزة') }}</button></form>
        </div>
    @endif

    <form method="GET" class="mb-3 flex flex-wrap items-center gap-2">
        <input type="search" name="q" value="{{ $q }}" class="input w-64 max-w-full" placeholder="{{ __('اسم الشريك') }}" aria-label="{{ __('بحث') }}">
        @if ($cat)<input type="hidden" name="category" value="{{ $cat }}">@endif
        <button class="btn btn-ghost">{{ __('بحث') }}</button>
    </form>
    @if ($categories->isNotEmpty())
        <div class="mb-4 flex flex-wrap gap-1.5">
            <a href="{{ route('discount-cards.network.index', array_filter(['q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => ! $cat])>{{ __('الكل') }} {{ $total }}</a>
            @foreach ($categories as $c)<a href="{{ route('discount-cards.network.index', array_filter(['category' => $c->public_id, 'q' => $q])) }}" data-ws="same" @class(['chip', 'chip-on' => $cat === $c->public_id])>{{ $c->name }}</a>@endforeach
        </div>
    @endif

    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($partners as $p)
            <a href="{{ route('discount-cards.network.show', $p) }}" @class(['card flex gap-3 transition hover:border-slate-400 dark:hover:border-slate-600', 'opacity-60' => ! $p->listed()])>
                @include('discount-public._logo', ['partner' => $p, 'size' => 'size-12'])
                <div class="min-w-0 flex-1">
                    <div class="flex items-start justify-between gap-2"><div class="min-w-0 font-bold">{{ $p->name }}</div>
                        @if (! $p->is_active)<span class="badge shrink-0">{{ __('موقوف') }}</span>@elseif (! $p->listed())<span class="badge shrink-0">{{ __('انتهى العقد') }}</span>@elseif ($p->is_featured)<span class="badge shrink-0">{{ __('مميز') }}</span>@endif</div>
                    <div class="text-xs text-slate-500">{{ collect([$p->category?->parent?->name, $p->category?->name])->filter()->implode(' · ') ?: __('بلا فئة') }}</div>
                    <div class="mt-1.5 flex flex-wrap gap-x-3 text-xs text-slate-500">
                        <span>{{ __('الفروع: :n', ['n' => $p->branches_count]) }}</span><span>{{ __('المزايا: :n', ['n' => $p->benefits_count]) }}</span><span>{{ __('الاستخدام: :n', ['n' => $p->uses_count]) }}</span>
                    </div>
                </div>
            </a>
        @empty
            <div class="card py-12 text-center md:col-span-2 xl:col-span-3">
                <div class="font-bold">{{ __('لا شركاء بعد') }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('أضف المحلات والعيادات والمطاعم المشاركة، ثم فروع كل منها على الخريطة ومزاياه لحاملي البطاقة.') }}</p>
            </div>
        @endforelse
    </div>
    <div class="mt-4">{{ $partners->links() }}</div>

    @include('discount-cards._partner-dialog', ['id' => 'dlg-partner', 'action' => route('discount-cards.network.store'), 'categories' => $categories])
</x-layouts.app>
