{{-- إعدادات محل الهدايا والورد (TAS-2934): مواعيد التسليم، وبطاقة الإهداء، والمناسبات --}}
@php
    use App\Support\Gifting;
    $s = $settings;
    $old = fn ($k, $d) => old($k, $d);
    $weekdays = [0 => __('الأحد'), 1 => __('الاثنين'), 2 => __('الثلاثاء'), 3 => __('الأربعاء'), 4 => __('الخميس'), 5 => __('الجمعة'), 6 => __('السبت')];
    $windows = old('windows', $s['windows']);
    $occasions = old('occasions', $s['occasions']);
@endphp
<x-layouts.app :title="__('إعدادات الهدايا والمناسبات')">
    <x-slot:subtitle>{{ __('مواعيد تسليم الهدايا، وقوالب بطاقة الإهداء، والمناسبات التي تظهر في متجرك خلال فترتها.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('gifting.index') }}" class="btn btn-ghost">{{ __('جدول التوصيل') }}</a>
        <a href="{{ route('restaurant.modifiers.index') }}" class="btn btn-ghost">{{ __('تصميم الباقات والإضافات') }}</a>
    </x-slot:actions>

    <form method="POST" action="{{ route('gifting.settings.save') }}" class="card min-w-0 !pt-2" data-tabs="gift-settings" id="giftSettings">
        @csrf @method('PUT')
        <div class="tabs mb-4" role="tablist" aria-label="{{ __('إعدادات الهدايا') }}">
            <button type="button" role="tab" class="tab" data-tab="slots">{{ __('مواعيد التسليم') }}</button>
            <button type="button" role="tab" class="tab" data-tab="cards">{{ __('بطاقة الإهداء') }}</button>
            <button type="button" role="tab" class="tab" data-tab="occasions">{{ __('المناسبات') }} <span class="tab-count">{{ count($occasions) }}</span></button>
        </div>

        <section data-panel="slots" role="tabpanel" hidden>
            <p class="mb-4 text-sm text-slate-500">{{ __('يختار العميل في صفحة الدفع يوم التسليم ونافذته من هذه النوافذ. النافذة تُغلق حين لا يبقى منها ساعة بعد مدة التجهيز، أو حين تمتلئ سعتها.') }}</p>
            <div class="grid gap-4 lg:grid-cols-2">
                <fieldset>
                    <legend class="label">{{ __('نوافذ التسليم') }}</legend>
                    <div class="space-y-2" id="winRows">
                        @foreach ($windows as $i => $w)
                            <div class="flex items-center gap-2" data-win-row>
                                <input type="time" name="windows[{{ $i }}][from]" value="{{ $w['from'] ?? '' }}" class="input w-32" aria-label="{{ __('من') }}" dir="ltr">
                                <span class="text-slate-400">–</span>
                                <input type="time" name="windows[{{ $i }}][to]" value="{{ $w['to'] ?? '' }}" class="input w-32" aria-label="{{ __('إلى') }}" dir="ltr">
                                <button type="button" class="px-1 text-rose-600" data-del-row aria-label="{{ __('حذف النافذة') }}">✕</button>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-ghost btn-sm mt-2" id="addWin">+ {{ __('نافذة') }}</button>
                </fieldset>
                <div class="grid content-start gap-3 sm:grid-cols-2">
                    <div><label class="label" for="g-lead">{{ __('مدة التجهيز (ساعة)') }}</label><input id="g-lead" type="number" name="lead_hours" min="0" max="72" value="{{ $old('lead_hours', $s['lead_hours']) }}" class="input tabular-nums" required></div>
                    <div><label class="label" for="g-ahead">{{ __('الحجز المسبق (يوم)') }}</label><input id="g-ahead" type="number" name="days_ahead" min="1" max="90" value="{{ $old('days_ahead', $s['days_ahead']) }}" class="input tabular-nums" required></div>
                    <div><label class="label" for="g-cap">{{ __('سعة النافذة') }}</label><input id="g-cap" type="number" name="capacity" min="1" max="500" value="{{ $old('capacity', $s['capacity']) }}" class="input tabular-nums" placeholder="{{ __('بلا حد') }}"><p class="mt-1 text-xs text-slate-500">{{ __('أقصى عدد طلبات في النافذة الواحدة.') }}</p></div>
                    <label class="flex items-center gap-2 self-center text-sm"><input type="hidden" name="required" value="0"><input type="checkbox" name="required" value="1" class="rounded" @checked($old('required', $s['required']))> {{ __('موعد التسليم إجباري لطلب الهدية') }}</label>
                    <fieldset class="sm:col-span-2"><legend class="label">{{ __('أيام لا توصيل فيها') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($weekdays as $n => $label)
                                <label class="flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-200 px-2.5 py-1.5 text-sm has-[:checked]:border-slate-900 dark:border-slate-700 dark:has-[:checked]:border-white"><input type="checkbox" name="closed_days[]" value="{{ $n }}" class="rounded" @checked(in_array($n, array_map('intval', $old('closed_days', $s['closed_days'])), true))> {{ $label }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
            </div>
        </section>

        <section data-panel="cards" role="tabpanel" hidden>
            <p class="mb-4 text-sm text-slate-500">{{ __('القوالب التي يختار منها العميل شكل بطاقته. تُطبع من صفحة الطلب أو من جدول التوصيل بمقاس A6 أو 10×15، ولا يظهر عليها السعر.') }}</p>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" data-card-picks>
                @foreach (Gifting::CARDS as $k => $c)
                    <label class="cursor-pointer text-center">
                        <input type="checkbox" name="cards[]" value="{{ $k }}" class="peer sr-only" @checked(in_array($k, $old('cards', $s['cards']), true))>
                        <span class="relative block aspect-[3/2] rounded-xl border-2 border-slate-200 bg-white p-2 text-slate-900 peer-checked:border-slate-900 peer-focus-visible:ring-2 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 dark:peer-checked:border-white">
                            @include('gifting._card-art', ['card' => $k, 'mini' => true])
                            <span class="absolute inset-0 grid place-items-center text-xs font-semibold">{{ __('مع أطيب التمنيات') }}</span>
                        </span>
                        <span class="mt-1 block text-sm">{{ Gifting::cardLabel($k) }}</span>
                    </label>
                @endforeach
            </div>
            <div class="mt-5 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="hidden" name="anonymous" value="0"><input type="checkbox" name="anonymous" value="1" class="rounded" @checked($old('anonymous', $s['anonymous']))> {{ __('يمكن للعميل إرسال الهدية باسم «مجهول»') }}</label>
                <label class="flex items-center gap-2"><input type="hidden" name="photo" value="0"><input type="checkbox" name="photo" value="1" class="rounded" @checked($old('photo', $s['photo']))> {{ __('صورة التسليم تظهر للمرسل في صفحة طلبه') }}</label>
            </div>
        </section>

        <section data-panel="occasions" role="tabpanel" hidden>
            <p class="mb-4 text-sm text-slate-500">{{ __('تظهر المناسبة في رئيسية المتجر خلال فترتها فقط (من–إلى بصيغة الشهر-اليوم، والفترة تعبر نهاية السنة)، وبلا فترة تظهر طوال العام. اربطها بقسم لتعرض منتجاته، واختر قالب البطاقة الذي يُقترح معها.') }}</p>
            <div class="space-y-3" id="occRows">
                @foreach ($occasions as $i => $o)
                    @include('gifting._occasion', ['i' => $i, 'o' => $o])
                @endforeach
            </div>
            <button type="button" class="btn btn-ghost btn-sm mt-3" id="addOcc">+ {{ __('مناسبة') }}</button>
            <template id="tplOcc">@include('gifting._occasion', ['i' => '__I__', 'o' => ['key' => '', 'name' => '', 'name_en' => '', 'from' => '', 'to' => '', 'category_id' => null, 'card' => null, 'hidden' => false]])</template>
        </section>

        <div class="mt-6 flex justify-end border-t border-slate-200 pt-4 dark:border-slate-700"><button class="btn btn-primary">{{ __('حفظ الإعدادات') }}</button></div>
    </form>

    <script>
        (() => {
            const rows = document.getElementById('winRows');
            let n = rows.children.length + 100, m = document.getElementById('occRows').children.length + 100;
            document.getElementById('addWin').addEventListener('click', () => {
                const i = n++, div = document.createElement('div');
                div.className = 'flex items-center gap-2'; div.dataset.winRow = '';
                div.innerHTML = `<input type="time" name="windows[${i}][from]" class="input w-32" aria-label="${__('من')}" dir="ltr"><span class="text-slate-400">–</span><input type="time" name="windows[${i}][to]" class="input w-32" aria-label="${__('إلى')}" dir="ltr"><button type="button" class="px-1 text-rose-600" data-del-row aria-label="${__('حذف النافذة')}">✕</button>`;
                rows.append(div); div.querySelector('input').focus();
            });
            document.getElementById('addOcc').addEventListener('click', () => {
                const html = document.getElementById('tplOcc').innerHTML.replaceAll('__I__', m++);
                document.getElementById('occRows').insertAdjacentHTML('beforeend', html);
                document.getElementById('occRows').lastElementChild.querySelector('input:not([type=hidden])').focus();
            });
            document.getElementById('giftSettings').addEventListener('click', e => { const b = e.target.closest('[data-del-row]'); if (b) b.closest('[data-win-row], [data-occ-row]').remove(); });
        })();
    </script>
</x-layouts.app>
