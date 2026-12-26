{{-- رأس صفحة المنتجات: المسار (part=nav) ورأس القسم (part=head). مع العمود الجانبي يظهر على الشاشات الكبيرة فوق التصفية بعرض الصفحة (طلب حسن 03/12)،
     وعلى الأصغر داخل عمود المنتجات كما كان (الرأس مثبت مع البحث على الجوال) --}}
@if ($part === 'nav')
<nav class="mb-3 hidden text-xs text-slate-500 sm:block" aria-label="{{ __('مسار التنقل') }}" data-crumbs><a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a> /@foreach ($trail->slice(0, $q ? null : -1) as $t) <a href="{{ \App\Support\StoreDomain::route('store.products', [$store->slug, 'c' => $t['cat']]) }}" class="hover:underline">{{ $t['name'] }}</a> /@endforeach <span>{{ $q ? __('نتائج البحث عن «:q»', ['q' => $q]) : $heading }}</span></nav>
@else
{{-- رأس صفحة القسم (TAS-2821): رجوع إلى القسم الأب أو الرئيسية، واسم القسم وعدد منتجاته --}}
<header class="mb-4 flex items-center gap-2" data-cat-head>
    <a href="{{ $back }}" class="icon-btn -ms-2 shrink-0" aria-label="{{ __('رجوع') }}" data-back><svg class="h-6 w-6 rtl:-scale-x-100" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5M11 6l-6 6 6 6"/></svg></a>
    <div class="min-w-0 flex-1">
        <h1 class="truncate text-xl font-bold sm:text-2xl">{{ $heading }}</h1>
        @if ($occasion)<script>sessionStorage.setItem('store.occ.' + @json($store->slug), @json($occasion['key']));</script>@endif
        <p class="text-sm text-slate-500 tabular-nums" data-total>{{ app()->isLocale('en') ? $page->total().' '.($page->total() === 1 ? 'item' : 'items') : $page->total().' منتج' }}@if ($q && $catName) · {{ __('نتائج «:q»', ['q' => $q]) }}@endif</p>
    </div>
</header>
@endif
