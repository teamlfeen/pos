@php
    use App\Models\DeliveryChannel;
    $tz = config('app.display_timezone');
    $when = fn ($t) => $t ? $t->timezone($tz)->format('Y-m-d H:i') : '—';
@endphp
<x-layouts.app :title="__('تطبيقات التوصيل')">
    <x-slot:subtitle>{{ __('اربط حسابات المطعم في هنقرستيشن وجاهز وكيتا ونينجا وغيرها: تصل طلباتها إلى شاشة واحدة والمطبخ بدل جهاز لكل تطبيق، وتصدر فاتورتها على حساب مستحقات المنصة.') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('restaurant.delivery.index') }}" class="btn btn-ghost">{{ __('شاشة الطلبات') }}</a>
        <button type="button" class="btn btn-primary" onclick="openChannel()">+ {{ __('حساب منصة') }}</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 text-sm md:grid-cols-2">
        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <h2 class="font-bold">{{ __('عن طريق Deliverect (الأسرع)') }}</h2>
            <p class="mt-1 leading-6 text-slate-600 dark:text-slate-300">{{ __('مجمِّع طلبات معتمد لدى هنقرستيشن وجاهز وكيتا وذا شفز. اشترك فيه واربط حسابات المطعم به، ثم أضف هنا لكل منصة رقمها في Deliverect (Channel Link) وبيانات الربط، وأدخل رابط استقبال الطلبات في إعدادات نقطة البيع لديهم.') }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
            <h2 class="font-bold">{{ __('ربط مباشر') }}</h2>
            <p class="mt-1 leading-6 text-slate-600 dark:text-slate-300">{{ __('لمنصة تربط نقطة البيع بنفسها (مثل نينجا عبر فريق التكامل لديها): أرسل لها رابط استقبال الطلبات وسر التوقيع ووصف الصيغة، وتعطيك رابطًا تصلها عليه حالات الطلب والإيقاف ونفاد الأصناف.') }}</p>
        </div>
    </div>

    @if ($channels->isEmpty())
        <div class="card text-sm text-slate-500">{{ __('لم تُربط منصات بعد. أضف حسابًا لكل منصة في كل فرع.') }}</div>
    @else
        <div class="grid items-start gap-3 lg:grid-cols-2">
            @foreach ($channels as $c)
                <div @class(['card space-y-3 !p-4', 'opacity-60' => ! $c->is_active])>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-lg font-bold">{{ $c->label() }}</h3>
                        <span class="text-sm text-slate-500">{{ $c->branch?->name }}</span>
                        <span class="badge">{{ __(DeliveryChannel::CONNECTORS[$c->connector]) }}</span>
                        @if (! $c->is_active)<span class="badge">{{ __('موقوف') }}</span>
                        @elseif ($c->paused())<span class="badge badge-warn">{{ __('متوقف مؤقتًا حتى :t', ['t' => $c->paused_until->timezone($tz)->format('H:i')]) }}</span>
                        @else<span class="badge badge-good">{{ __('يستقبل الطلبات') }}</span>@endif
                    </div>
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        @if ($c->store_ref)<dt class="text-slate-500">{{ __('رقم المتجر لدى المنصة') }}</dt><dd><bdi dir="ltr" class="break-all">{{ $c->store_ref }}</bdi></dd>@endif
                        <dt class="text-slate-500">{{ __('حساب المستحقات') }}</dt><dd>{{ $c->account?->name ?? '—' }}@if ($c->account) · <bdi dir="ltr" class="tabular-nums">{{ number_format((float) $c->account->balance, 2) }}</bdi>@endif</dd>
                        <dt class="text-slate-500">{{ __('عمولة المنصة') }}</dt><dd class="tabular-nums">{{ rtrim(rtrim(number_format((float) $c->commission_rate, 2), '0'), '.') }}%</dd>
                        <dt class="text-slate-500">{{ __('القبول') }}</dt><dd>{{ $c->auto_accept ? __('تلقائي') : __('من الشاشة') }} · {{ __(':m دقيقة تحضير', ['m' => $c->prep_minutes]) }}</dd>
                        <dt class="text-slate-500">{{ __('آخر طلب وصل') }}</dt><dd class="tabular-nums">{{ $when($c->last_order_at) }}</dd>
                    </dl>
                    @if ($c->last_error)<p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('آخر خطأ من المنصة') }}: <bdi>{{ $c->last_error }}</bdi></p>@endif
                    <details class="text-sm"><summary class="cursor-pointer text-slate-500">{{ __('رابط استقبال الطلبات') }}@if ($c->connector === 'direct') {{ __('وسر التوقيع') }}@endif</summary>
                        <p class="mt-2 text-xs text-slate-500">{{ $c->connector === 'deliverect' ? __('أدخله في Deliverect رابطًا لطلبات نقطة البيع (Orders webhook). لا تشاركه مع غيرهم.') : __('أرسله إلى فريق التكامل في المنصة مع سر التوقيع، وتُوقَّع كل رسالة في الترويسة X-Sabeel-Signature.') }}</p>
                        <input class="input mt-1 text-xs" dir="ltr" readonly value="{{ $c->webhookUrl() }}" onclick="this.select()" aria-label="{{ __('رابط استقبال الطلبات') }}">
                        @if ($c->connector === 'direct')<input class="input mt-1 text-xs" dir="ltr" readonly value="{{ $c->credential('secret') }}" onclick="this.select()" aria-label="{{ __('سر التوقيع') }}">@endif
                    </details>
                    <div class="flex flex-wrap items-center gap-3 text-sm">
                        <button type="button" class="font-semibold underline-offset-4 hover:underline" onclick='openChannel({{ json_encode([
                            'branch_id' => $c->branch_id, 'platform' => $c->platform, 'connector' => $c->connector, 'store_ref' => $c->store_ref,
                            'financial_account_id' => $c->financial_account_id, 'commission_rate' => (float) $c->commission_rate, 'prep_minutes' => $c->prep_minutes,
                            'auto_accept' => $c->auto_accept ? '1' : '0', 'is_active' => $c->is_active ? '1' : '0', 'sandbox' => $c->credential('sandbox') ? '1' : '0',
                            'client_id' => $c->credential('client_id'), 'account_id' => $c->credential('account_id'), 'location_id' => $c->credential('location_id'),
                            'callback_url' => $c->credential('callback_url'),
                        ]) }}, "{{ route('restaurant.delivery-apps.update', $c) }}")'>{{ __('تعديل') }}</button>
                        @if ($c->account)<button type="button" class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300" onclick='openForm("dlg-settle", {amount: "", commission: ""}, "{{ route('restaurant.delivery-apps.settle', $c) }}", "POST")'>{{ __('تسوية المستحقات') }}</button>@endif
                        <form method="POST" action="{{ route('restaurant.delivery-apps.rotate', $c) }}" onsubmit="return confirm(@js(__('إصدار رابط جديد؟ يتوقف الرابط الحالي فورًا حتى تُدخل الجديد لدى المنصة.')))">@csrf<button class="text-slate-600 underline-offset-4 hover:underline dark:text-slate-300">{{ __('رابط جديد') }}</button></form>
                        <form method="POST" action="{{ route('restaurant.delivery-apps.destroy', $c) }}" onsubmit="return confirm(@js(__('حذف حساب :platform؟', ['platform' => $c->label()])))">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <div class="card mt-6 !p-4" id="links">
        <h2 class="font-bold">{{ __('ربط الأصناف') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('يُطابَق صنف المنصة تلقائيًا إذا كان رمزه لديها (PLU) هو رمز الصنف (SKU) أو باركوده. وغير ذلك اربطه هنا، أو من بطاقة الطلب في الشاشة.') }}</p>
        <form method="POST" action="{{ route('restaurant.delivery-apps.links.store') }}" class="mt-3 grid gap-2 sm:grid-cols-4">
            @csrf
            <div><label class="label" for="l-platform">{{ __('المنصة') }}</label><select id="l-platform" name="platform" class="input" required>@foreach (DeliveryChannel::PLATFORMS as $k => $v)<option value="{{ $k }}">{{ DeliveryChannel::name($k) }}</option>@endforeach</select></div>
            <div><label class="label" for="l-ref">{{ __('رمز الصنف لدى المنصة') }}</label><input id="l-ref" name="external_id" class="input" dir="ltr" required maxlength="80"></div>
            <div><label class="label" for="l-product">{{ __('صنف المنيو') }}</label><select id="l-product" name="product_id" class="input" required><option value=""></option>@foreach ($products as $p)<option value="{{ $p->id }}">{{ $p->name }}@if ($p->sku) ({{ $p->sku }})@endif</option>@endforeach</select></div>
            <div class="flex items-end"><button class="btn btn-primary w-full">{{ __('ربط') }}</button></div>
        </form>
        @if ($links->isNotEmpty())
            <div class="mt-4 overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-slate-500"><tr class="text-start"><th class="py-1 text-start">{{ __('المنصة') }}</th><th class="text-start">{{ __('رمز الصنف لدى المنصة') }}</th><th class="text-start">{{ __('صنف المنيو') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($links as $l)
                            <tr>
                                <td class="py-1.5">{{ DeliveryChannel::name($l->platform) }}</td>
                                <td><bdi dir="ltr">{{ $l->external_id }}</bdi></td>
                                <td>{{ $l->product?->name }}</td>
                                <td class="text-end"><form method="POST" action="{{ route('restaurant.delivery-apps.links.destroy', $l) }}">@csrf @method('DELETE')<button class="text-rose-600 underline-offset-4 hover:underline">{{ __('حذف') }}</button></form></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <x-form-dialog id="dlg-channel" :label="__('حساب منصة')" :action="route('restaurant.delivery-apps.store')" :tabs="true" wide>
        <div class="fd-sec">{{ __('المنصة') }}</div>
        <div><label class="label" for="c-platform">{{ __('المنصة') }}</label><select id="c-platform" name="platform" class="input" required>@foreach (DeliveryChannel::PLATFORMS as $k => $v)<option value="{{ $k }}">{{ DeliveryChannel::name($k) }}</option>@endforeach</select></div>
        <div><label class="label" for="c-branch">{{ __('الفرع') }}</label><select id="c-branch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="c-prep">{{ __('مدة التحضير (دقيقة)') }}</label><input id="c-prep" name="prep_minutes" type="number" min="1" max="240" class="input" value="20" required></div>
        <div><label class="label" for="c-active">{{ __('الحالة') }}</label><select id="c-active" name="is_active" class="input"><option value="1">{{ __('يستقبل الطلبات') }}</option><option value="0">{{ __('موقوف') }}</option></select></div>
        <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="auto_accept" value="0"><input type="checkbox" name="auto_accept" value="1" class="size-4"> {{ __('قبول الطلبات تلقائيًا وإرسالها إلى المطبخ') }}</label>

        <div class="fd-sec">{{ __('الربط') }}</div>
        <div class="sm:col-span-2"><label class="label" for="c-connector">{{ __('طريقة الربط') }}</label>
            <select id="c-connector" name="connector" class="input" required data-on-open onchange="syncConnector(this.form)">@foreach (DeliveryChannel::CONNECTORS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="c-ref">{{ __('رقم المتجر لدى المنصة') }}</label><input id="c-ref" name="store_ref" class="input" dir="ltr" maxlength="80">
            <p class="mt-1 text-xs text-slate-500" data-for="deliverect">{{ __('في Deliverect: معرّف ربط المنصة بالموقع (Channel Link ID).') }}</p></div>
        <div data-for="deliverect"><label class="label" for="c-cid">Client ID</label><input id="c-cid" name="client_id" class="input" dir="ltr" autocomplete="off"></div>
        <div data-for="deliverect"><label class="label" for="c-csec">Client Secret</label><input id="c-csec" name="client_secret" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="{{ __('يبقى المحفوظ إذا تُرك فارغًا') }}"></div>
        <div data-for="deliverect"><label class="label" for="c-acc">Account ID</label><input id="c-acc" name="account_id" class="input" dir="ltr"></div>
        <div data-for="deliverect"><label class="label" for="c-loc">Location ID</label><input id="c-loc" name="location_id" class="input" dir="ltr"></div>
        <div data-for="deliverect"><label class="label" for="c-hmac">{{ __('سر التوقيع (HMAC)') }}</label><input id="c-hmac" name="hmac_secret" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="{{ __('يبقى المحفوظ إذا تُرك فارغًا') }}"></div>
        <label class="flex items-center gap-2 text-sm" data-for="deliverect"><input type="hidden" name="sandbox" value="0"><input type="checkbox" name="sandbox" value="1" class="size-4"> {{ __('بيئة الاختبار في Deliverect') }}</label>
        <div class="sm:col-span-2" data-for="direct"><label class="label" for="c-cb">{{ __('رابط المنصة لاستقبال الحالات') }}</label><input id="c-cb" name="callback_url" type="url" class="input" dir="ltr" placeholder="https://">
            <p class="mt-1 text-xs text-slate-500">{{ __('تصله حالة الطلب (القبول والرفض والجاهزية) والإيقاف المؤقت ونفاد الأصناف، موقّعة بسر الحساب. بلا رابط تُدار الحالات من لوحة المنصة.') }}</p></div>

        <div class="fd-sec">{{ __('الفوترة') }}</div>
        <div><label class="label" for="c-account">{{ __('حساب المستحقات') }}</label><select id="c-account" name="financial_account_id" class="input"><option value="">{{ __('— حساب جديد باسم المنصة —') }}</option>@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('فاتورة كل طلب تُحوَّل إليه حتى تحوّل المنصة المبلغ.') }}</p></div>
        <div><label class="label" for="c-comm">{{ __('عمولة المنصة %') }}</label><input id="c-comm" name="commission_rate" type="number" step="0.01" min="0" max="100" class="input" value="0">
            <p class="mt-1 text-xs text-slate-500">{{ __('للتقرير فقط؛ العمولة الفعلية تُسجَّل عند التسوية.') }}</p></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-settle" :label="__('تسوية')" :action="route('restaurant.delivery-apps.links.store')" :title="__('تسوية مستحقات المنصة')" :submit="__('تسجيل')">
        <div class="sm:col-span-2"><label class="label" for="s-to">{{ __('حُوِّل المبلغ إلى') }}</label><select id="s-to" name="to_account_id" class="input" required>@foreach ($banks as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
        <div><label class="label" for="s-amount">{{ __('المبلغ المحوَّل') }}</label><input id="s-amount" name="amount" type="number" step="0.01" min="0.01" class="input" required></div>
        <div><label class="label" for="s-comm">{{ __('العمولة والرسوم') }}</label><input id="s-comm" name="commission" type="number" step="0.01" min="0" class="input"></div>
        <div><label class="label" for="s-date">{{ __('التاريخ') }}</label><input id="s-date" name="date" type="date" class="input" value="{{ now($tz)->toDateString() }}"></div>
        <div><label class="label" for="s-ref">{{ __('رقم الكشف أو التحويل') }}</label><input id="s-ref" name="reference" class="input" maxlength="100"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('من كشف تسوية المنصة: ينقص حساب المستحقات بالمبلغ والعمولة معًا، وتُسجَّل العمولة مصروفًا.') }}</p>
    </x-form-dialog>

    <script>
        function openChannel(v = null, url = null) {
            openForm('dlg-channel', v || {connector: 'deliverect', prep_minutes: 20, commission_rate: 0, is_active: '1'}, url);
        }
        // حقول طريقة الربط المختارة فقط، ورقم المتجر إجباري مع Deliverect
        function syncConnector(f) {
            const c = f.elements.connector.value;
            f.querySelectorAll('[data-for]').forEach(el => el.classList.toggle('hidden', el.dataset.for !== c));
            f.elements.store_ref.required = c === 'deliverect';
        }
    </script>
</x-layouts.app>
