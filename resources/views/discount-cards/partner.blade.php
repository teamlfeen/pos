{{-- شريك في الشبكة (TAS-2984): البيانات، ورابط التحقق السري، والفروع على الخريطة، والمزايا، والأرقام، وآخر الاستخدامات --}}
@php
    $cur = \App\Support\Currency::symbol($est->currency);
    $verify = route('discount.verify', $partner->verify_token);
    $values = $partner->only(['name', 'name_en', 'headline', 'description', 'description_en', 'phone', 'whatsapp', 'email', 'website', 'instagram', 'contact_name', 'sort', 'slug'])
        + ['category' => $partner->category?->public_id, 'contract_ends_on' => $partner->contract_ends_on?->format('Y-m-d'), 'is_active' => $partner->is_active ? 1 : 0, 'is_featured' => $partner->is_featured ? 1 : 0];
    $wa = $partner->whatsapp ?: $partner->phone;
    $wa = $wa ? preg_replace('/^05/', '9665', preg_replace('/\D/', '', $wa)) : null;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="$partner->name">
    <x-slot:actions>
        @if ($partner->listed() && \App\Services\DiscountCards::publicOn($est))<a href="{{ route('discount.partner', [$est->public_id, $partner->slug]) }}" target="_blank" rel="noopener" class="btn btn-ghost">{{ __('الصفحة العامة') }}</a>@endif
        <button type="button" class="btn btn-ghost" onclick='openForm("dlg-partner-edit", {{ json_encode($values) }}, {{ json_encode(route("discount-cards.network.update", $partner)) }})'>{{ __('تعديل') }}</button>
        <form method="POST" action="{{ route('discount-cards.network.destroy', $partner) }}" onsubmit="return confirm(@js(__('حذف الشريك؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !text-rose-600">{{ __('حذف') }}</button></form>
    </x-slot:actions>
    @include('discount-cards._nav')

    <div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat :label="__('مرات الاستخدام')" :value="number_format((int) $stats->n)" />
        <x-stat :label="__('البطاقات المستخدمة')" :value="number_format((int) $stats->cards)" />
        <x-stat :label="__('قيمة الفواتير')" :value="number_format((float) $stats->bills, 2).' '.$cur" money />
        <x-stat :label="__('وفّر الأعضاء')" :value="number_format((float) $stats->saved, 2).' '.$cur" money />
    </div>

    <div class="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <div class="space-y-4">
            <div class="card !p-0">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800"><span class="font-bold">{{ __('المزايا') }}</span>
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-benefit", {type: "percent", scope: "all", is_active: 1, sort: 0})'>+ {{ __('ميزة') }}</button></div>
                @forelse ($partner->benefits as $b)
                    <div @class(['flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800', 'opacity-60' => ! $b->running()])>
                        <div class="min-w-0 flex-1">@include('discount-public._benefit', ['b' => $b, 'cur' => $cur, 'plans' => $plans->keyBy('id')])
                            @unless ($b->running())<span class="badge mt-1">{{ $b->is_active ? __('خارج مدتها') : __('موقوفة') }}</span>@endunless</div>
                        <div class="flex gap-1.5">
                            <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-benefit", {{ json_encode($b->only(["title", "title_en", "type", "value", "scope", "scope_text", "original_price", "min_spend", "max_discount", "limit_count", "limit_period", "terms", "sort"]) + ["starts_on" => $b->starts_on?->format("Y-m-d"), "ends_on" => $b->ends_on?->format("Y-m-d"), "is_active" => $b->is_active ? 1 : 0, "plans" => $plans->whereIn("id", $b->plan_ids ?? [])->pluck("public_id")]) }}, {{ json_encode(route("discount-cards.network.benefits.update", [$partner, $b])) }})'>{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('discount-cards.network.benefits.destroy', [$partner, $b]) }}" onsubmit="return confirm(@js(__('حذف الميزة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('لا مزايا بعد. أضف نسبة أو مبلغًا أو عرضًا خاصًا على كل المشتريات أو قسم أو صنف.') }}</p>
                @endforelse
            </div>

            <div class="card !p-0">
                <div class="flex items-center justify-between gap-2 border-b border-slate-200 px-5 py-3 dark:border-slate-800"><span class="font-bold">{{ __('الفروع') }}</span>
                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-branch", {})'>+ {{ __('فرع') }}</button></div>
                @forelse ($partner->branches as $br)
                    <div class="flex flex-wrap items-center gap-3 border-b border-slate-100 px-5 py-3 last:border-0 dark:border-slate-800">
                        <div class="min-w-0 flex-1"><div class="font-semibold">{{ $br->name }}</div>
                            <div class="text-xs text-slate-500">{{ collect([$br->city, $br->district, $br->address])->filter()->implode('، ') }}@if ($br->phone) · <span dir="ltr">{{ $br->phone }}</span>@endif</div>
                            <div class="text-xs {{ $br->located() ? 'text-slate-500' : 'font-semibold' }}">{{ $br->located() ? __('على الخريطة') : __('بلا موقع على الخريطة') }}</div></div>
                        <div class="flex gap-1.5">
                            <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-branch", {{ json_encode($br->only(["name", "city", "district", "address", "phone", "hours"]) + ["point[lat]" => $br->lat, "point[lng]" => $br->lng]) }}, {{ json_encode(route("discount-cards.network.branches.update", [$partner, $br])) }})'>{{ __('تعديل') }}</button>
                            <form method="POST" action="{{ route('discount-cards.network.branches.destroy', [$partner, $br]) }}" onsubmit="return confirm(@js(__('حذف الفرع؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('حذف') }}</button></form>
                        </div>
                    </div>
                @empty
                    <p class="px-5 py-8 text-center text-sm text-slate-500">{{ __('لا فروع بعد. الفرع بموقعه يظهر على الخريطة وفي «الأقرب مني».') }}</p>
                @endforelse
            </div>

            <div class="card !p-0">
                <div class="border-b border-slate-200 px-5 py-3 font-bold dark:border-slate-800">{{ __('آخر الاستخدامات') }}</div>
                <div class="overflow-x-auto"><table class="table w-full">
                    <thead><tr><th>{{ __('التاريخ') }}</th><th>{{ __('البطاقة') }}</th><th>{{ __('الميزة') }}</th><th class="text-end">{{ __('الفاتورة') }}</th><th class="text-end">{{ __('الخصم') }}</th></tr></thead>
                    <tbody>@forelse ($uses as $u)<tr @class(['opacity-50 line-through' => $u->voided_at])><td class="whitespace-nowrap tabular-nums" dir="ltr">{{ $u->created_at->timezone($tz)->format('Y-m-d H:i') }}</td><td><a href="{{ route('discount-cards.show', $u->card) }}" class="tabular-nums underline" dir="ltr">•••• {{ substr($u->card->number, -4) }}</a> <span class="text-xs text-slate-500">{{ $u->card->holder() }}</span></td><td>{{ $u->benefit?->title ?? '—' }}</td><td class="text-end tabular-nums">{{ number_format((float) $u->bill_amount, 2) }}</td><td class="text-end tabular-nums">{{ number_format((float) $u->discount_amount, 2) }}</td></tr>@empty<tr><td colspan="5" class="py-8 text-center text-slate-500">{{ __('لا استخدامات بعد.') }}</td></tr>@endforelse</tbody>
                </table></div>
            </div>
        </div>

        <div class="space-y-4">
            <div class="card space-y-3">
                <div class="flex items-center gap-3">@include('discount-public._logo', ['partner' => $partner, 'size' => 'size-14'])
                    <div class="min-w-0"><div class="font-bold">{{ $partner->name }}</div><div class="text-xs text-slate-500">{{ $partner->category?->name ?? __('بلا فئة') }}</div></div></div>
                @if ($partner->contact_name || $partner->phone)<div class="text-sm">{{ $partner->contact_name }} @if ($partner->phone)<span dir="ltr" class="text-slate-500">{{ $partner->phone }}</span>@endif</div>@endif
                @if ($partner->contract_ends_on)<div class="text-sm">{{ __('ينتهي العقد في :d', ['d' => $partner->contract_ends_on->format('Y-m-d')]) }}</div>@endif
            </div>
            <div class="card space-y-2">
                <div class="font-bold">{{ __('رابط التحقق للشريك') }}</div>
                <p class="text-xs text-slate-500">{{ __('يفتحه موظف الشريك من الجوال أو الكمبيوتر، ويُدخل رقم البطاقة أو يمسح رمزها، فيرى حالتها ومزاياها ويسجل الخصم. لا يحتاج حسابًا، فشاركه مع الشريك وحده.') }}</p>
                <input class="input text-xs" dir="ltr" value="{{ $verify }}" readonly onclick="this.select()" aria-label="{{ __('رابط التحقق للشريك') }}">
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" class="btn btn-ghost !py-1.5" onclick="navigator.clipboard.writeText(@js($verify)).then(() => toast(@js(__('نُسخ الرابط.')), 'success'))">{{ __('نسخ') }}</button>
                    @if ($wa)<a href="https://wa.me/{{ $wa }}?text={{ rawurlencode(__('رابط التحقق من بطاقات :n: :u', ['n' => \App\Services\DiscountCards::title($est), 'u' => $verify])) }}" target="_blank" rel="noopener" class="btn btn-ghost !py-1.5">{{ __('إرسال واتساب') }}</a>@endif
                    <form method="POST" action="{{ route('discount-cards.network.token', $partner) }}" onsubmit="return confirm(@js(__('إنشاء رابط جديد؟ يتوقف الرابط الحالي فورًا.')))">@csrf<button class="btn btn-ghost !py-1.5">{{ __('رابط جديد') }}</button></form>
                </div>
            </div>
        </div>
    </div>

    @include('discount-cards._partner-dialog', ['id' => 'dlg-partner-edit', 'action' => route('discount-cards.network.update', $partner), 'categories' => $categories, 'edit' => true])

    <x-form-dialog id="dlg-branch" :label="__('فرع')" :action="route('discount-cards.network.branches.store', $partner)" wide>
        <div><label class="label" for="br-name">{{ __('اسم الفرع') }}</label><input id="br-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="br-city">{{ __('المدينة') }}</label><input id="br-city" name="city" class="input" maxlength="60"></div>
        <div><label class="label" for="br-district">{{ __('الحي') }}</label><input id="br-district" name="district" class="input" maxlength="80"></div>
        <div><label class="label" for="br-phone">{{ __('الهاتف') }}</label><input id="br-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
        <div class="sm:col-span-2"><label class="label" for="br-address">{{ __('العنوان') }}</label><input id="br-address" name="address" class="input" maxlength="200"></div>
        <div class="sm:col-span-2"><label class="label" for="br-hours">{{ __('ساعات العمل') }}</label><input id="br-hours" name="hours" class="input" maxlength="120" placeholder="{{ __('مثل: يوميًا 9 ص – 11 م') }}"></div>
        <div class="sm:col-span-2"><p class="label">{{ __('الموقع على الخريطة') }}</p>@include('partials.place-picker', ['name' => 'point'])</div>
    </x-form-dialog>

    <x-form-dialog id="dlg-benefit" :label="__('ميزة')" :action="route('discount-cards.network.benefits.store', $partner)" wide tabs>
        <div class="fd-sec">{{ __('الميزة') }}</div>
        <div class="sm:col-span-2"><label class="label" for="bn-title">{{ __('العنوان') }}</label><input id="bn-title" name="title" class="input" required maxlength="120" placeholder="{{ __('مثل: خصم 20% على الكشف') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="bn-title-en">{{ __('العنوان بالإنجليزية') }}</label><input id="bn-title-en" name="title_en" class="input" dir="ltr" maxlength="120"></div>
        <div class="sm:col-span-2"><div class="label">{{ __('النوع') }}</div>
            <div class="flex flex-wrap gap-1.5">@foreach (\App\Models\DiscountBenefit::TYPES as $k => $l)<label class="chip cursor-pointer"><input type="radio" name="type" value="{{ $k }}" class="sr-only" required> {{ __($l) }}</label>@endforeach</div></div>
        <div data-when="type=percent,amount"><label class="label" for="bn-value">{{ __('القيمة') }}</label><input id="bn-value" name="value" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div data-when="type=percent"><label class="label" for="bn-max">{{ __('أقصى خصم') }} ({{ $cur }})</label><input id="bn-max" name="max_discount" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div><label class="label" for="bn-scope">{{ __('ينطبق على') }}</label><select id="bn-scope" name="scope" class="input" required>@foreach (\App\Models\DiscountBenefit::SCOPES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div data-when="scope=category,item"><label class="label" for="bn-scope-text">{{ __('القسم أو الصنف') }}</label><input id="bn-scope-text" name="scope_text" class="input" maxlength="150" placeholder="{{ __('مثل: النظارات الطبية') }}"></div>
        <div data-when="scope=item"><label class="label" for="bn-orig">{{ __('السعر قبل الخصم') }} ({{ $cur }})</label><input id="bn-orig" name="original_price" type="number" step="0.01" min="0" class="input tabular-nums"></div>

        <div class="fd-sec">{{ __('الشروط والحدود') }}</div>
        <div><label class="label" for="bn-min">{{ __('الحد الأدنى للفاتورة') }} ({{ $cur }})</label><input id="bn-min" name="min_spend" type="number" step="0.01" min="0" class="input tabular-nums"></div>
        <div></div>
        <div><label class="label" for="bn-limit">{{ __('عدد المرات للبطاقة') }}</label><input id="bn-limit" name="limit_count" type="number" min="1" max="1000" class="input tabular-nums" placeholder="{{ __('بلا حد') }}"></div>
        <div><label class="label" for="bn-period">{{ __('خلال') }}</label><select id="bn-period" name="limit_period" class="input"><option value="">—</option>@foreach (\App\Models\DiscountBenefit::PERIODS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="bn-start">{{ __('تبدأ في') }}</label><input id="bn-start" name="starts_on" type="date" class="input"></div>
        <div><label class="label" for="bn-end">{{ __('تنتهي في') }}</label><input id="bn-end" name="ends_on" type="date" class="input"></div>
        <div class="sm:col-span-2"><label class="label" for="bn-terms">{{ __('الشروط') }}</label><textarea id="bn-terms" name="terms" rows="2" class="input" maxlength="500" placeholder="{{ __('مثل: لا يُجمع مع عروض أخرى') }}"></textarea></div>
        @if ($plans->count() > 1)
            <div class="sm:col-span-2"><div class="label">{{ __('للخطط') }}</div><div class="flex flex-wrap gap-3">@foreach ($plans as $pl)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="plans[]" value="{{ $pl->public_id }}"> {{ $pl->name }}</label>@endforeach</div>
                <p class="mt-1 text-xs text-slate-500">{{ __('بلا اختيار = كل الخطط.') }}</p></div>
        @endif
        <div><label class="label" for="bn-sort">{{ __('الترتيب') }}</label><input id="bn-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('مفعّلة') }}</label>
    </x-form-dialog>
</x-layouts.app>
