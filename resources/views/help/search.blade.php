{{-- نتائج البحث في مركز المساعدة (TAS-3748) --}}
@php $H = \App\Support\HelpCenter::class; @endphp
<x-layouts.help :title="$q !== '' ? __('نتائج البحث عن «:q»', ['q' => $q]) : __('البحث')" :switch="$H::switchUrl('search', ['q' => $q])" :crumbs="[[__('البحث'), null]]" :search="false">
    <div class="mx-auto max-w-3xl px-4 pt-6">
        <form action="{{ $H::url('search') }}" method="GET" role="search" class="relative" data-help-suggest>
            <label class="sr-only" for="s-q">{{ __('ابحث في مركز المساعدة') }}</label>
            <svg class="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-3.5-3.5"/></svg>
            <input id="s-q" type="search" name="q" value="{{ $q }}" autocomplete="off" class="input !rounded-full !py-3 !ps-12 !pe-24" placeholder="{{ __('ابحث عن سؤالك…') }}">
            <button class="btn btn-primary absolute end-1.5 top-1/2 !rounded-full !px-4 !py-2 -translate-y-1/2">{{ __('بحث') }}</button>
        </form>
        @if ($q !== '')
            <p class="mt-6 text-sm text-slate-500" data-help-count>{{ trans_choice('{0} لا توجد نتائج|{1} نتيجة واحدة|{2} نتيجتان|[3,10] :count نتائج|[11,*] :count نتيجة', $results->count(), ['count' => $results->count()]) }}</p>
            <div class="mt-3">
                @if ($results->isEmpty())
                    <div class="rounded-2xl border border-dashed border-slate-300 p-8 text-center dark:border-slate-700" data-help-empty>
                        <p class="font-bold">{{ __('لم نجد مقالة بهذه الكلمات.') }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('جرّب كلمة أخرى أو أقصر، أو تصفح الأقسام. وسجّلنا بحثك لنضيف شرحه.') }}</p>
                        <a href="{{ $H::url('home') }}" class="btn btn-ghost mt-4">{{ __('تصفح الأقسام') }}</a>
                    </div>
                @else
                    @include('help._list', ['articles' => $results, 'showCategory' => true])
                @endif
            </div>
        @endif
    </div>
</x-layouts.help>
