@extends('store.layout')
@php
    $tz = config('app.display_timezone');
    $star = '<svg class="h-8 w-8" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 1.5l2.6 5.4 5.9.8-4.3 4.1 1 5.8L10 14.8l-5.2 2.8 1-5.8L1.5 7.7l5.9-.8z"/></svg>';
    $words = [1 => __('سيئ'), 2 => __('مقبول'), 3 => __('جيد'), 4 => __('جيد جدًا'), 5 => __('ممتاز')];
    $starNames = [1 => __('نجمة واحدة'), 2 => __('نجمتان'), 3 => __('3 نجوم'), 4 => __('4 نجوم'), 5 => __('5 نجوم')];
    $editing = $lines->contains(fn ($l) => $l['editable']);
@endphp
@section('title', __('قيّم مشترياتك').' — '.$store->title())
@section('og')<meta name="robots" content="noindex">@endsection

@section('content')
    <div class="-mx-4 -mt-6 mb-6 bg-brand-600/10 px-4 py-5 lg:-mx-8 lg:px-8 2xl:-mx-12 2xl:px-12 dark:bg-brand-600/15">
        <nav class="flex flex-wrap items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300" aria-label="{{ __('مسار التنقل') }}">
            <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
            <a href="{{ \App\Support\StoreDomain::route('store.track', $order->public_token) }}" class="hover:underline" dir="ltr">{{ $order->number }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
            <span class="font-semibold text-slate-900 dark:text-white">{{ __('التقييم') }}</span>
        </nav>
    </div>

    <div class="mx-auto max-w-3xl" data-review-page>
        <h1 class="text-2xl font-bold">{{ __('قيّم مشترياتك') }}</h1>
        <p class="mt-1 text-sm text-slate-500">{{ __('رأيك يساعد العملاء الآخرين على الاختيار. يظهر تقييمك باسم مختصر مع شارة «مشترٍ موثّق».') }}</p>

        @if (session('error'))<div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-300" role="alert">{{ session('error') }}</div>@endif

        @if (! $open)
            <div class="card mt-6 py-10 text-center text-slate-500" data-review-closed>{{ $order->status === 'completed' ? __('التقييم غير متاح في هذا المتجر.') : __('يتاح التقييم بعد استلام طلبك.') }}</div>
        @elseif ($lines->isEmpty())
            <div class="card mt-6 py-10 text-center text-slate-500">{{ __('لا توجد منتجات للتقييم في هذا الطلب.') }}</div>
        @else
            <form method="POST" action="{{ route('store.review.save', $order->public_token) }}" enctype="multipart/form-data" class="mt-6 space-y-4" data-review-form>@csrf
                @foreach ($lines as ['item' => $item, 'head' => $head, 'review' => $review, 'editable' => $editable])
                    @php
                        $p = $item->product;
                        $thumb = $p->thumbUrl() ?? $head->thumbUrl();
                        $val = (int) old('r.'.$item->id.'.rating', $review?->rating);
                    @endphp
                    <section class="card" data-review-line="{{ $item->id }}">
                        <div class="flex items-center gap-4">
                            <span class="grid h-16 w-16 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                                @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-full w-full object-cover" loading="lazy">@else<span class="text-xl font-bold text-slate-400">{{ mb_substr($head->label(), 0, 1) }}</span>@endif
                            </span>
                            <div class="min-w-0 flex-1">
                                <h2 class="font-bold">{{ $head->label() }}</h2>
                                @if ($p->parent_id)<div class="text-sm text-slate-500">{{ $p->variantLabel() }}</div>@endif
                                @if ($review)
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                        <span>{{ __('قيّمته في :date', ['date' => $review->created_at->timezone($tz)->format('Y-m-d')]) }}</span>
                                        @if ($review->status === 'pending')<span class="badge badge-warn">{{ __('بانتظار مراجعة المتجر') }}</span>
                                        @elseif ($review->status === 'hidden')<span class="badge">{{ __('غير منشور') }}</span>
                                        @else<span class="badge badge-good">{{ __('منشور') }}</span>@endif
                                    </div>
                                @endif
                            </div>
                        </div>

                        @if ($editable)
                            <fieldset class="mt-4">
                                <legend class="sr-only">{{ __('عدد النجوم') }}</legend>
                                <div class="flex items-center gap-3">
                                    <div class="flex gap-1" data-star-input>
                                        @for ($s = 1; $s <= 5; $s++)
                                            <label class="cursor-pointer rounded-md text-slate-300 transition hover:scale-110 focus-within:ring-2 focus-within:ring-brand-500 dark:text-slate-600 {{ $s <= $val ? '!text-amber-400' : '' }}" data-star="{{ $s }}">
                                                <input type="radio" name="r[{{ $item->id }}][rating]" value="{{ $s }}" class="sr-only" @checked($s === $val) aria-label="{{ $starNames[$s] }}">{!! $star !!}
                                            </label>
                                        @endfor
                                    </div>
                                    <span class="text-sm font-semibold" data-star-word>{{ $words[$val] ?? '' }}</span>
                                </div>
                                @error('r.'.$item->id.'.rating')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                            </fieldset>
                            <label class="label mt-4" for="rb-{{ $item->id }}">{{ __('تعليقك (اختياري)') }}</label>
                            <textarea id="rb-{{ $item->id }}" name="r[{{ $item->id }}][body]" rows="3" maxlength="1000" dir="auto" class="input" placeholder="{{ __('ما الذي أعجبك؟ وكيف كانت الجودة والمقاس والتغليف؟') }}">{{ old('r.'.$item->id.'.body', $review?->body) }}</textarea>
                            @error('r.'.$item->id.'.body')<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                            @if ($set['photos'])
                                <div class="mt-3 flex flex-wrap items-center gap-3">
                                    @if ($review?->photo)<img src="{{ \App\Support\StoreDomain::route('store.review-photo', [$store->slug, basename($review->photo)]) }}" alt="" class="h-14 w-14 rounded-lg object-cover" onerror="this.remove()">@endif
                                    <label class="btn btn-ghost cursor-pointer !py-1.5 text-sm">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 7h3l2-3h8l2 3h3v13H3z"/><circle cx="12" cy="13" r="4"/></svg>
                                        <span data-photo-name>{{ $review?->photo ? __('تغيير الصورة') : __('أضف صورة (اختياري)') }}</span>
                                        <input type="file" name="photo[{{ $item->id }}]" accept="image/jpeg,image/png,image/webp" class="sr-only" data-photo>
                                    </label>
                                </div>
                                @error('photo.'.$item->id)<p class="mt-1 text-sm text-rose-600">{{ $message }}</p>@enderror
                            @endif
                            @if ($review && $set['edit_days'])<p class="mt-2 text-xs text-slate-500">{{ __('يمكنك تعديل تقييمك حتى :date.', ['date' => $review->created_at->copy()->addDays($set['edit_days'])->timezone($tz)->format('Y-m-d')]) }}</p>@endif
                        @else
                            <div class="mt-4">
                                @include('store.stars', ['v' => $review->rating, 'size' => 'h-5 w-5'])
                                @if ($review->body)<p dir="auto" class="mt-2 whitespace-pre-line text-sm leading-6">{{ $review->body }}</p>@endif
                                @if ($review->reply)<div class="mt-3 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60"><div class="mb-1 text-xs font-semibold">{{ __('رد :store', ['store' => $store->title()]) }}</div><p class="whitespace-pre-line">{{ $review->reply }}</p></div>@endif
                                @if ($review->status !== 'hidden')<p class="mt-2 text-xs text-slate-500">{{ __('انتهت مدة تعديل هذا التقييم.') }}</p>@endif
                            </div>
                        @endif
                    </section>
                @endforeach
                @if ($editing)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">{{ $set['auto'] ? __('يُنشر تقييمك في صفحة المنتج فور إرساله.') : __('يُنشر تقييمك بعد مراجعة المتجر.') }}</p>
                        <button class="btn btn-primary min-w-40" data-review-submit>{{ $lines->whereNotNull('review')->isNotEmpty() ? __('حفظ التقييم') : __('أرسل التقييم') }}</button>
                    </div>
                @endif
            </form>
        @endif
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const words = @json($words);
    document.querySelectorAll('[data-star-input]').forEach(box => {
        const paint = v => box.querySelectorAll('[data-star]').forEach(l => l.classList.toggle('!text-amber-400', +l.dataset.star <= v));
        const word = box.parentElement.querySelector('[data-star-word]');
        box.addEventListener('change', e => { paint(+e.target.value); word.textContent = words[e.target.value] || ''; });
        box.addEventListener('mouseover', e => { const l = e.target.closest('[data-star]'); if (l) paint(+l.dataset.star); });
        box.addEventListener('mouseleave', () => paint(+(box.querySelector('input:checked')?.value || 0)));
    });
    document.querySelectorAll('[data-photo]').forEach(i => i.addEventListener('change', () => {
        const f = i.files[0]; if (f) i.closest('label').querySelector('[data-photo-name]').textContent = f.name;
    }));
})();
</script>
@endpush
