{{-- عناصر قائمة التقييمات في صفحة المنتج (TAS-2843): أول صفحة مع الصفحة، والباقي من store.reviews --}}
@php $tz = config('app.display_timezone'); @endphp
@foreach ($rows as $r)
    <article class="py-5" data-review="{{ $r->public_id }}">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <span class="grid h-9 w-9 place-items-center rounded-full bg-slate-100 text-sm font-bold text-slate-600 dark:bg-slate-800 dark:text-slate-300" aria-hidden="true">{{ mb_substr($r->maskedAuthor(), 0, 1) }}</span>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-x-2 text-sm"><bdi class="font-semibold" data-review-author>{{ $r->maskedAuthor() }}</bdi>
                    <span class="inline-flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-400" data-verified><svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16zm3.7-9.3a1 1 0 0 0-1.4-1.4L9 10.6 7.7 9.3a1 1 0 0 0-1.4 1.4l2 2a1 1 0 0 0 1.4 0z" clip-rule="evenodd"/></svg>{{ __('مشترٍ موثّق') }}</span>
                </div>
                <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">@include('store.stars', ['v' => $r->rating, 'size' => 'h-3.5 w-3.5'])<time datetime="{{ $r->created_at->toIso8601String() }}">{{ $r->created_at->timezone($tz)->format('Y-m-d') }}</time>@if ($r->variant)<span>· {{ $r->variant->variantLabel() }}</span>@endif</div>
            </div>
        </div>
        @if ($r->body)<p dir="auto" class="mt-3 whitespace-pre-line text-sm leading-7 text-slate-700 dark:text-slate-200" @if ($r->locale !== app()->getLocale()) lang="{{ $r->locale }}" @endif>{{ $r->body }}</p>@endif
        @if ($r->photo)
            <a href="{{ \App\Support\StoreDomain::route('store.review-photo', [$store->slug, basename($r->photo)]) }}" target="_blank" rel="noopener" class="mt-3 inline-block"><img src="{{ \App\Support\StoreDomain::route('store.review-photo', [$store->slug, basename($r->photo)]) }}" alt="{{ __('صورة من العميل') }}" class="h-24 w-24 rounded-xl object-cover ring-1 ring-slate-200 dark:ring-slate-700" loading="lazy"></a>
        @endif
        @if ($r->reply)
            <div class="mt-3 rounded-xl border-s-2 border-slate-900 bg-slate-50 p-3 text-sm dark:border-white dark:bg-slate-800/60" data-review-reply>
                <div class="mb-1 text-xs font-semibold">{{ __('رد :store', ['store' => $store->title()]) }}</div>
                <p dir="auto" class="whitespace-pre-line leading-6">{{ $r->reply }}</p>
            </div>
        @endif
    </article>
@endforeach
