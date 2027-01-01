{{-- الصفحة الرئيسية لمركز المساعدة (TAS-3748): البحث، والأقسام، والمقالات المختارة والأكثر قراءة --}}
@php
    $H = \App\Support\HelpCenter::class;
    $arrow = app()->getLocale() === 'en' ? '→' : '←';
@endphp
<x-layouts.help :title="__('كيف نساعدك؟')" :description="__('شرح نظام لفين خطوة بخطوة: نقطة البيع، والمتجر الإلكتروني، والشحن، والمدفوعات، والتوثيق.')" :switch="$H::switchUrl('home')" :search="false">
    <section class="border-b border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-900/40">
        <div class="mx-auto max-w-3xl px-4 py-14 text-center sm:py-20">
            <p class="text-sm font-bold tracking-wide text-slate-500 dark:text-slate-400">{{ __('مركز المساعدة') }}</p>
            <h1 class="mt-2 text-3xl font-extrabold text-slate-950 sm:text-5xl dark:text-white">{{ __('كيف نساعدك اليوم؟') }}</h1>
            <p class="mx-auto mt-3 max-w-xl text-slate-600 dark:text-slate-300">{{ __('شرح واضح لكل شاشة في نظام لفين، بخطوات مرقمة وأسئلة شائعة، من فريق المنصة.') }}</p>
            <form action="{{ $H::url('search') }}" method="GET" role="search" class="relative mx-auto mt-8 max-w-xl" data-help-suggest>
                <label class="sr-only" for="hero-q">{{ __('ابحث في مركز المساعدة') }}</label>
                <svg class="pointer-events-none absolute start-5 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
                <input id="hero-q" type="search" name="q" autocomplete="off" autofocus class="input !rounded-full !py-4 !ps-13 !pe-28 text-base shadow-lg shadow-slate-900/5" placeholder="{{ __('مثلًا: السجل التجاري، شركات الشحن، المرتجع…') }}">
                <button class="btn btn-primary absolute end-2 top-1/2 !rounded-full !px-5 !py-2.5 -translate-y-1/2">{{ __('بحث') }}</button>
            </form>
            @if ($featured->isNotEmpty())
                <div class="mt-5 flex flex-wrap justify-center gap-2 text-sm" data-help-chips>
                    <span class="text-slate-500">{{ __('الأكثر طلبًا:') }}</span>
                    @foreach ($featured->take(4) as $a)
                        <a href="{{ $H::url('article', [$a->category, $a]) }}" class="rounded-full border border-slate-200 bg-white px-3 py-1 hover:border-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-white">{{ $a->label() }}</a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 pt-12" aria-labelledby="cats-h">
        <div class="flex items-end justify-between gap-3">
            <h2 id="cats-h" class="text-2xl font-extrabold">{{ __('تصفح حسب القسم') }}</h2>
            <span class="text-sm text-slate-500">{{ trans_choice('{1} مقالة واحدة|{2} مقالتان|[3,10] :count مقالات|[11,*] :count مقالة', $total, ['count' => $total]) }}</span>
        </div>
        <div class="mt-5 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4" data-help-categories>
            @foreach ($categories as $c)
                <a href="{{ $H::url('category', $c) }}" class="group flex flex-col rounded-2xl border border-slate-200 p-4 transition sm:p-5 hover:-translate-y-0.5 hover:border-slate-900 hover:shadow-lg dark:border-slate-800 dark:hover:border-white">
                    <span class="grid size-11 place-items-center rounded-xl bg-slate-950 text-white transition group-hover:rotate-[-6deg] dark:bg-white dark:text-slate-950">
                        <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $c->iconPath() }}"/></svg>
                    </span>
                    <span class="mt-3 flex-1 font-bold leading-6 text-slate-950 sm:mt-4 sm:flex-none dark:text-white">{{ $c->label() }}</span>
                    <span class="mt-1 hidden flex-1 text-sm leading-6 text-slate-500 sm:block dark:text-slate-400">{{ $c->about() }}</span>
                    <span class="mt-3 text-xs font-semibold text-slate-500 sm:mt-4">{{ trans_choice('{1} مقالة واحدة|{2} مقالتان|[3,10] :count مقالات|[11,*] :count مقالة', $c->published_count, ['count' => $c->published_count]) }} {{ $arrow }}</span>
                </a>
            @endforeach
        </div>
    </section>

    @php $popular = $popular->whereNotIn('id', $featured->take(4)->pluck('id'))->take(6); @endphp
    @if ($popular->isNotEmpty())
        <section class="mx-auto mt-14 max-w-6xl px-4" data-help-popular>
            <h2 class="text-2xl font-extrabold">{{ __('الأكثر قراءة') }}</h2>
            <ul class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($popular as $a)
                    <li><a href="{{ $H::url('article', [$a->category, $a]) }}" class="flex h-full items-start gap-3 rounded-2xl border border-slate-200 p-4 hover:border-slate-900 dark:border-slate-800 dark:hover:border-white">
                        <span class="min-w-0 flex-1"><span class="block font-bold text-slate-950 dark:text-white">{{ $a->label() }}</span><span class="mt-1 block text-xs text-slate-500">{{ $a->category->label() }}</span></span>
                        <span class="text-slate-400" aria-hidden="true">{{ $arrow }}</span>
                    </a></li>
                @endforeach
            </ul>
        </section>
    @endif
</x-layouts.help>
