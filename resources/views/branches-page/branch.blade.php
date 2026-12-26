{{-- صفحة فرع واحد (TAS-3204): يفتحها رمز QR المعلّق في الفرع أو رابط مشاركته، وفيها العنوان والدوام وأزرار التواصل --}}
@extends('branches-page.layout')
@section('title', $title.' — '.$b['name'])
@section('description', collect([$b['address'], $b['hours']])->filter()->implode(' — ') ?: __('فروع :name ومواقعها وأرقام التواصل معها', ['name' => $title]))
@section('canonical', $b['url'])

@section('content')
    @php
        $btn = 'btn btn-ghost w-full justify-center gap-2 !py-3';
    @endphp
    <nav class="mb-4 text-xs text-slate-500" aria-label="{{ __('مسار التنقل') }}"><a href="{{ $url }}" class="hover:underline" data-all>{{ __('كل الفروع') }}</a> / <span>{{ $b['name'] }}</span></nav>
    <article class="card mx-auto max-w-xl !p-6" data-branch-page="{{ $b['public_id'] }}">
        <div class="flex items-start gap-4">
            <span class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-700">
                @if ($logo)<img src="{{ $logo }}" alt="" class="h-full w-full object-contain p-1.5">@else<span class="text-2xl font-bold text-slate-900">{{ mb_substr(trim($title), 0, 1) }}</span>@endif
            </span>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-slate-500">{{ $title }}</p>
                <h1 class="text-2xl font-bold">{{ $b['name'] }}</h1>
                @if ($b['open'] !== null)
                    <p class="mt-1 flex flex-wrap items-center gap-x-2 text-sm" data-hours><span @class(['inline-flex items-center gap-1 font-semibold', 'text-emerald-700 dark:text-emerald-400' => $b['open'], 'text-rose-600 dark:text-rose-400' => ! $b['open']])><span class="size-2 rounded-full bg-current" aria-hidden="true"></span>{{ $b['open'] ? __('مفتوح الآن') : __('مغلق الآن') }}</span><span class="text-slate-500">{{ $b['hours'] }}</span></p>
                @endif
            </div>
        </div>
        @if ($b['address'])
            <p class="mt-5 flex items-start gap-2 text-sm leading-7 text-slate-700 dark:text-slate-200" data-address>
                <svg class="mt-1 h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>{{ $b['address'] }}
            </p>
        @endif
        @if ($b['phone'])
            <p class="mt-2 flex items-center gap-2 text-sm text-slate-700 dark:text-slate-200"><svg class="h-4 w-4 shrink-0 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/></svg><span dir="ltr">{{ $b['phone'] }}</span></p>
        @endif

        <div class="mt-6 grid gap-2 sm:grid-cols-2" data-actions>
            @if ($b['map'])<a href="{{ $b['map'] }}" target="_blank" rel="noopener" class="btn btn-primary w-full justify-center gap-2 !py-3 sm:col-span-2" data-directions>@include('store.social-icon', ['icon' => 'map', 'class' => 'h-4 w-4 shrink-0']){{ __('الاتجاهات') }}</a>@endif
            @if ($b['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $b['phone']) }}" class="{{ $btn }}" data-call>@include('store.social-icon', ['icon' => 'phone', 'class' => 'h-4 w-4 shrink-0']){{ __('اتصال') }}</a>@endif
            @if ($b['whatsapp'])<a href="{{ $b['whatsapp'] }}" target="_blank" rel="noopener" class="{{ $btn }}" data-wa>@include('store.social-icon', ['icon' => 'whatsapp', 'class' => 'h-4 w-4 shrink-0']){{ __('واتساب') }}</a>@endif
            @if ($b['menu'])<a href="{{ $b['menu'] }}" class="{{ $btn }}" data-menu><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 3h12v18H6zM9 7h6M9 11h6M9 15h3"/></svg>{{ __('المنيو') }}</a>@endif
            @if ($store)<a href="{{ $store->url() }}" class="{{ $btn }}" data-shop>@include('store.social-icon', ['icon' => 'website', 'class' => 'h-4 w-4 shrink-0']){{ __('تسوّق أونلاين') }}</a>@endif
            <button type="button" class="{{ $btn }}" data-share="{{ $b['url'] }}"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.6 13.5l6.8 4M15.4 6.5l-6.8 4"/></svg><span>{{ __('مشاركة') }}</span></button>
        </div>
    </article>
    <p class="mt-6 text-center"><a href="{{ $url }}" class="text-sm font-semibold hover:underline">{{ __('عرض كل الفروع') }}</a></p>
@endsection

@push('scripts')
<script>
    // المشاركة: نافذة المشاركة في الجوال، وإلا نسخ الرابط
    document.querySelector('[data-share]')?.addEventListener('click', async e => {
        const url = e.currentTarget.dataset.share, btn = e.currentTarget;
        if (navigator.share) { try { await navigator.share({title: document.title, url}); } catch {} return; }
        try { await navigator.clipboard.writeText(url); const t = btn.querySelector('span'); t.textContent = __('نُسخ الرابط'); setTimeout(() => t.textContent = __('مشاركة'), 2000); } catch {}
    });
</script>
@endpush
