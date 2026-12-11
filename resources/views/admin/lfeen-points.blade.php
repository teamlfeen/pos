<x-layouts.admin title="نقاط لفين" subtitle="برنامج نقاط على مستوى المنصة: يكسبها العميل بحسابه الموحّد في أي متجر مشارك، ويستبدلها في أي متجر مشارك، وتُسوّى الفروق مع المتاجر شهريًا.">
    @php
        $num = fn ($v, $d = 2) => number_format((float) $v, $d);
        $issued = (int) ($month->get('earn')->points ?? 0) + (int) ($month->get('reverse')->points ?? 0);
        $redeemed = -((int) ($month->get('redeem')->points ?? 0) + (int) ($month->get('refund')->points ?? 0));
        $selected = array_map('intval', old('store_ids', $settings['store_ids']));
    @endphp

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4" data-lfeen-points-stats>
        <x-stat :label="__('حالة البرنامج')" :value="$settings['enabled'] ? __('مفعّل') : __('معطّل')" :hint="$settings['stores'] === 'all' ? __('كل المتاجر') : __(':n متجر مشارك', ['n' => count($settings['store_ids'])])" :tone="$settings['enabled'] ? 'good' : null" />
        <x-stat :label="__('عملاء لديهم نقاط')" :value="number_format($members)" />
        <x-stat :label="__('النقاط القائمة')" :value="number_format($outstanding)" :hint="__('قيمتها :amount ريال', ['amount' => $num($outstanding * (float) $settings['point_value'])])" />
        <x-stat :label="__('هذا الشهر')" :value="number_format($issued)" :hint="__('مُنحت، واستُبدلت :n', ['n' => number_format($redeemed)])" />
    </div>

    <form method="POST" action="{{ route('admin.lfeen-points.update') }}" class="card mt-5 space-y-5" data-lfeen-points-form>
        @csrf @method('PUT')
        <label class="fd-check"><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings['enabled'])) data-lfeen-points-enabled><span class="font-bold">{{ __('تفعيل نقاط لفين') }}</span></label>
        <p class="text-xs text-slate-500">{{ __('حين يُعطَّل البرنامج لا يكسب العميل نقاطًا ولا يستبدلها، ولا تظهر في نقطة البيع ولا في المتجر ولا في «محفظتي». والأرصدة القائمة تبقى محفوظة.') }}</p>

        <div>
            <h2 class="font-bold">{{ __('الكسب والاستبدال') }}</h2>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="label" for="lp-earn">{{ __('النقاط لكل ريال') }}</label>
                    <input id="lp-earn" name="earn_rate" type="number" step="0.01" min="0" class="input" value="{{ old('earn_rate', $settings['earn_rate']) }}" required>
                    <p class="mt-1 text-xs text-slate-500">{{ __('على المبلغ المدفوع بعد الخصم، بغير النقاط والكاش باك.') }}</p>
                </div>
                <div>
                    <label class="label" for="lp-value">{{ __('قيمة النقطة') }}</label>
                    <div class="flex items-center gap-2"><input id="lp-value" name="point_value" type="number" step="0.0001" min="0.0001" class="input" value="{{ old('point_value', $settings['point_value']) }}" required><x-sar /></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('ما تساويه النقطة عند الاستبدال، وتدفعه لفين للمتجر الذي استُبدلت عنده.') }}</p>
                </div>
                <div>
                    <label class="label" for="lp-fee">{{ __('رسوم المنح على المتجر') }}</label>
                    <div class="flex items-center gap-2"><input id="lp-fee" name="issue_fee" type="number" step="0.0001" min="0" class="input" value="{{ old('issue_fee', $settings['issue_fee']) }}" required><x-sar /></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('ما يدفعه المتجر عن كل نقطة يمنحها لعملائه.') }}</p>
                </div>
                <div>
                    <label class="label" for="lp-min">{{ __('أقل رصيد للاستبدال') }}</label>
                    <input id="lp-min" name="min_redeem" type="number" step="1" min="0" class="input" value="{{ old('min_redeem', $settings['min_redeem']) }}" required>
                </div>
                <div>
                    <label class="label" for="lp-pct">{{ __('أعلى نسبة من الفاتورة') }}</label>
                    <div class="flex items-center gap-2"><input id="lp-pct" name="max_redeem_pct" type="number" step="1" min="1" max="100" class="input" value="{{ old('max_redeem_pct', $settings['max_redeem_pct']) }}" required><span class="text-slate-500">%</span></div>
                </div>
                <div>
                    <label class="label" for="lp-exp">{{ __('مدة الصلاحية') }}</label>
                    <div class="flex items-center gap-2"><input id="lp-exp" name="expiry_months" type="number" step="1" min="0" max="60" class="input" value="{{ old('expiry_months', $settings['expiry_months']) }}" required><span class="whitespace-nowrap text-slate-500">{{ __('شهرًا') }}</span></div>
                    <p class="mt-1 text-xs text-slate-500">{{ __('صفر يعني أنها لا تنتهي.') }}</p>
                </div>
            </div>
        </div>

        <div>
            <h2 class="font-bold">{{ __('المتاجر المشاركة') }}</h2>
            <div class="mt-3 flex flex-wrap gap-4">
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="stores" value="all" @checked(old('stores', $settings['stores']) === 'all')>{{ __('كل المتاجر') }}</label>
                <label class="flex items-center gap-2 text-sm"><input type="radio" name="stores" value="selected" @checked(old('stores', $settings['stores']) === 'selected')>{{ __('متاجر مختارة') }}</label>
            </div>
            <div class="mt-3 grid max-h-72 gap-2 overflow-y-auto rounded-xl border border-slate-200 p-3 sm:grid-cols-2 lg:grid-cols-3 dark:border-slate-800" data-lfeen-points-stores>
                @forelse ($stores as $store)
                    <label class="fd-check"><input type="checkbox" name="store_ids[]" value="{{ $store->id }}" @checked(in_array($store->id, $selected, true))><span>{{ $store->name }}</span></label>
                @empty
                    <p class="text-sm text-slate-500">{{ __('لا توجد متاجر بعد.') }}</p>
                @endforelse
            </div>
            <p class="mt-1 text-xs text-slate-500">{{ __('القائمة تُستعمل حين تختار «متاجر مختارة». والمتاجر التجريبية لا تشارك.') }}</p>
        </div>

        <div class="flex justify-end"><button class="btn btn-primary">{{ __('حفظ') }}</button></div>
    </form>
</x-layouts.admin>
