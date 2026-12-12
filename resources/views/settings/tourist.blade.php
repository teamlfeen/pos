@php $out = $categories->where('tourist_excluded', true); @endphp
<x-layouts.app :title="__('وضع السائح')">
    <x-slot:subtitle>{{ __('فاتورة للسائح بلا ضريبة القيمة المضافة على السلع التي يخرج بها من المملكة. وتبقى الضريبة على ما يُستهلك داخلها: الخدمات، والتصنيفات والأصناف المستثناة أدناه.') }}</x-slot:subtitle>

    @unless ($est->vat_number)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
            {{ __('المنشأة غير مسجلة في ضريبة القيمة المضافة، فكل مبيعاتها بلا ضريبة أصلًا ولا يظهر زر «سائح» في نقطة البيع. أضف الرقم الضريبي من') }}
            <a href="{{ route('structure') }}" class="underline">{{ __('بيانات المنشأة') }}</a>.
        </div>
    @endunless

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <x-stat :label="__('أصناف تبقى عليها الضريبة')" :value="$excluded" :hint="__('بالتصنيف أو بالصنف أو لأنها خدمات')" />
        <x-stat :label="__('تصنيفات مستثناة')" :value="$out->count()" :hint="__(':n صنفًا فيها', ['n' => $out->sum('products_count')])" />
        <x-stat :label="__('خدمات (مستثناة دائمًا)')" :value="$services" />
    </div>

    <div class="card mb-6 !p-4 text-sm leading-7 text-slate-600 dark:text-slate-300">
        <h2 class="mb-1 font-bold text-slate-900 dark:text-slate-100">{{ __('طريقة العمل') }}</h2>
        <ol class="list-decimal space-y-0.5 ps-5">
            <li>{{ __('في نقطة البيع اضغط «سائح» واكتب اسمه ورقم جوازه وجنسيته.') }}</li>
            <li>{{ __('تُحسب كل سلعة معفاة بسعرها قبل الضريبة (إن كانت أسعارك شاملة الضريبة فيُطرح منها مقدار الضريبة)، وتبقى الضريبة على المستثنى.') }}</li>
            <li>{{ __('تصدر فاتورة مبسطة عنوانها «فاتورة سائح» فيها بياناته، والسطر المعفى بنسبة صفرية ورمز الهيئة VATEX-SA-32 (تصدير سلع)، فيظهر في الإقرار الضريبي ضمن الصادرات.') }}</li>
        </ol>
    </div>

    <form method="POST" action="{{ route('tourist.update') }}" class="card mb-6 !p-4">
        @csrf @method('PUT')
        <h2 class="font-bold">{{ __('الإعدادات والتصنيفات المستثناة') }}</h2>
        <div class="mt-3 grid gap-3 sm:grid-cols-2">
            <div>
                <label class="label" for="t-min">{{ __('الحد الأدنى للمشتريات المعفاة (قبل الضريبة)') }}</label>
                <input id="t-min" name="min_total" type="number" min="0" step="0.01" class="input" value="{{ $settings['min_total'] ?: '' }}" placeholder="{{ __('بلا حد') }}">
                <p class="mt-1 text-xs text-slate-500">{{ __('لا تصدر فاتورة السائح إذا كان مجموع السلع المعفاة أقل منه.') }}</p>
            </div>
            <div>
                <span class="label">{{ __('بيانات السائح') }}</span>
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="nationality_required" value="0"><input type="checkbox" name="nationality_required" value="1" class="rounded" @checked($settings['nationality_required'])> {{ __('الجنسية إجبارية مع الاسم ورقم الجواز') }}</label>
            </div>
        </div>
        <h3 class="mt-5 font-semibold">{{ __('تصنيفات تبقى عليها الضريبة') }}</h3>
        <p class="mt-1 text-sm text-slate-500">{{ __('ما يُستهلك داخل المملكة ولا يخرج مع السائح: الأغذية والمشروبات، ووجبات المطعم والمقهى، والتبغ، وبطاقات الشحن والهدايا، والمركبات.') }}</p>
        @if ($categories->isEmpty())
            <p class="mt-3 text-sm text-slate-500">{{ __('لا توجد تصنيفات بعد.') }}</p>
        @else
            <div class="mt-3 grid gap-1.5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($categories as $c)
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-slate-100">
                        <input type="checkbox" name="categories[]" value="{{ $c->id }}" class="rounded" @checked($c->tourist_excluded)>
                        <span class="min-w-0 flex-1 truncate">{{ $c->name }}</span>
                        <span class="shrink-0 text-xs tabular-nums text-slate-500">{{ $c->products_count }}</span>
                    </label>
                @endforeach
            </div>
        @endif
        <div class="mt-3 flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>

    <div class="card !p-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="font-bold">{{ __('أصناف تبقى عليها الضريبة') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('صنف بعينه من تصنيف معفى، مثل علبة شوكولاتة في قسم الهدايا.') }}</p>
            </div>
            <form method="POST" action="{{ route('tourist.products.add') }}" class="flex w-full max-w-md items-end gap-2">
                @csrf
                <div class="min-w-0 flex-1">
                    <label class="label" for="t-product">{{ __('الصنف') }}</label>
                    <select id="t-product" name="products[]" class="input" required data-picker="product" data-picker-add="0"><option value="">{{ __('اختر الصنف…') }}</option>@foreach ($choices as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->sku ? ' — '.$p->sku : '' }}</option>@endforeach</select>
                </div>
                <button class="btn btn-primary shrink-0">{{ __('استثناء') }}</button>
            </form>
        </div>
        @if ($products->isEmpty())
            <p class="mt-4 text-sm text-slate-500">{{ __('لا توجد أصناف مستثناة بعينها.') }}</p>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="table">
                    <thead><tr><th>{{ __('الصنف') }}</th><th>{{ __('الرمز') }}</th><th>{{ __('التصنيف') }}</th><th class="w-10"><span class="sr-only">{{ __('إجراءات') }}</span></th></tr></thead>
                    <tbody>
                    @foreach ($products as $p)
                        <tr>
                            <td class="font-medium">{{ $p->name }}</td>
                            <td class="tabular-nums text-slate-500">{{ $p->sku ?: '—' }}</td>
                            <td>{{ $p->category?->name ?? '—' }}</td>
                            <td class="text-end">
                                <form method="POST" action="{{ route('tourist.products.remove', $p) }}">@csrf @method('DELETE')<button class="text-sm text-rose-600 underline-offset-4 hover:underline" title="{{ __('يصبح معفى للسائح') }}">{{ __('إلغاء الاستثناء') }}</button></form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.app>
