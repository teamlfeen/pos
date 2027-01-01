{{-- قسم في مركز المساعدة (TAS-3748): مقالاته، والأقسام الأخرى في الجانب --}}
@php $H = \App\Support\HelpCenter::class; @endphp
<x-layouts.help :title="$category->label()" :description="$category->about()" :switch="$H::switchUrl('category', $category)" :crumbs="[[$category->label(), null]]">
    <div class="mx-auto grid max-w-6xl gap-8 px-4 pt-6 lg:grid-cols-[1fr_17rem]">
        <div class="min-w-0">
            <div class="flex items-center gap-4">
                <span class="grid size-14 shrink-0 place-items-center rounded-2xl bg-slate-950 text-white dark:bg-white dark:text-slate-950">
                    <svg class="size-7" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $category->iconPath() }}"/></svg>
                </span>
                <div class="min-w-0">
                    <h1 class="text-3xl font-extrabold text-slate-950 dark:text-white">{{ $category->label() }}</h1>
                    @if ($category->about())<p class="mt-1 text-slate-600 dark:text-slate-400">{{ $category->about() }}</p>@endif
                </div>
            </div>
            <div class="mt-8">
                @if ($articles->isEmpty())
                    <p class="rounded-2xl border border-dashed border-slate-300 p-8 text-center text-slate-500 dark:border-slate-700">{{ __('لا توجد مقالات منشورة في هذا القسم بعد.') }}</p>
                @else
                    @include('help._list', ['articles' => $articles->each->setRelation('category', $category)])
                @endif
            </div>
        </div>
        <aside class="hidden lg:block">
            <div class="sticky top-24">
                <h2 class="text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('أقسام المركز') }}</h2>
                <nav class="mt-3 space-y-0.5" aria-label="{{ __('أقسام المركز') }}">
                    @foreach ($categories as $c)
                        <a href="{{ $H::url('category', $c) }}" @class(['block rounded-lg px-3 py-2 text-sm', 'bg-slate-950 font-bold text-white dark:bg-white dark:text-slate-950' => $c->id === $category->id, 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-900' => $c->id !== $category->id])>{{ $c->label() }}</a>
                    @endforeach
                </nav>
            </div>
        </aside>
    </div>
</x-layouts.help>
