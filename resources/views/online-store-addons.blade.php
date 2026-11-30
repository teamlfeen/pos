{{-- متجر إضافات المتجر الإلكتروني (TAS-2741): بطاقة لكل إضافة بسعرها وتفعيلها لهذا المتجر، وشركات الشحن تحت إضافتها --}}
@php
    use App\Shipping\Carriers;
    $f = fn ($v) => number_format((float) $v, 2);
    $shippingOn = in_array('store_shipping', $enabled, true);
@endphp
<x-layouts.app :title="__('إضافات المتجر').' — '.$store->name" :subtitle="__('فعّل ما يحتاجه متجرك الإلكتروني من الإضافات. المدفوعة منها باشتراك المنشأة، وتُفعَّل لكل متجر على حدة.')">
    <x-slot:actions>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">{{ __('المتاجر') }}</a>
        <a href="{{ route('online-stores.design', $store) }}" class="btn btn-ghost">{{ __('تصميم المتجر') }}</a>
        <a href="{{ $store->url() }}" target="_blank" class="btn btn-ghost">{{ __('فتح المتجر') }} ↗</a>
    </x-slot:actions>

    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3" data-store-addons>
        @foreach (\App\Support\Addons::STORE as $key => [$name, $desc, $cat, $icon, $ready])
            @php
                $paid = \App\Support\Addons::isPaid($key);
                $asub = $paid ? \App\Support\Addons::subscription($est, $key) : null;
                $active = $asub?->isActive();
                $on = in_array($key, $enabled, true);
            @endphp
            <div class="card flex flex-col gap-3 !p-4" data-addon="{{ $key }}" data-on="{{ $on ? 1 : 0 }}">
                <div class="flex items-start gap-3">
                    <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-brand-600 text-on-brand' => $on, 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400' => ! $on])>
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><h3 class="font-bold">{{ __($name) }}</h3>
                            @if ($on)<span class="badge badge-good">{{ __('مفعّلة') }}</span>@elseif (! $ready)<span class="badge">{{ __('قريبًا') }}</span>@endif
                        </div>
                        <div class="text-xs text-slate-500">{{ __($cat) }} · {{ $paid ? __('مدفوعة') : __('ضمن الاشتراك') }}</div>
                    </div>
                </div>
                <p class="flex-1 text-sm text-slate-600 dark:text-slate-300">{{ __($desc) }}</p>
                @if ($ready)
                    @include('partials.addon-billing')
                    @if (! $paid || $active)
                        <form method="POST" action="{{ route('online-stores.addons.update', [$store, $key]) }}" class="flex justify-end">
                            @csrf @method('PUT')
                            <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                            <button @class(['btn !py-1.5 text-sm', 'btn-ghost' => $on, 'btn-primary' => ! $on])>{{ $on ? __('إيقاف') : __('تفعيل') }}</button>
                        </form>
                    @endif
                @endif
            </div>
        @endforeach
    </div>

    @if ($shippingOn)
        <section class="mt-6" data-carriers>
            <div class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold">{{ __('شركات الشحن') }}</h2>
                <span class="text-sm text-slate-500">{{ __('يختار العميل الشركة عند إتمام الطلب، ويرى سعرها حسب وزن طلبه.') }}</span>
                <button type="button" class="btn btn-primary ms-auto" onclick="openForm('dlg-carrier', {is_active: 1, test_mode: 1, base_weight: 1, item_weight: 0.5})">+ {{ __('شركة شحن') }}</button>
            </div>
            @unless ($store->delivery)
                <div class="mb-3 rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('التوصيل متوقف في هذا المتجر، فلا تظهر شركات الشحن للعميل. فعّل «توصيل» من إعداد المتجر.') }}</div>
            @endunless
            <div class="card overflow-x-auto p-0">
                <table class="table">
                    <thead><tr><th>{{ __('الشركة') }}</th><th>{{ __('السعر') }}</th><th>{{ __('مدة التوصيل') }}</th><th>{{ __('الربط') }}</th><th>{{ __('الحالة') }}</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($carriers as $c)
                            @php $auto = Carriers::driver($c)->automatic(); $fields = Carriers::LIST[$c->code][2] ?? []; @endphp
                            <tr>
                                <td class="whitespace-nowrap"><div class="font-semibold">{{ $c->displayName() }}</div>@if ($c->label)<div class="text-xs text-slate-500">{{ __(Carriers::name($c->code)) }}</div>@endif</td>
                                <td class="whitespace-nowrap text-sm"><bdi class="tabular-nums">{{ $f($c->base_fee) }}</bdi> <x-sar /> {{ __('حتى :kg كجم', ['kg' => rtrim(rtrim((string) $c->base_weight, '0'), '.')]) }}@if ((float) $c->per_kg > 0)<span class="text-slate-500"> · +<bdi class="tabular-nums">{{ $f($c->per_kg) }}</bdi> {{ __('لكل كجم') }}</span>@endif @if ($c->free_over !== null)<div class="text-xs text-slate-500">{{ __('مجاني فوق :v', ['v' => $f($c->free_over)]) }}</div>@endif</td>
                                <td class="whitespace-nowrap text-sm">{{ $c->eta ?: '—' }}</td>
                                <td class="whitespace-nowrap text-sm">
                                    @if (! $auto)<span class="text-slate-500" title="{{ __('رقم البوليصة من موقع الشركة') }}">{{ __('يدوي') }}</span>
                                    @elseif ($fields && count(array_filter($c->credentials ?? [])) < count($fields))<span class="badge badge-bad">{{ __('بيانات الاعتماد ناقصة') }}</span>
                                    @else<span class="badge badge-good">{{ __('آلي') }}</span>@if ($c->test_mode) <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                                    @endif
                                </td>
                                <td><span class="badge {{ $c->is_active ? 'badge-good' : '' }}">{{ $c->is_active ? __('متاحة') : __('متوقفة') }}</span></td>
                                <td class="whitespace-nowrap text-end text-sm">
                                    <button type="button" class="underline" onclick="openForm('dlg-carrier', {{ json_encode($c->only(['code', 'label', 'eta', 'sort']) + ['base_fee' => (float) $c->base_fee, 'base_weight' => (float) $c->base_weight, 'per_kg' => (float) $c->per_kg, 'item_weight' => (float) $c->item_weight, 'free_over' => $c->free_over, 'is_active' => $c->is_active, 'test_mode' => $c->test_mode]) }}, '{{ route('online-stores.carriers.update', [$store, $c]) }}')">{{ __('تعديل') }}</button>
                                    <form method="POST" action="{{ route('online-stores.carriers.destroy', [$store, $c]) }}" class="inline" onsubmit="return confirm(@js(__('حذف :name؟', ['name' => $c->displayName()])))">@csrf @method('DELETE')<button class="ms-2 text-rose-600 underline">{{ __('حذف') }}</button></form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-sm text-slate-500">{{ __('لا توجد شركة شحن بعد. أضف سمسا أو أرامكس ببيانات حسابك، أو «شركة شحن تجريبية» لتجربة الدورة كاملة.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ __('السعر للعميل: الأساسي يشمل الوزن المحدد، وكل كجم زائد بسعره. الوزن تقديري بعدد القطع × وزن القطعة. رسوم الشحن تدخل الفاتورة كخدمة «رسوم التوصيل»، والتحصيل عند الاستلام تحوّله الشركة إليك.') }}</p>
        </section>

        <x-form-dialog id="dlg-carrier" :label="__('شركة شحن')" :action="route('online-stores.carriers.store', $store)" wide :tabs="true">
            <div class="fd-sec">{{ __('الشركة') }}</div>
            <div><label class="label" for="cr-code">{{ __('الشركة') }}</label>
                <select id="cr-code" name="code" class="input" required data-on-open onchange="carrierUi(this.form)">@foreach (Carriers::LIST as $code => [$cn])<option value="{{ $code }}">{{ __($cn) }}</option>@endforeach</select></div>
            <div><label class="label" for="cr-label">{{ __('الاسم الظاهر للعميل') }}</label><input id="cr-label" name="label" class="input" maxlength="80" placeholder="{{ __('اسم الشركة') }}"></div>
            <div><label class="label" for="cr-eta">{{ __('مدة التوصيل') }}</label><input id="cr-eta" name="eta" class="input" maxlength="40" placeholder="{{ __('مثال: 2–4 أيام عمل') }}"></div>
            <div><label class="label" for="cr-sort">{{ __('الترتيب') }}</label><input id="cr-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="0"></div>
            <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('متاحة للعميل') }}</label>
                <label class="flex items-center gap-2 text-sm" data-auto-only><input type="hidden" name="test_mode" value="0"><input type="checkbox" name="test_mode" value="1" checked> {{ __('وضع التجربة (بيئة الشركة التجريبية)') }}</label>
            </div>
            <div class="fd-sec">{{ __('السعر') }}</div>
            <div><label class="label" for="cr-fee">{{ __('السعر الأساسي') }}</label><input id="cr-fee" name="base_fee" type="number" step="0.01" min="0" class="input" dir="ltr" required placeholder="0"></div>
            <div><label class="label" for="cr-bw">{{ __('يشمل حتى (كجم)') }}</label><input id="cr-bw" name="base_weight" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="1"></div>
            <div><label class="label" for="cr-kg">{{ __('لكل كجم زائد') }}</label><input id="cr-kg" name="per_kg" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
            <div><label class="label" for="cr-iw">{{ __('وزن القطعة التقديري (كجم)') }}</label><input id="cr-iw" name="item_weight" type="number" step="0.001" min="0.001" class="input" dir="ltr" placeholder="0.5"></div>
            <div><label class="label" for="cr-free">{{ __('شحن مجاني فوق') }}</label><input id="cr-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بدون') }}"></div>
            <div class="fd-sec">{{ __('بيانات الاعتماد') }}</div>
            @foreach (Carriers::LIST as $code => [$cn, $cls, $fields])
                @foreach ($fields as $k => $label)
                    <div data-creds="{{ $code }}" hidden><label class="label" for="cr-{{ $code }}-{{ $k }}">{{ __($label) }}</label><input id="cr-{{ $code }}-{{ $k }}" name="credentials[{{ $k }}]" class="input" dir="ltr" maxlength="255" autocomplete="off" @if (in_array($k, ['password', 'api_key', 'account_pin'], true)) type="password" @endif data-cred></div>
                @endforeach
            @endforeach
            <p class="text-xs text-slate-500 sm:col-span-2" data-creds-note></p>
        </x-form-dialog>
        <script>
            function carrierUi(form) {
                const code = form.code.value, editing = form.elements._method.value === 'PUT';
                form.code.disabled = editing;
                form.querySelectorAll('[data-creds]').forEach(d => { const on = d.dataset.creds === code; d.hidden = !on; d.querySelector('input').disabled = !on; d.querySelector('input').required = on && !editing; });
                const fields = form.querySelectorAll(`[data-creds="${code}"]`).length, auto = @js(collect(Carriers::LIST)->reject(fn ($c) => $c[1] === \App\Shipping\Manual::class)->keys()).includes(code);
                form.querySelector('[data-auto-only]').hidden = !auto || code === 'test';
                form.querySelector('[data-creds-note]').textContent = !auto ? @js(__('لا ربط آلي بعد: أنشئ البوليصة في موقع الشركة واكتب رقمها في الطلب، وحدّث حالتها يدويًا.'))
                    : code === 'test' ? @js(__('بلا اتصال خارجي: بوليصة برقم تجريبي، والتتبع يتقدم مرحلة مع كل تحديث.'))
                    : editing ? @js(__('الحقول تُحفظ مشفّرة. اترك الحقل فارغًا لإبقاء القيمة المحفوظة.')) : @js(__('من لوحة حسابك لدى الشركة. تُحفظ مشفّرة.'));
            }
        </script>
    @endif
</x-layouts.app>
