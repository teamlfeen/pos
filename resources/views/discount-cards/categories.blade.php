{{-- فئات الشبكة (TAS-2984): مستويان (الطبية ← عيادات، أسنان…)، بأيقونة وترتيب، والفئات الجاهزة بزر --}}
@php $values = fn ($c) => $c->only(['name', 'name_en', 'icon', 'sort']) + ['parent' => $c->parent?->public_id, 'is_active' => $c->is_active ? 1 : 0]; @endphp
<x-layouts.app :title="__('فئات الشبكة')">
    <x-slot:actions>
        <form method="POST" action="{{ route('discount-cards.network.categories.starter') }}">@csrf<button class="btn btn-ghost">{{ __('إضافة الفئات الجاهزة') }}</button></form>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-cat", {icon: "store", is_active: 1, sort: 0})'>+ {{ __('فئة') }}</button>
    </x-slot:actions>
    @include('discount-cards._nav')

    <div class="card !p-0">
        @forelse ($categories as $c)
            @foreach ([$c, ...$c->children] as $row)
                <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 py-3 pe-5 last:border-0 dark:border-slate-800', 'ps-5' => ! $row->parent_id, 'ps-12' => $row->parent_id, 'opacity-60' => ! $row->is_active])>
                    <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-slate-100 dark:bg-slate-800"><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $row->iconPath() }}"/></svg></span>
                    <div class="min-w-0 flex-1"><div @class(['font-semibold' => ! $row->parent_id])>{{ $row->name }} @if ($row->name_en)<span class="text-sm font-normal text-slate-500" dir="ltr">{{ $row->name_en }}</span>@endif @unless ($row->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                        <div class="text-xs text-slate-500">{{ __('الشركاء: :n', ['n' => $row->partners_count]) }}</div></div>
                    <div class="flex gap-1.5">
                        <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-cat", {{ json_encode($values($row->setRelation("parent", $row->parent_id ? $c : null))) }}, {{ json_encode(route("discount-cards.network.categories.update", $row)) }})'>{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('discount-cards.network.categories.destroy', $row) }}" onsubmit="return confirm(@js(__('حذف الفئة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                    </div>
                </div>
            @endforeach
        @empty
            <div class="py-12 text-center">
                <div class="font-bold">{{ __('لا فئات بعد') }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('الفئات الجاهزة: المطاعم والمقاهي، والمتاجر، والطبية (مستشفيات، وعيادات، وأسنان، وبصريات، وصيدليات، ومختبرات)، والجمال، واللياقة، والسيارات، والترفيه، والسفر، والتعليم، والخدمات.') }}</p>
                <form method="POST" action="{{ route('discount-cards.network.categories.starter') }}" class="mt-3">@csrf<button class="btn btn-primary">{{ __('إضافة الفئات الجاهزة') }}</button></form>
            </div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-cat" :label="__('فئة')" :action="route('discount-cards.network.categories.store')" wide>
        <div><label class="label" for="ct-name">{{ __('الاسم') }}</label><input id="ct-name" name="name" class="input" required maxlength="80"></div>
        <div><label class="label" for="ct-en">{{ __('الاسم بالإنجليزية') }}</label><input id="ct-en" name="name_en" class="input" dir="ltr" maxlength="80"></div>
        <div><label class="label" for="ct-parent">{{ __('تحت فئة') }}</label><select id="ct-parent" name="parent" class="input"><option value="">{{ __('فئة رئيسية') }}</option>@foreach ($categories as $c)<option value="{{ $c->public_id }}">{{ $c->name }}</option>@endforeach</select></div>
        <div><label class="label" for="ct-sort">{{ __('الترتيب') }}</label><input id="ct-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
        <div class="sm:col-span-2"><div class="label">{{ __('الأيقونة') }}</div>
            <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\DiscountCategory::ICONS as $k => $path)
                <label class="grid size-10 cursor-pointer place-items-center rounded-xl border border-slate-200 has-[:checked]:border-slate-900 has-[:checked]:bg-slate-900 has-[:checked]:text-white dark:border-slate-700 dark:has-[:checked]:border-white dark:has-[:checked]:bg-white dark:has-[:checked]:text-slate-900" title="{{ $k }}"><input type="radio" name="icon" value="{{ $k }}" class="sr-only" required><svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg></label>
            @endforeach</div></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('ظاهرة في الدليل') }}</label>
    </x-form-dialog>
</x-layouts.app>
