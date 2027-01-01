@php
    use App\Support\SalesPolicy;
    // صفحة «البيع والسياسات» (TAS-2769): ملخص لكل قسم وزر تعديل يفتح نافذته، والفاتورة تُحرَّر في «الطباعة والقوالب»
    $s = $est->settings ?? [];
    $rules = ['allow_negative_stock' => (bool) ($s['allow_negative_stock'] ?? false), 'below_cost' => \App\Services\BelowCost::mode($est), 'cross_branch_payments' => (bool) ($s['cross_branch_payments'] ?? false)];
    // حالة التفعيل المحفوظة (لا المشروطة بالإضافة) حتى لا يُطفئها حفظ النافذة
    $scaleForm = collect($scale)->mapWithKeys(fn ($v, $k) => ["scale[$k]" => $v])->all() + ['scale[enabled]' => (bool) ($s['scale']['enabled'] ?? false)];
    $ret = $policy['returns'];
    $days = fn (?int $n, string $none) => $n === null ? __($none) : SalesPolicy::days($n);
    $row = fn (string $label, string $value) => '<div class="flex justify-between gap-3"><dt class="text-slate-500">'.e($label).'</dt><dd class="text-end font-medium">'.e($value).'</dd></div>';
    $edit = fn (string $dlg, array $values, string $url) => $isOwner ? '<button type="button" class="btn btn-ghost shrink-0 whitespace-nowrap !px-3 !py-1 text-sm" onclick=\'openForm('.e(json_encode($dlg)).', '.e(json_encode($values)).', '.e(json_encode($url)).')\'>'.e(__('تعديل')).'</button>' : '';
    // بلا نقطة بيع (TAS-3922): لا قسم «الدفع في نقطة البيع» ولا الطلب المسبق ولا أزرار الخصم و«تجاهل الكسور»، والكاشير «الموظف»
    $sellsPos = \App\Platform\PosControls::sellsPos(auth()->user()->establishment);
    $bnplRefund = fn (string $k) => ! $sellsPos && $k === 'any' ? __('أي طريقة رد يختارها الموظف') : __(SalesPolicy::BNPL_REFUNDS[$k]);
    $belowCostHint = fn (string $k, string $hint) => $sellsPos ? __($hint) : __(['allow' => 'يبيع الموظف بأي سعر دون تنبيه.', 'warn' => 'تظهر للموظف الخسارة قبل إصدار الفاتورة، ويتابع بعد تأكيدها.', 'block' => 'لا يبيع الموظف بخسارة، والمالك والمدير بلا حد خصم يتجاوزانه.'][$k] ?? $hint);
    $sections = array_filter([
        'rules' => __('قواعد البيع'), 'scale' => $scaleOn ? __('الميزان') : null, 'discount' => __('الخصم'), 'returns' => __('المرتجع والاستبدال'),
        'rounding' => __('التقريب'), 'pos' => $sellsPos ? __('الدفع في نقطة البيع') : null, 'warranty' => __('الضمان'), 'preorder' => $sellsPos ? __('الطلب المسبق') : null, 'numbering' => __('ترقيم المستندات'), 'day' => __('اليوم التجاري'), 'terms' => __('شروط الفاتورة'), 'store' => __('سياسات المتجر'),
    ]);
