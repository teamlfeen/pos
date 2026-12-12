{{-- شروط برنامج المسوقين العامة (TAS-3127): من إعدادات المنصة ونسب كل باقة --}}
@php
    $f = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $val = fn ($type, $v) => $type === 'fixed' ? $f($v).' '.__('ريال') : $f($v).'%';
    $cycles = ['monthly' => __('شهري'), 'yearly' => __('سنوي'), 'biennial' => __('سنتان')];
@endphp
<x-auth-shell :title="__('شروط برنامج المسوقين')" :heading="__('شروط برنامج المسوقين')" :subheading="__('كيف تُحسب عمولتك، ومتى تُستحق، ومتى تُصرف.')">
    <x-slot:langSwitch>
        <form method="POST" action="{{ route('locale') }}">@csrf
            <input type="hidden" name="locale" value="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">
            <button class="rounded-full border border-slate-200 px-4 py-1.5 text-sm font-medium hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800" lang="{{ app()->getLocale() === 'en' ? 'ar' : 'en' }}">{{ app()->getLocale() === 'en' ? 'العربية' : 'English' }}</button>
        </form>
    </x-slot:langSwitch>
    <div class="space-y-5 text-sm leading-7" data-marketer-terms>
        <section>
            <h2 class="mb-2 font-bold">{{ __('1. العمولة لكل باقة') }}</h2>
            <div class="overflow-x-auto rounded-xl border border-slate-200 dark:border-slate-700">
                <table class="table">
                    <thead><tr><th>{{ __('الباقة') }}</th><th class="text-end">{{ __('عمولتك') }}</th><th class="text-end">{{ __('خصم المشترك') }}</th></tr></thead>
                    <tbody>
                    @forelse ($rates as $r)
                        <tr><td>{{ $r['plan'] }} <span class="text-xs text-slate-500">· {{ $cycles[$r['cycle']] ?? $r['cycle'] }}</span></td>
                            <td class="whitespace-nowrap text-end font-semibold tabular-nums" dir="ltr">{{ $val($r['commission_type'], $r['commission']) }}</td>
                            <td class="whitespace-nowrap text-end tabular-nums" dir="ltr">{{ $val($r['discount_type'], $r['discount']) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-center text-slate-500">{{ __('النسب: عمولة :c من قيمة الاشتراك، وخصم :d للمشترك.', ['c' => $val($settings['commission_type'], $settings['commission']), 'd' => $val($settings['discount_type'], $settings['discount'])]) }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-slate-500">{{ $settings['renewals'] === 'period' ? __('تُحسب العمولة على كل دفعة خلال :n شهرًا من أول اشتراك.', ['n' => $settings['renewal_months']]) : __('تُحسب العمولة على أول اشتراك مدفوع فقط.') }}</p>
        </section>
        <section>
            <h2 class="mb-1 font-bold">{{ __('2. نسبة المتجر إليك') }}</h2>
            <ul class="list-disc space-y-1 ps-5">
                <li>{{ __('من يفتح رابطك يُحفظ رمزك عنده :n يومًا، أو يكتب صاحب المتجر رمزك في صفحة الاشتراك قبل أول دفعة.', ['n' => $settings['cookie_days']]) }}</li>
                <li>{{ __('المتجر يُنسب لأول مسوّق فقط، ولا يتغير بعد ذلك.') }}</li>
            </ul>
        </section>
        <section>
            <h2 class="mb-1 font-bold">{{ __('3. متى تُستحق العمولة') }}</h2>
            <p>{{ __('بعد أن يدفع المتجر اشتراكه، وتمضي :n يومًا (مدة الاسترداد). قبلها تظهر في كشفك «معلّقة».', ['n' => $settings['hold_days']]) }}</p>
        </section>
        <section>
            <h2 class="mb-1 font-bold">{{ __('4. الصرف') }}</h2>
            <p>{{ __('تطلب الصرف حين يبلغ رصيدك المستحق :min ريال، ونحوّله إلى آيبان سعودي باسمك بعد المراجعة.', ['min' => $f($settings['min_payout'])]) }}</p>
        </section>
        <section>
            <h2 class="mb-1 font-bold">{{ __('5. ما يُلغي العمولة') }}</h2>
            <ul class="list-disc space-y-1 ps-5">
                <li>{{ __('استرداد المتجر اشتراكه خلال مدة الاسترداد، وإن كانت العمولة صُرفت تُخصم من رصيدك القادم.') }}</li>
                <li>{{ __('متجر تملكه أنت: بجوالك أو بريدك أو سجلك التجاري.') }}</li>
                <li>{{ __('التسجيلات الوهمية أو الإعلان المضلل، ويوقَف بسببها الحساب.') }}</li>
            </ul>
        </section>
        <div class="flex flex-wrap gap-2 pt-2">
            <a href="{{ route('marketer.join') }}" class="btn btn-primary">{{ __('سجّل في البرنامج') }}</a>
            <a href="{{ route('marketer.login') }}" class="btn btn-ghost">{{ __('دخول المسوقين') }}</a>
        </div>
    </div>
</x-auth-shell>
