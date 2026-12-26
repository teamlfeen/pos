{{-- البنرات الإعلانية (TAS-2838): $promos مجموعة StoreBanner، و$place مكانها. الظهور يُحسب من المتصفح عند ظهور البنر فعلًا، مرة لكل جلسة --}}
@if ($promos->isNotEmpty())
    <div @class(['grid gap-3', $class ?? '']) data-promo-place="{{ $place }}">
        @foreach ($promos as $b)
            @php
                $href = $b->clickUrl($store);
                $title = $b->text('title'); $sub = $b->text('subtitle'); $btn = $b->text('button');
                if ($b->kind === 'preorder' && ! $btn) { $btn = __('اطلب مسبقًا'); } // إعلان الشراء المسبق (TAS-2878)
                $external = $b->target_type === 'url' && str_starts_with((string) $b->target_url, 'http');
            @endphp
            <{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @if ($external) target="_blank" rel="noopener" @endif @endif
                class="store-promo group relative block overflow-hidden rounded-2xl bg-slate-100 dark:bg-slate-800" data-promo="{{ $b->public_id }}" @if ($title) aria-label="{{ $title }}" @endif>
                <picture>
                    @if ($b->image_mobile)<source media="(max-width: 639.98px)" srcset="{{ $b->imageUrl($store, true) }}">@endif
                    <img src="{{ $b->imageUrl($store) }}" alt="{{ $title ?? $b->name }}" loading="lazy" decoding="async" @class(['block h-auto w-full transition-transform duration-500 group-hover:scale-[1.02]', 'min-h-36 object-cover sm:min-h-40' => $title || $sub || $btn])>
                </picture>
                @if ($b->kind === 'paid')<span class="absolute end-2 top-2 rounded bg-black/60 px-1.5 py-0.5 text-[10px] font-semibold text-white" data-promo-ad>{{ __('إعلان') }}</span>
                @elseif ($b->kind === 'preorder')<span class="absolute start-2 top-2 rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-900" data-promo-pre>{{ __('طلب مسبق') }}</span>@endif
                @if ($title || $sub || ($b->kind === 'preorder' && $btn))
                    <div class="absolute inset-0 flex flex-col items-start justify-end gap-1 bg-gradient-to-t from-black/65 via-black/20 to-transparent p-4 text-white sm:p-6">
                        @if ($title)<div class="text-lg font-extrabold leading-tight sm:text-2xl">{{ $title }}</div>@endif
                        @if ($sub)<div class="max-w-xl text-sm opacity-90 sm:text-base">{{ $sub }}</div>@endif
                        @if ($btn && $href)<span class="mt-2 inline-flex rounded-full bg-white px-4 py-1.5 text-sm font-bold text-slate-900">{{ $btn }}</span>@endif
                    </div>
                @endif
            </{{ $href ? 'a' : 'div' }}>
        @endforeach
    </div>
    @once
        @push('scripts')
            <script>
                (() => {
                    const KEY = 'promo-seen:{{ $store->slug }}', seen = new Set(JSON.parse(sessionStorage.getItem(KEY) || '[]'));
                    let queue = [], timer;
                    const flush = () => {
                        if (!queue.length) return;
                        const ids = queue.splice(0, 20);
                        fetch(@json(\App\Support\StoreDomain::route('store.promo-seen', [$store->slug])), {method: 'POST', keepalive: true,
                            headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content},
                            body: JSON.stringify({ids})}).catch(() => {});
                    };
                    const io = new IntersectionObserver((entries) => entries.forEach((e) => {
                        const id = e.target.dataset.promo;
                        if (!e.isIntersecting || seen.has(id)) return;
                        seen.add(id); queue.push(id); io.unobserve(e.target);
                        sessionStorage.setItem(KEY, JSON.stringify([...seen]));
                        clearTimeout(timer); timer = setTimeout(flush, 800);
                    }), {threshold: 0.5});
                    document.querySelectorAll('[data-promo]').forEach((el) => io.observe(el));
                    addEventListener('pagehide', flush);
                })();
            </script>
        @endpush
    @endonce
@endif