@endphp
<x-layouts.app :title="__('البيع والسياسات')">
    <x-slot:subtitle>{{ $sellsPos ? __('القواعد التي تطبقها نقطة البيع والخادم على كل فاتورة ومرتجع، والسياسات التي يراها العميل في الفاتورة والمتجر الإلكتروني.') : __('القواعد التي يطبقها النظام على كل فاتورة ومرتجع، والسياسات التي يراها العميل في الفاتورة والمتجر الإلكتروني.') }}</x-slot:subtitle>

    <div class="grid gap-6 lg:grid-cols-[13rem_1fr]">
        {{-- فهرس الأقسام --}}
        <nav class="hidden lg:block" aria-label="{{ __('الأقسام') }}">
            <ul class="sticky top-20 space-y-1 text-sm">
                @foreach ($sections as $k => $l)<li><a href="#{{ $k }}" class="block rounded-lg px-3 py-1.5 text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">{{ $l }}</a></li>@endforeach
            </ul>
        </nav>

        <div class="min-w-0 space-y-4">
            {{-- قواعد البيع --}}
            <section id="rules" class="card scroll-mt-20" data-policy="rules">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('قواعد البيع') }}</h2>{!! $edit('dlg-sales', $rules, route('manage.sales-settings')) !!}</div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('البيع بدون رصيد'), $rules['allow_negative_stock'] ? __('مسموح') : __('ممنوع')) !!}
                    {!! $row(__('البيع بأقل من التكلفة'), __(\App\Services\BelowCost::MODES[$rules['below_cost']][0])) !!}
                    {!! $row(__('تسديد ديون الفروع من الفروع'), $rules['cross_branch_payments'] ? __('مسموح') : __('كل فرع يسدد فواتيره')) !!}
                </dl>
            </section>

            @if ($scaleOn)
                <section id="scale" class="card scroll-mt-20" data-policy="scale">
                    <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('باركود الميزان') }} <span @class(['badge ms-1 align-middle', 'badge-good' => $scale['enabled'], 'bg-slate-100 text-slate-500 dark:bg-slate-800' => ! $scale['enabled']])>{{ $scale['enabled'] ? __('مفعّل') : __('غير مفعّل') }}</span></h2>{!! $edit('dlg-scale', $scaleForm, route('manage.sales-settings')) !!}</div>
                    <dl class="space-y-2 text-sm">
                        {!! $row(__('البادئة'), $scale['prefix']) !!}
                        {!! $row(__('خانات رقم الصنف'), (string) $scale['plu_digits']) !!}
                        {!! $row(__('الملصق يحمل'), __(\App\Support\ScaleBarcode::MODES[$scale['mode']] ?? $scale['mode'])) !!}
                    </dl>
                    <p class="mt-3 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('اربط الصنف الموزون برقمه في الميزان من نافذة الصنف («منتج موزون»)، فيُقرأ وزنه أو سعره من ملصق الميزان في نقطة البيع.'), __('اربط الصنف الموزون برقمه في الميزان من نافذة الصنف («منتج موزون»)، فيُقرأ وزنه أو سعره من ملصق الميزان عند البيع.')) }}</p>
                </section>
            @endif

            {{-- الخصم: سقف المنشأة فوق حد كل دور --}}
            <section id="discount" class="card scroll-mt-20" data-policy="discount">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('الخصم') }}</h2>{!! $edit('dlg-discount', ['discount_cap' => $policy['discount_cap']] + $policy['discounts'], route('sales-policies.update', 'discount')) !!}</div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('الحد الأعلى للخصم اليدوي في المنشأة'), $policy['discount_cap'] === null ? __('بلا حد (حد كل دور فقط)') : rtrim(rtrim(number_format($policy['discount_cap'], 2), '0'), '.').'%') !!}
                </dl>
                <x-platform-lock :lock="$locks['discount_cap'] ?? null" control="discount_cap" class="mt-2" />
                {{-- أزرار الخصم في نقطة البيع (TAS-3702) --}}
                @if ($sellsPos)
                <dl class="mt-3 space-y-2 text-sm" data-pos-discounts>
                    {!! $row(__('خصم السطر في نقطة البيع'), $policy['discounts']['line'] ? __('ظاهر') : __('مخفي')) !!}
                    {!! $row(__('خصم الفاتورة في نقطة البيع'), $policy['discounts']['invoice'] ? __('ظاهر') : __('مخفي')) !!}
                    {!! $row(__('كود الخصم في نقطة البيع'), $policy['discounts']['codes'] ? __('ظاهر') : __('مخفي')) !!}
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('يُطبَّق في الويب وتطبيق الموظف، ويرفض الخادم المخفي. أكواد الخصم تُنشأ من') }} <a href="{{ route('promotions.index') }}" class="font-semibold underline underline-offset-4">{{ __('العروض') }}</a>.</p>
                @endif
                <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-800">
                    <table class="w-full text-sm">
                        <thead><tr class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-900"><th class="px-3 py-2 text-start font-medium">{{ __('الدور') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('حد الدور') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الحد الفعلي') }}</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($roles as $role)
                                @php
                                    $canDiscount = in_array('discount', (array) $role->permissions, true);
                                    $own = $role->max_discount_percent === null ? null : (float) $role->max_discount_percent;
                                    $eff = ! $canDiscount ? 0.0 : ($policy['discount_cap'] === null ? $own : ($own === null ? $policy['discount_cap'] : min($own, $policy['discount_cap'])));
                                    $pct = fn (?float $v) => $v === null ? __('بلا حد') : rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
                                @endphp
                                <tr data-role-limit="{{ $role->id }}"><td class="px-3 py-2 font-medium">{{ ! $sellsPos && $role->name === 'كاشير' ? __('موظف المبيعات') : __($role->name) }}</td><td class="px-3 py-2 tabular-nums">{{ $canDiscount ? $pct($own) : __('لا يخصم') }}</td><td class="px-3 py-2 font-semibold tabular-nums">{{ $pct($eff) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('الخصم فوق الحد يحتاج موافقة مدير برمزه السري عند الدفع، ومالك المنشأة بلا حد.') }} @can('users')<a href="{{ route('roles.index') }}" class="underline">{{ __('حد كل دور في الأدوار والصلاحيات') }}</a>@endcan</p>
            </section>

            {{-- المرتجع والاستبدال --}}
            <section id="returns" class="card scroll-mt-20" data-policy="returns">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('المرتجع والاستبدال') }}</h2>{!! $edit('dlg-returns', $ret, route('sales-policies.update', 'returns')) !!}</div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('قبول المرتجع'), $ret['enabled'] ? __('يُقبل حسب المدة') : __('غير مقبول إلا بموافقة مدير')) !!}
                    @if ($ret['enabled'])
                        {!! $row(__('مدة الاسترجاع'), $days($ret['days'], 'بلا حد')) !!}
                        {!! $row(__('مدة الاستبدال'), $days($ret['exchange_days'] ?? $ret['days'], 'بلا حد')) !!}
                    @endif
                    {!! $row(__('رد فواتير تابي وتمارا'), $bnplRefund($ret['bnpl_refund'])) !!}
                    {!! $row(__('الطباعة على الفاتورة'), $ret['print'] ? __('تُطبع ضمن شروط الفاتورة') : __('لا تُطبع')) !!}
                </dl>
                <p class="mt-3 rounded-xl bg-slate-50 p-3 text-sm leading-6 dark:bg-slate-900" data-returns-text>{{ SalesPolicy::returnsText($est) }}</p>
                <p class="mt-2 text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('تُطبَّق المدة في نقطة البيع وصفحة الفاتورة: بعد انتهائها يحتاج المرتجع مستخدمًا له صلاحية الموافقة.'), __('تُطبَّق المدة في صفحة الفاتورة: بعد انتهائها يحتاج المرتجع مستخدمًا له صلاحية الموافقة.')) }}</p>
            </section>

            {{-- التقريب --}}
            <section id="rounding" class="card scroll-mt-20" data-policy="rounding">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('التقريب') }}</h2>@if ($sellsPos){!! $edit('dlg-rounding', $policy['rounding'], route('sales-policies.update', 'rounding')) !!}@endif</div>
                <dl class="space-y-2 text-sm">
                    @if ($sellsPos)
                    {!! $row(__('زر «تجاهل الكسور» في نقطة البيع'), $policy['rounding']['fraction'] ? __('ظاهر').' · '.__(SalesPolicy::ROUNDING_STEPS[$policy['rounding']['step']]) : __('مخفي')) !!}
                    @endif
                    {!! $row(__('تقريب الأسطر والضريبة'), __('إلى هللتين لكل سطر (ثابت)')) !!}
                </dl>
                @if ($sellsPos)<p class="mt-2 text-xs text-slate-500">{{ __('تجاهل الكسور يحذف الهللات من إجمالي الفاتورة بخصم مسجَّل عليها، فتبقى الفاتورة والضريبة صحيحتين.') }}</p>@endif
            </section>

            @if ($sellsPos)
            {{-- الدفع في نقطة البيع (TAS-2900، TAS-2889): الطرق التي تظهر للكاشير، وتنبيه الدفع بلا عميل --}}
            @php $pos = $policy['pos']; @endphp
            <section id="pos" class="card scroll-mt-20" data-policy="pos">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('الدفع في نقطة البيع') }}</h2>{!! $edit('dlg-pos', $pos, route('sales-policies.update', 'pos')) !!}</div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('«على الحساب» (البيع الآجل لعميل)'), $pos['credit'] ? __('ظاهر') : __('مخفي')) !!}
                    {!! $row(__('مدة السداد الافتراضية للبيع على الحساب'), $pos['credit_days'] ? __(':n يومًا', ['n' => $pos['credit_days']]) : __('يوم الفاتورة')) !!}
                    @if ($locks['credit'] ?? null)<x-platform-lock :lock="$locks['credit']" control="credit" />@endif
                    {!! $row(__('«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)'), $pos['bnpl'] ? __('ظاهر') : __('مخفي')) !!}
                    @if ($locks['bnpl'] ?? null)<x-platform-lock :lock="$locks['bnpl']" control="bnpl" />@endif
                    {!! $row(__('عدّ النقد بالفئات عند إغلاق الوردية'), $pos['shift_denominations'] ? __('إجباري') : __('اختياري')) !!}
                    {!! $row(__('القفل التلقائي بعد الخمول'), $pos['lock_minutes'] ? __(':n دقيقة', ['n' => $pos['lock_minutes']]) : __('لا يُقفل')) !!}
                    {!! $row(__('تنبيه الدفع بلا عميل'), $pos['customer_prompt'] === 'above' ? __('للفواتير من :x', ['x' => number_format($pos['customer_prompt_min'] ?? 0, 2)]) : __(SalesPolicy::CUSTOMER_PROMPTS[$pos['customer_prompt']])) !!}
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('الطريقة المخفية لا تظهر في نافذة الدفع، ويرفضها الخادم كذلك. ويبقى العميل إجباريًا حين يلزم: على الحساب، ورصيد العميل، ونقاط الولاء.') }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ __('على الحساب دين على العميل بتاريخ استحقاق يُتابَع في «أعمار الديون». أما تابي وتمارا فتحوّلان المبلغ إليك، فالذمة عليهما لا على العميل.') }}</p>
            </section>
            @endif

            {{-- ترقيم المستندات (TAS-3280): بادئة كل نوع وخاناته ورقمه التالي --}}
            @php $numForm = collect($numbering)->flatMap(fn ($n, $t) => [...(in_array($t, \App\Support\DocumentNumber::REGISTER_SERIES, true) ? [] : ["numbering[$t][prefix]" => $n['prefix']]), "numbering[$t][digits]" => $n['digits']])->all(); @endphp
            <section id="numbering" class="card scroll-mt-20" data-policy="numbering">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('ترقيم المستندات') }}</h2>{!! $edit('dlg-numbering', $numForm, route('sales-policies.update', 'numbering')) !!}</div>
                <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                    @foreach ($numbering as $t => $n)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __(\App\Support\DocumentNumber::CONFIGURABLE[$t]) }}</dt><dd class="text-end font-medium" dir="ltr" data-next="{{ $t }}">{{ $n['example'] }}</dd></div>
                    @endforeach
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('الرقم المعروض هو الذي سيصدر للمستند التالي. ويُضاف رمز الفرع بعد البادئة، فلكل فرع تسلسله. ولا ينزل الرقم التالي عن آخر رقم صدر، حتى لا يتكرر رقم.') }}@if ($sellsPos) {{ __('وفاتورة المبيعات أرقام فقط: رقم الصندوق ثم تسلسله، متصلًا ودون اتصال.') }}@else {{ __('وفاتورة المبيعات أرقام فقط بلا حروف.') }}@endif</p>
            </section>

            {{-- بداية اليوم التجاري (TAS-3280): للمطاعم التي تعمل بعد منتصف الليل --}}
            <section id="day" class="card scroll-mt-20" data-policy="day">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('اليوم التجاري') }}</h2>{!! $edit('dlg-day', $policy['day'], route('sales-policies.update', 'day')) !!}</div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('بداية اليوم التجاري'), $policy['day']['start'] ? sprintf('%02d:00', $policy['day']['start']) : __('منتصف الليل (00:00)')) !!}
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('ما يُباع قبل هذه الساعة يُحسب على اليوم السابق في لوحة التحكم والتقارير وفواتير «اليوم» ورقم طلب المطعم اليومي. الإقرار الضريبي والقيود المحاسبية تبقى بالتاريخ الفعلي.') }}</p>
            </section>

            {{-- الطلب المسبق من نقطة البيع (TAS-3661) --}}
            @if ($sellsPos)
            <section id="preorder" class="card scroll-mt-20" data-policy="preorder">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('الطلب المسبق') }}</h2><div class="flex shrink-0 gap-2"><a href="{{ route('purchase-requests.index', ['tab' => 'customer']) }}" class="btn btn-ghost shrink-0 whitespace-nowrap !px-3 !py-1 text-sm">{{ __('طلبات العملاء') }}</a>{!! $edit('dlg-preorder', $policy['preorder'], route('sales-policies.update', 'preorder')) !!}</div></div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('مصدر الصنف'), __(SalesPolicy::PREORDER_ROUTES[$policy['preorder']['route']])) !!}
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('حين لا يتوفر الصنف يسجّل الكاشير طلبًا مسبقًا للعميل أو لتغذية المستودع، ويعطي العميل إيصالًا برقم الطلب. والعربون يقبضه من يملك صلاحية القبض من صفحة الطلب، ويُخصم عند الاستلام في نقطة البيع.') }}</p>
            </section>
            @endif

            {{-- الضمان --}}
            <section id="warranty" class="card scroll-mt-20" data-policy="warranty">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('الضمان') }}</h2><div class="flex shrink-0 gap-2">@if ($warrantyOn)<a href="{{ route('warranty.index') }}" class="btn btn-ghost shrink-0 whitespace-nowrap !px-3 !py-1 text-sm">{{ __('الضمانات') }}</a>@endif{!! $edit('dlg-warranty', $policy['warranty'], route('sales-policies.update', 'warranty')) !!}</div></div>
                <dl class="space-y-2 text-sm">
                    {!! $row(__('إضافة الضمانات'), $warrantyOn ? __('مفعّلة') : __('غير مفعّلة')) !!}
                    {!! $row(__('أصناف لها ضمان'), (string) $warrantyProducts) !!}
                    {!! $row(__('سياسة الضمان للعملاء'), $policy['store']['warranty'] ? __('مكتوبة') : __('غير مكتوبة')) !!}
                    {!! $row(__('مدة الضمان بعد المطالبة'), __(SalesPolicy::WARRANTY_CLAIM_TERMS[$policy['warranty']['claim_term']])) !!}
                </dl>
                <p class="mt-2 text-xs text-slate-500">{{ __('مدة الضمان وجهته (المحل أو الوكيل) وشروطه لكل صنف من نافذة الصنف، وتُطبع مع سطره في الفاتورة. وسياسة الضمان العامة تُكتب في «سياسات المتجر».') }}</p>
            </section>

            {{-- شروط الفاتورة: ملخص، والتحرير في «الطباعة والقوالب» --}}
            <section id="terms" class="card scroll-mt-20" data-policy="terms">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('الشروط والأحكام على الفاتورة') }}</h2><a href="{{ route('print-templates.index') }}#tab-content" class="btn btn-ghost shrink-0 whitespace-nowrap !px-3 !py-1 text-sm">{{ __('تعديل الشروط') }}</a></div>
                @if ($terms['terms'] || $ret['print'])
                    <ol class="list-decimal space-y-1.5 ps-5 text-sm">
                        @foreach ($terms['terms'] as $t)<li>@if ($t['title'])<span class="font-semibold">{{ $t['title'] }}:</span> @endif{{ $t['text'] }}</li>@endforeach
                        @if ($term = SalesPolicy::invoiceTerm($est))<li class="text-slate-600 dark:text-slate-300"><span class="font-semibold">{{ $term['title'] }}:</span> {{ $term['text'] }} <span class="text-xs text-slate-400">({{ __('من سياسة المرتجع') }})</span></li>@endif
                    </ol>
                    <p class="mt-2 text-xs text-slate-500">{{ __('مكان الطباعة: :place', ['place' => __(\App\Support\InvoiceTerms::POSITIONS[$terms['position']])]) }}</p>
                @else
                    <p class="text-sm text-slate-500">{{ __('لا توجد شروط على الفاتورة بعد. أضف بنود الاستبدال والاسترجاع والضمان من «الطباعة والقوالب»، أو اطبع سياسة المرتجع من قسمها هنا.') }}</p>
                @endif
            </section>

            {{-- سياسات المتجر الإلكتروني --}}
            <section id="store" class="card scroll-mt-20" data-policy="store">
                <div class="mb-3 flex items-center justify-between gap-2"><h2 class="text-lg font-bold">{{ __('سياسات المتجر') }}</h2>{!! $edit('dlg-store-policies', $policy['store'], route('sales-policies.update', 'store')) !!}</div>
                @unless ($storeOn)<p class="mb-3 text-sm text-slate-500">{{ __('تظهر في المتجر الإلكتروني حين تُفعَّل إضافته.') }}</p>@endunless
                <dl class="space-y-2 text-sm">
                    {!! $row(__('صفحة «السياسات» في المتجر'), $policy['store']['show'] ? __('ظاهرة') : __('مخفية')) !!}
                    {!! $row(__('المرتجع والاستبدال'), __('من قسم المرتجع')) !!}
                    @foreach (SalesPolicy::STORE_TEXTS as $k => [$label])
                        {!! $row(__($label), $policy['store'][$k] ? \Illuminate\Support\Str::limit($policy['store'][$k], 60) : __('غير مكتوبة')) !!}
                    @endforeach
                </dl>
            </section>
        </div>
    </div>

    <x-form-dialog id="dlg-sales" :label="__('قواعد البيع')" :action="route('manage.sales-settings')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="allow_negative_stock" value="0"><input type="checkbox" name="allow_negative_stock" value="1"><span><span class="block font-medium">{{ __('السماح بالبيع بدون رصيد') }}</span><span class="text-xs text-slate-500">{{ __('يمكن أن ينخفض الرصيد إلى ما دون الصفر حتى وصول المشتريات') }}</span></span></label>
        <fieldset class="space-y-2 sm:col-span-2" data-below-cost>
            <legend class="label">{{ __('البيع بأقل من التكلفة') }}</legend>
            <p class="-mt-1 mb-1 text-xs text-slate-500">{{ __('يُقارن سعر الصنف بعد الخصم وبدون الضريبة بتكلفته. البيع بسعر التكلفة نفسه ليس خسارة ولا يُنبَّه عليه.') }}</p>
            <div class="grid gap-2 sm:grid-cols-3">
                @foreach (\App\Services\BelowCost::MODES as $k => [$label, $hint])
                    <label class="fd-check"><input type="radio" name="below_cost" value="{{ $k }}"><span><span class="block font-medium">{{ __($label) }}</span><span class="text-xs text-slate-500">{{ $belowCostHint($k, $hint) }}</span></span></label>
                @endforeach
            </div>
        </fieldset>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="cross_branch_payments" value="0"><input type="checkbox" name="cross_branch_payments" value="1"><span><span class="block font-medium">{{ __('السماح بتسديد ديون الفروع من الفروع') }}</span><span class="text-xs text-slate-500">{{ \App\Platform\PosControls::words(__('سند القبض أو الصرف في فرع يسدد فواتير الطرف في الفروع الأخرى. بدونه يسدد فواتير فرع الصندوق فقط، والباقي دفعة على الحساب.'), __('سند القبض أو الصرف في فرع يسدد فواتير الطرف في الفروع الأخرى. بدونه يسدد فواتير فرع السند فقط، والباقي دفعة على الحساب.')) }}</span></span></label>
    </x-form-dialog>

    @if ($scaleOn)
        <x-form-dialog id="dlg-scale" :label="__('إعدادات الميزان')" :action="route('manage.sales-settings')">
            <label class="fd-check sm:col-span-2"><input type="hidden" name="scale[enabled]" value="0"><input type="checkbox" name="scale[enabled]" value="1"><span><span class="block font-medium">{{ __('قراءة باركود الميزان') }}</span><span class="text-xs text-slate-500">{{ __('ملصق الميزان (13 رقم): البادئة + رقم الصنف + الوزن أو السعر + رقم تحقق') }}</span></span></label>
            <div><label class="label">{{ __('بادئة الباركود') }}</label><input name="scale[prefix]" class="input" dir="ltr" inputmode="numeric" maxlength="2" placeholder="2"></div>
            <div><label class="label">{{ __('خانات رقم الصنف') }}</label><select name="scale[plu_digits]" class="input"><option value="4">4</option><option value="5">5</option><option value="6">6</option></select></div>
            <div><label class="label">{{ __('الملصق يحمل') }}</label><select name="scale[mode]" class="input">@foreach (\App\Support\ScaleBarcode::MODES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        </x-form-dialog>
    @endif

    <x-form-dialog id="dlg-discount" :label="__('الخصم')" :action="route('sales-policies.update', 'discount')" :hint="\App\Platform\PosControls::words(__('سقف واحد لكل المستخدمين فوق حد أدوارهم. اتركه فارغًا ليبقى حد كل دور وحده. وتحته أزرار الخصم الظاهرة في نقطة البيع.'), __('سقف واحد لكل المستخدمين فوق حد أدوارهم. اتركه فارغًا ليبقى حد كل دور وحده.'))">
        <div class="sm:col-span-2"><label class="label">{{ __('الحد الأعلى للخصم اليدوي (%)') }}</label><input name="discount_cap" type="number" class="input" min="0" max="100" step="0.01" inputmode="decimal" placeholder="{{ __('بلا حد') }}" @disabled($locks['discount_cap'] ?? null)>
            <x-platform-lock :lock="$locks['discount_cap'] ?? null" control="discount_cap" class="mt-1" /></div>
        {{-- أزرار نقطة البيع: بلا نقطة بيع لا تُرسل فيبقى المحفوظ --}}
        @if ($sellsPos)
        <label class="fd-check sm:col-span-2"><input type="hidden" name="line" value="0"><input type="checkbox" name="line" value="1"><span><span class="block font-medium">{{ __('خصم السطر') }}</span><span class="text-xs text-slate-500">{{ __('زر «+ خصم» على كل صنف في السلة') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="invoice" value="0"><input type="checkbox" name="invoice" value="1"><span><span class="block font-medium">{{ __('خصم الفاتورة') }}</span><span class="text-xs text-slate-500">{{ __('نسبة أو مبلغ على الفاتورة كاملة يتوزع على أصنافها') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="codes" value="0"><input type="checkbox" name="codes" value="1"><span><span class="block font-medium">{{ __('كود الخصم') }}</span><span class="text-xs text-slate-500">{{ __('يُدخله الكاشير من السلة أو نافذة الدفع، ويتحقق منه الخادم') }}</span></span></label>
        @endif
    </x-form-dialog>

    <x-form-dialog id="dlg-returns" :label="__('المرتجع والاستبدال')" :action="route('sales-policies.update', 'returns')" wide :hint="__('اترك المدة فارغة لتكون بلا حد. ومدة الاستبدال الفارغة تساوي مدة الاسترجاع.')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"><span><span class="block font-medium">{{ __('قبول المرتجع') }}</span><span class="text-xs text-slate-500">{{ __('بدونه يحتاج كل مرتجع موافقة مدير') }}</span></span></label>
        <div><label class="label">{{ __('مدة الاسترجاع (أيام)') }}</label><input name="days" type="number" class="input" min="0" max="365" inputmode="numeric" placeholder="{{ __('بلا حد') }}"></div>
        <div><label class="label">{{ __('مدة الاستبدال (أيام)') }}</label><input name="exchange_days" type="number" class="input" min="0" max="365" inputmode="numeric" placeholder="{{ __('مثل مدة الاسترجاع') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="ret-bnpl">{{ __('رد فواتير تابي وتمارا') }}</label><select id="ret-bnpl" name="bnpl_refund" class="input">@foreach (SalesPolicy::BNPL_REFUNDS as $k => $l)<option value="{{ $k }}">{{ $bnplRefund($k) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('العميل يقسّط المبلغ عند المزود، ورده عبر المزود يخفّض أقساطه. ورابط الدفع يُسترد آليًا، والدفعة المسجَّلة يدويًا تستردها من بوابة المزود.') }}</p></div>
        {{-- تفاصيل سياسة المتجر (TAS-3778): تدخل في نص السياسة على صفحة المتجر والفاتورة --}}
        <div><label class="label" for="ret-fee">{{ __('رسوم الاسترجاع') }}</label>
            <div class="flex gap-2"><input id="ret-fee" name="fee" type="number" class="input" min="0" step="0.01" dir="ltr" placeholder="{{ __('بلا رسوم') }}">
                <select name="fee_type" class="input !w-auto" aria-label="{{ __('نوع الرسوم') }}"><option value="fixed">{{ __('ريال') }}</option><option value="percent">%</option></select></div></div>
        <div><label class="label" for="ret-ship">{{ __('شحن المرتجع') }}</label><select id="ret-ship" name="shipping" class="input"><option value="">{{ __('لا يُذكر') }}</option>@foreach (SalesPolicy::RETURN_SHIPPING as $k => [$l])<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="ret-refund">{{ __('رد المبلغ خلال (أيام)') }}</label><input id="ret-refund" name="refund_days" type="number" class="input" min="1" max="90" inputmode="numeric" placeholder="{{ __('لا يُذكر') }}"></div>
        <div class="sm:col-span-2"><label class="label">{{ __('الشروط') }}</label><textarea name="conditions" class="input" rows="3" maxlength="600" placeholder="{{ __('مثل: أن يكون المنتج بحالته الأصلية وبتغليفه مع الفاتورة. ولا تُسترجع العطور المفتوحة.') }}"></textarea></div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="print" value="0"><input type="checkbox" name="print" value="1"><span><span class="block font-medium">{{ __('طباعة السياسة على الفاتورة') }}</span><span class="text-xs text-slate-500">{{ __('تُضاف بندًا في آخر شروط الفاتورة') }}</span></span></label>
    </x-form-dialog>

    <x-form-dialog id="dlg-numbering" :label="__('ترقيم المستندات')" :action="route('sales-policies.update', 'numbering')" wide :hint="__('البادئة أحرف إنجليزية أو أرقام (حتى 6). واترك «ابدأ من» فارغًا ليكمل الترقيم من حيث وصل.')">
        @foreach (\App\Support\DocumentNumber::CONFIGURABLE as $t => $l)
            <fieldset class="rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                <legend class="px-1 text-sm font-medium">{{ __($l) }}</legend>
                <div class="grid grid-cols-3 gap-2">
                    @if (in_array($t, \App\Support\DocumentNumber::REGISTER_SERIES, true))
                    <div><span class="text-xs text-slate-500">{{ __('الشكل') }}</span><p class="input flex items-center text-slate-500" dir="ltr">1-{{ str_repeat('0', 3) }}…</p></div>
                    @else
                    <div><label class="text-xs text-slate-500" for="num-{{ $t }}-p">{{ __('البادئة') }}</label><input id="num-{{ $t }}-p" name="numbering[{{ $t }}][prefix]" class="input uppercase" dir="ltr" required maxlength="6" pattern="[A-Za-z0-9]{1,6}" aria-label="{{ __('بادئة :doc', ['doc' => __($l)]) }}"></div>
                    @endif
                    <div><label class="text-xs text-slate-500" for="num-{{ $t }}-d">{{ __('عدد الخانات') }}</label><select id="num-{{ $t }}-d" name="numbering[{{ $t }}][digits]" class="input" dir="ltr" required aria-label="{{ __('خانات :doc', ['doc' => __($l)]) }}">@foreach (\App\Support\DocumentNumber::DIGITS as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select></div>
                    <div><label class="text-xs text-slate-500" for="num-{{ $t }}-s">{{ __('ابدأ من') }}</label><input id="num-{{ $t }}-s" name="numbering[{{ $t }}][start]" type="number" class="input" dir="ltr" min="1" max="999999999" inputmode="numeric" placeholder="{{ $numbering[$t]['next'] }}" aria-label="{{ __('بداية :doc', ['doc' => __($l)]) }}"></div>
                </div>
            </fieldset>
        @endforeach
    </x-form-dialog>

    @if ($sellsPos)
    <x-form-dialog id="dlg-preorder" :label="__('الطلب المسبق')" :action="route('sales-policies.update', 'preorder')" :hint="__('من أين يُوفَّر الصنف الذي يطلبه الكاشير لعميل أو للمستودع.')">
        <fieldset class="grid gap-2 sm:col-span-2">
            <legend class="label">{{ __('مصدر الصنف') }}</legend>
            @foreach (SalesPolicy::PREORDER_ROUTES as $k => $l)
                <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="route" value="{{ $k }}" class="mt-0.5" required><span><b class="block">{{ __($l) }}</b><span class="text-xs text-slate-500">{{ __(['purchasing' => 'يصل الطلب مسؤولَ المشتريات، فيطلبه من المورد بأمر شراء، أو من فرع آخر بطلب تحويل.', 'branch_first' => 'يُرسل طلب تحويل فورًا إلى الفرع الذي فيه أكبر كمية متاحة، وإن لم تتوفر في أي فرع وصل مسؤولَ المشتريات.'][$k]) }}</span></span></label>
            @endforeach
        </fieldset>
    </x-form-dialog>
    @endif
    <x-form-dialog id="dlg-warranty" :label="__('الضمان')" :action="route('sales-policies.update', 'warranty')" :hint="__('حين يرجع العميل بجهاز تعطل وضمانه سارٍ، فيُصلَح أو يُستبدل.')">
        <fieldset class="grid gap-2 sm:col-span-2">
            <legend class="label">{{ __('مدة الضمان بعد المطالبة') }}</legend>
            @foreach (SalesPolicy::WARRANTY_CLAIM_TERMS as $k => $l)
                <label class="flex cursor-pointer items-start gap-2 rounded-xl border border-slate-200 p-3 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="radio" name="claim_term" value="{{ $k }}" class="mt-0.5" required><span><b class="block">{{ __($l) }}</b><span class="text-xs text-slate-500">{{ __(['ask' => 'تظهر للموظف الطريقتان في نافذة المطالبة، فيختار المناسب لكل حالة.', 'restart' => 'مثال: ضمان سنة تعطل بعد ثلاثة أشهر، فيصير الضمان سنة كاملة من يوم المطالبة.', 'continue' => 'مثال: ضمان سنة تعطل بعد ثلاثة أشهر، فيبقى له تسعة أشهر حتى التاريخ الأصلي.'][$k]) }}</span></span></label>
            @endforeach
        </fieldset>
    </x-form-dialog>

    <x-form-dialog id="dlg-day" :label="__('اليوم التجاري')" :action="route('sales-policies.update', 'day')">
        <div class="sm:col-span-2"><label class="label" for="day-start">{{ __('بداية اليوم التجاري') }}</label><select id="day-start" name="start" class="input" dir="ltr" required>@foreach (\App\Support\BusinessDay::HOURS as $h)<option value="{{ $h }}">{{ $h ? sprintf('%02d:00', $h) : __('منتصف الليل (00:00)') }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('مثال: إن بدأ اليوم 04:00 فالفاتورة الصادرة 02:30 فجرًا تُحسب على مبيعات أمس.') }}</p></div>
    </x-form-dialog>

    @if ($sellsPos)
    <x-form-dialog id="dlg-rounding" :label="__('التقريب')" :action="route('sales-policies.update', 'rounding')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="fraction" value="0"><input type="checkbox" name="fraction" value="1"><span><span class="block font-medium">{{ __('إظهار زر «تجاهل الكسور» في نقطة البيع') }}</span><span class="text-xs text-slate-500">{{ __('يحذف الهللات من الإجمالي بخصم مسجَّل') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label" for="rnd-step">{{ __('التقريب') }}</label><select id="rnd-step" name="step" class="input">@foreach (SalesPolicy::ROUNDING_STEPS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('مثال لإجمالي 47.80: إلى أقرب 1 يصير 47، وإلى أقرب 0.50 يصير 47.50، وإلى أقرب 0.25 يصير 47.75.') }}</p></div>
    </x-form-dialog>
    @endif

    @if ($sellsPos)
    <x-form-dialog id="dlg-pos" :label="__('الدفع في نقطة البيع')" :action="route('sales-policies.update', 'pos')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="credit" value="0"><input type="checkbox" name="credit" value="1" @disabled($locks['credit'] ?? null)><span><span class="block font-medium">{{ __('إظهار «على الحساب»') }}</span><span class="text-xs text-slate-500">{{ __('يُسجَّل المبلغ دينًا على العميل المختار') }}</span><x-platform-lock :lock="$locks['credit'] ?? null" control="credit" class="mt-1" /></span></label>
        <div class="sm:col-span-2"><label class="label" for="pos-credit-days">{{ __('مدة السداد الافتراضية للبيع على الحساب (أيام)') }}</label><input id="pos-credit-days" name="credit_days" type="number" class="input" min="0" max="365" inputmode="numeric" placeholder="{{ __('مثل 30') }}"><p class="mt-1 text-xs text-slate-500">{{ __('للعميل الذي ليس في ملفه مدة سداد. يظهر تاريخ الاستحقاق في نافذة الدفع ويعدّله الكاشير. فارغ = يوم الفاتورة.') }}</p></div>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="bnpl" value="0"><input type="checkbox" name="bnpl" value="1" @disabled($locks['bnpl'] ?? null)><span><span class="block font-medium">{{ __('إظهار «اشترِ الآن وادفع لاحقًا»') }}</span><span class="text-xs text-slate-500">{{ __('تابي وتمارا: تحوّل الجهة المبلغ إليك، والعميل يقسّطه عندها') }}</span><x-platform-lock :lock="$locks['bnpl'] ?? null" control="bnpl" class="mt-1" /></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="shift_denominations" value="0"><input type="checkbox" name="shift_denominations" value="1"><span><span class="block font-medium">{{ __('عدّ النقد بالفئات عند إغلاق الوردية') }}</span><span class="text-xs text-slate-500">{{ __('يعدّ الكاشير كل فئة (500، 100، 50…) بدل كتابة المجموع فقط، في الويب وتطبيق الموظف') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label" for="pos-lock">{{ __('القفل التلقائي بعد الخمول') }}</label><select id="pos-lock" name="lock_minutes" class="input">@foreach (SalesPolicy::LOCK_MINUTES as $m)<option value="{{ $m }}">{{ $m ? __(':n دقيقة', ['n' => $m]) : __('لا يُقفل') }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">{{ __('تُقفل نقطة البيع على الويب إن لم يلمسها أحد هذه المدة، ويفتحها المستخدم نفسه برمزه السري (أو كلمة مروره إن لم يكن له رمز). السلة تبقى كما هي.') }}</p></div>
        <div><label class="label">{{ __('تنبيه الدفع بلا عميل') }}</label><select name="customer_prompt" class="input" required>@foreach (SalesPolicy::CUSTOMER_PROMPTS as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label">{{ __('من مبلغ') }}</label><input name="customer_prompt_min" type="number" class="input" min="0" step="0.01" inputmode="decimal" placeholder="{{ __('مثل 1000') }}"></div>
    </x-form-dialog>
    @endif

    <x-form-dialog id="dlg-store-policies" :label="__('سياسات المتجر')" :action="route('sales-policies.update', 'store')" wide :hint="__('تظهر في صفحة «السياسات» بالمتجر الإلكتروني، ومعها سياسة المرتجع والاستبدال.')">
        <label class="fd-check sm:col-span-2"><input type="hidden" name="show" value="0"><input type="checkbox" name="show" value="1"><span><span class="block font-medium">{{ __('إظهار صفحة «السياسات» في المتجر') }}</span></span></label>
        @foreach (SalesPolicy::STORE_TEXTS as $k => [$label, $example])
            <div class="sm:col-span-2"><label class="label">{{ __($label) }}</label><textarea name="{{ $k }}" class="input" rows="3" maxlength="2000" placeholder="{{ __($example) }}"></textarea></div>
        @endforeach
    </x-form-dialog>
</x-layouts.app>
