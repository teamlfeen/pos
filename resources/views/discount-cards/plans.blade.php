{{-- خطط العضوية وإعدادات الشبكة (TAS-2984): المدة والسعر وعدد البطاقات وصنف البيع، واسم الشبكة ونبذتها وشروطها ونشر الدليل --}}
@php
    $cur = \App\Support\Currency::symbol($est->currency);
    $money = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
@endphp
<x-layouts.app :title="__('الخطط والإعدادات')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-plan", {months: 12, members: 1, price: 0, is_active: 1, sort: 0})'>+ {{ __('خطة') }}</button>
    </x-slot:actions>
    @include('discount-cards._nav')

    <div class="grid gap-4 lg:grid-cols-[1fr_24rem]">
        <div class="card !p-0">
            <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('خطط العضوية') }}</div>
            @forelse ($plans as $p)
                <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800', 'opacity-60' => ! $p->is_active])>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $p->name }} @unless ($p->is_active)<span class="badge">{{ __('موقوفة') }}</span>@endunless</div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-sm text-slate-500">
                            <span>{{ match (true) { $p->months === 1 => __('شهر'), $p->months === 12 => __('سنة'), $p->months === 24 => __('سنتان'), $p->months <= 10 => __(':n أشهر', ['n' => $p->months]), default => __(':n شهرًا', ['n' => $p->months]) } }}</span>
                            @if ($p->members > 1)<span>{{ __(':n بطاقات في الاشتراك', ['n' => $p->members]) }}</span>@endif
                            @if ($p->renewable)<span>{{ __('اشتراك متجدد') }}</span>@endif
                            <span>{{ __('السارية: :n', ['n' => $p->active_count]) }}</span><span>{{ __('الكل: :n', ['n' => $p->cards_count]) }}</span>
                            @if ($p->product)<span>{{ __('صنف البيع:') }} <span dir="ltr">{{ $p->product->sku }}</span></span>@endif
                        </div>
                    </div>
                    <div class="font-bold tabular-nums">{{ $money($p->price) }} {{ $cur }}</div>
                    <div class="flex gap-1.5">
                        <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-plan", {{ json_encode($p->only(["name", "name_en", "description", "months", "price", "members", "sort"]) + ["is_active" => $p->is_active ? 1 : 0, "renewable" => $p->renewable ? 1 : 0]) }}, {{ json_encode(route("discount-cards.network.plans.update", $p)) }})'>{{ __('تعديل') }}</button>
                        <form method="POST" action="{{ route('discount-cards.network.plans.destroy', $p) }}" onsubmit="return confirm(@js(__('حذف الخطة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                    </div>
                </div>
            @empty
                <p class="px-5 py-10 text-center text-sm text-slate-500">{{ __('لا خطط بعد. أضف خطة مثل «فردية — سنة» أو «عائلية — 4 بطاقات».') }}</p>
            @endforelse
            <p class="border-t border-slate-200 px-5 py-3 text-xs text-slate-500 dark:border-slate-800">{{ __('لكل خطة صنف خدمة بسعرها: بيعه من نقطة البيع أو المتجر الإلكتروني يُصدر البطاقات باسم العميل، ومرتجعه يلغيها.') }}</p>
        </div>

        <form method="POST" action="{{ route('discount-cards.network.settings') }}" class="card space-y-3">@csrf @method('PUT')
            <div class="font-bold">{{ __('إعدادات الشبكة') }}</div>
            <div><label class="label" for="st-title">{{ __('اسم الشبكة') }}</label><input id="st-title" name="title" class="input" maxlength="80" value="{{ $settings['title'] }}" placeholder="{{ $est->displayBrand() }}"></div>
            <div><label class="label" for="st-about">{{ __('نبذة في الدليل') }}</label><textarea id="st-about" name="about" rows="3" class="input" maxlength="2000">{{ $settings['about'] }}</textarea></div>
            <div><label class="label" for="st-terms">{{ __('الشروط والأحكام') }}</label><textarea id="st-terms" name="terms" rows="4" class="input" maxlength="4000">{{ $settings['terms'] }}</textarea></div>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="public" value="0"><input type="checkbox" name="public" value="1" @checked($settings['public'])> {{ __('نشر دليل الشركاء للعامة') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="require_reference" value="0"><input type="checkbox" name="require_reference" value="1" @checked($settings['require_reference'])> {{ __('رقم فاتورة الشريك إلزامي عند تسجيل الخصم') }}</label>
            @if ($settings['public'])<a href="{{ route('discount.directory', $est->public_id) }}" target="_blank" rel="noopener" class="block truncate text-xs underline" dir="ltr">{{ route('discount.directory', $est->public_id) }}</a>@endif
            <button class="btn btn-primary w-full">{{ __('حفظ') }}</button>
        </form>
    </div>

    <x-form-dialog id="dlg-plan" :label="__('خطة')" :action="route('discount-cards.network.plans.store')" wide>
        <div><label class="label" for="pl-name">{{ __('الاسم') }}</label><input id="pl-name" name="name" class="input" required maxlength="80"></div>
        <div><label class="label" for="pl-en">{{ __('الاسم بالإنجليزية') }}</label><input id="pl-en" name="name_en" class="input" dir="ltr" maxlength="80"></div>
        <div><label class="label" for="pl-months">{{ __('المدة (شهر)') }}</label><input id="pl-months" name="months" type="number" min="1" max="60" class="input tabular-nums" required></div>
        <div><label class="label" for="pl-price">{{ __('السعر') }} ({{ $cur }})</label><input id="pl-price" name="price" type="number" step="0.01" min="0" class="input tabular-nums" required></div>
        <div><label class="label" for="pl-members">{{ __('عدد البطاقات') }}</label><input id="pl-members" name="members" type="number" min="1" max="10" class="input tabular-nums" required><p class="mt-1 text-xs text-slate-500">{{ __('أكثر من بطاقة للخطة العائلية.') }}</p></div>
        <div><label class="label" for="pl-sort">{{ __('الترتيب') }}</label><input id="pl-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
        <div class="sm:col-span-2"><label class="label" for="pl-desc">{{ __('الوصف') }}</label><input id="pl-desc" name="description" class="input" maxlength="300"></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('متاحة للبيع') }}</label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="renewable" value="0"><input type="checkbox" name="renewable" value="1"><span><span class="block font-medium">{{ __('اشتراك متجدد') }}</span><span class="text-xs text-slate-500">{{ __('قبل انتهاء البطاقة بثلاثة أيام يُنشأ طلب تجديد في المتجر، يُدفع من الرصيد المدفوع مسبقًا إن كفى، وإلا يصل العميل رابط الدفع. والعميل يوقف التجديد من صفحة بطاقته.') }}</span></span></label>
    </x-form-dialog>
</x-layouts.app>
