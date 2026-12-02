<x-layouts.admin title="إعدادات المتاجر" subtitle="سياسات تنطبق على كل المتاجر الإلكترونية في المنصة.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.store-settings.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <div><h2 class="font-bold">{{ __('حجز الكمية لطلبات المتجر') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('متى تُحجز كمية الطلب حتى لا تُباع لعميل آخر. الحجز يُفك تلقائيًا إذا رُفض الطلب أو أُلغي.') }}</p></div>
            @php $cur = $lock ?? 'merchant'; @endphp
            <div class="space-y-2">
                @foreach (['merchant' => ['يختاره التاجر', 'يظهر الخيار في إعدادات كل متجر، والافتراضي «عند وصول الطلب».'], 'order' => ['عند وصول الطلب لكل المتاجر', 'تُحجز الكمية فور الطلب، ويُخفى الخيار عن التجار.'], 'accept' => ['عند قبول الطلب لكل المتاجر', 'تُحجز الكمية عندما يقبل التاجر الطلب، ويُخفى الخيار عن التجار.']] as $k => [$label, $hint])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border border-slate-200 p-3 has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white">
                        <input type="radio" name="reserve" value="{{ $k }}" class="mt-1" required @checked($cur === $k)>
                        <span><span class="block font-semibold">{{ __($label) }}</span><span class="block text-xs text-slate-500">{{ __($hint) }}</span></span>
                    </label>
                @endforeach
            </div>
            @error('reserve')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
        </form>
        <div class="card space-y-2 text-sm">
            <h2 class="font-bold">{{ __('اختيار المتاجر الآن') }}</h2>
            @foreach (\App\Models\OnlineStore::RESERVE_ON as $k => $label)
                <div class="flex justify-between"><span>{{ __($label) }}</span><span class="font-semibold tabular-nums">{{ (int) ($counts[$k] ?? 0) }}</span></div>
            @endforeach
            @if ($lock)<p class="text-xs text-slate-500">{{ __('مثبّت الآن «:value» لكل المتاجر، واختيار التاجر محفوظ ويعود عند الرجوع إلى «يختاره التاجر».', ['value' => __(\App\Models\OnlineStore::RESERVE_ON[$lock])]) }}</p>@endif
        </div>
    </div>
</x-layouts.admin>
