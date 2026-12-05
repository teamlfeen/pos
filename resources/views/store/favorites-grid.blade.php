{{-- شبكة المفضلة: في حساب العميل وللزائر --}}
    <div class="card py-12 text-center {{ $tiles->isEmpty() ? '' : 'hidden' }}" data-fav-empty>
        <svg class="mx-auto h-10 w-10 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M12 20s-7-4.4-9.2-8.6C1.2 8.3 3 4.5 6.6 4.5c2.1 0 3.5 1.2 5.4 3.2 1.9-2 3.3-3.2 5.4-3.2 3.6 0 5.4 3.8 3.8 6.9C19 15.6 12 20 12 20z"/></svg>
        <div class="mt-3 text-lg font-bold">{{ __('لا توجد منتجات في المفضلة') }}</div>
        <p class="mt-1 text-sm text-slate-500">{{ __('اضغط القلب على أي منتج لتجده هنا.') }}</p>
        <a href="{{ \App\Support\StoreDomain::route('store.products', $store->slug) }}" class="btn btn-primary mt-5">{{ __('تسوّق الآن') }}</a>
    </div>

    <div class="grid gap-3 {{ \App\Models\OnlineStore::gridClass($grid, (bool) $customer) }}" @if ($gs = \App\Models\OnlineStore::gridStyle($grid)) style="{{ $gs }}" @endif data-fav-grid>
        @foreach ($tiles as $t)
            <div class="relative flex flex-col gap-2" data-fav-item="{{ $t['pid'] }}" data-out="{{ $t['stock'] !== null && $t['stock'] <= 0 ? 1 : 0 }}">
                <div data-restocked="{{ isset($back[$t['pid']]) ? 1 : 0 }}" class="{{ isset($back[$t['pid']]) ? 'flex' : 'hidden' }} pointer-events-none absolute start-2 top-12 z-[1] items-center gap-1 rounded-full bg-slate-900 px-2.5 py-1 text-[11px] font-semibold text-white shadow dark:bg-white dark:text-slate-900">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>{{ __('عاد متوفرًا') }}
                </div>
                @include('store.card', ['t' => $t])
                <button type="button" data-fav="{{ $t['pid'] }}" data-fav-remove class="self-center text-xs text-slate-500 underline-offset-2 hover:text-slate-900 hover:underline dark:hover:text-white">{{ __('إزالة') }}</button>
            </div>
        @endforeach
    </div>
