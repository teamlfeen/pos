<x-layouts.admin title="مكتبات المنتجات" subtitle="أصناف جاهزة لكل نشاط بأسعار مقترحة من السوق. يفعّل التاجر مكتبة نشاطه، وكل منتج يبحث عنه أو يمسح باركوده يُضاف إلى أصنافه بسعره المقترح.">
    <x-slot:actions>
        @unless ($hasOff)<form method="POST" action="{{ route('admin.libraries.sync') }}">@csrf<button class="btn btn-ghost" title="{{ __('آلاف المنتجات الاستهلاكية المتداولة في السعودية بالباركود والصور، بترخيص ODbL') }}">{{ __('استيراد من Open Food Facts') }}</button></form>@endunless
        <button type="button" class="btn btn-primary" onclick="openLibrary({is_active: true, kinds: []})">{{ __('إضافة مكتبة') }}</button>
    </x-slot:actions>
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($libraries as $lib)
            <div class="card flex flex-col" data-library="{{ $lib->id }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h2 class="font-bold"><a href="{{ route('admin.libraries.show', $lib) }}" class="hover:underline">{{ $lib->label() }}</a></h2>
                        @if ($lib->description)<p class="text-sm text-slate-500">{{ __($lib->description) }}</p>@endif
                    </div>
                    <span class="badge shrink-0 {{ $lib->is_active ? 'badge-good' : 'badge-bad' }}">{{ $lib->is_active ? __('مفعلة') : __('مخفية') }}</span>
                </div>
                <div class="mt-4 grid grid-cols-2 gap-2 text-sm">
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('الأصناف') }}<div class="font-bold tabular-nums">{{ number_format($lib->items_count) }}</div></div>
                    <div class="rounded-lg bg-slate-100 p-2 dark:bg-slate-800">{{ __('أضافتها المتاجر') }}<div class="font-bold tabular-nums">{{ number_format((int) $lib->items_sum_adopted) }}</div></div>
                </div>
                @include('admin.partials.library-source', ['lib' => $lib])
                <p class="mt-3 flex-1 text-sm text-slate-600 dark:text-slate-400">{{ __('تُقترح لـ:') }} {{ collect($lib->kinds)->map(fn ($k) => __($kinds[$k] ?? $k))->join(__('، ')) ?: __('كل الأنشطة (يفعّلها التاجر بنفسه)') }}</p>
                <div class="mt-4 flex items-center justify-between gap-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <a href="{{ route('admin.libraries.show', $lib) }}" class="btn btn-ghost">{{ __('الأصناف والاستيراد') }}</a>
                    <button type="button" class="btn btn-ghost" onclick="openLibrary({{ Js::from($lib->only('name', 'name_en', 'description', 'is_active', 'kinds')) }}, '{{ route('admin.libraries.update', $lib) }}')">{{ __('تعديل') }}</button>
                </div>
            </div>
        @empty
            <div class="md:col-span-2 xl:col-span-3"><x-empty>{{ __('لا توجد مكتبات بعد. أضف مكتبة لنشاط (مثل البقالة) ثم استورد أصنافها من ملف.') }}</x-empty></div>
        @endforelse
    </div>

    @include('admin.partials.library-dialog')
</x-layouts.admin>
