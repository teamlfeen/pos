@php
    use App\Models\Location;
    use App\Support\Barcode;
    $f = fn ($v) => number_format((float) $v, 2);
    // مواقع البيع أونلاين تُعرض بالإيجاب (المؤشَّر يُباع منه)، وتُحفظ مستثناةً في stock_excluded
    $sellLocs = $branches->flatMap(fn ($b) => $b->locations->where('type', '!=', 'service_center')->pluck('id'))->map(fn ($id) => (int) $id)->values()->all();
@endphp
<x-layouts.app :title="__('المتجر الإلكتروني')" :subtitle="__('متجر عام لكل فرع: العميل يطلب من الجوال (استلام أو توصيل، الدفع عند الاستلام)، والطلب يحجز الكمية من الموقع الذي تختاره ويتحول إلى فاتورة عند التسليم.')">
    <x-slot:actions>
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">{{ __('الطلبات') }}</a>
        @php $alertsWaiting = \App\Models\StockAlert::whereIn('online_store_id', $stores->pluck('id'))->whereNull('notified_at')->count(); @endphp
        @if ($stores->contains(fn ($s) => \App\Support\Addons::storeOn($s, 'store_online_payment') || \App\Support\Addons::storeOn($s, 'store_bnpl')) || \App\Models\StoreWalletEntry::where('establishment_id', auth()->user()->establishment_id)->exists())
            <a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost" data-wallet-link>{{ __('محفظة المدفوعات') }}</a>
        @endif
        @if ($stores->contains(fn ($s) => App\Services\StoreCarts::on($s)))
            @php $cartsWaiting = App\Models\StoreCart::whereIn('online_store_id', $stores->pluck('id'))->whereNull('online_order_id')->whereNotNull('abandoned_at')->where('reminders', 0)->count(); @endphp
            <a href="{{ route('online-stores.carts') }}" class="btn btn-ghost" data-carts-link>{{ __('السلال المتروكة') }}@if ($cartsWaiting) <span class="badge badge-warn tabular-nums">{{ $cartsWaiting }}</span>@endif</a>
        @endif
        <a href="{{ route('online-stores.stock-alerts') }}" class="btn btn-ghost" data-stock-alerts-link>{{ __('طلبات التنبيه') }}@if ($alertsWaiting) <span class="badge badge-warn tabular-nums">{{ $alertsWaiting }}</span>@endif</a>
        @if ($stores->isNotEmpty())
            @php $reviewsWaiting = \App\Models\ProductReview::whereIn('online_store_id', $stores->pluck('id'))->where('status', 'pending')->count(); @endphp
            <a href="{{ route('online-stores.reviews') }}" class="btn btn-ghost" data-reviews-link>{{ __('التقييمات') }}@if ($reviewsWaiting) <span class="badge badge-warn tabular-nums">{{ $reviewsWaiting }}</span>@endif</a>
        @endif
        @if (\App\Models\StoreSubscriber::whereIn('online_store_id', $stores->pluck('id'))->exists() || $stores->contains(fn ($s) => $s->designed()['popups']))
            <a href="{{ route('online-stores.subscribers') }}" class="btn btn-ghost" data-subscribers-link>{{ __('مشتركو العروض') }}</a>
        @endif
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store', {state: 'open', pickup: 1, require_login: 1, customer_cancel_items: 1, customer_cancel_order: 1, customer_notes: 1, prep_minutes: 30, stock_source: 'location', reserve_on: 'order', stock_included: {{ json_encode($sellLocs) }}})">+ {{ __('متجر') }}</button>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    <p class="mb-4 text-sm text-slate-500">{{ __('الأسعار: يبيع المتجر بـ«سعر الأونلاين» المحدد في نافذة الصنف، والصنف الذي ليس له سعر أونلاين يُباع بسعر المحل.') }}
        @if ($onlineList = \App\Services\PriceLists::online(auth()->user()->establishment_id))<a href="{{ route('price-lists.show', $onlineList) }}" class="underline">{{ __('قائمة سعر الأونلاين') }}</a>@endif</p>

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($stores as $s)
            <div class="card">
                <div class="flex items-start gap-4">
                    <img src="{{ Barcode::qrDataUri($s->url(), 200) }}" alt="QR {{ $s->name }}" class="h-20 w-20 shrink-0 rounded-lg bg-white p-1 sm:h-28 sm:w-28 sm:p-1.5">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1"><h3 class="text-lg font-bold leading-6">{{ $s->name }}</h3><span class="{{ $s->is_active ? 'badge badge-good' : 'badge' }} whitespace-nowrap" data-state-badge="{{ $s->state() }}">{{ ['open' => __('يستقبل طلبات'), 'closed' => __('مغلق مؤقتًا'), 'maintenance' => __('صيانة')][$s->state()] }}</span></div>
                        <div class="text-sm text-slate-500">{{ $s->branch->name }} · {{ __('التجهيز من :location', ['location' => $s->location->name]) }} ({{ __(Location::TYPES[$s->location->type] ?? $s->location->type) }}) · {{ __('المخزون:') }} {{ __(\App\Models\OnlineStore::STOCK_SOURCES[$s->stock_source] ?? '') }} · {{ __('الحجز:') }} {{ __(\App\Models\OnlineStore::RESERVE_ON[$s->reserveOn()]) }}</div>
                        <a href="{{ $s->url() }}" target="_blank" class="block truncate text-sm underline" dir="ltr" style="text-align:right">{{ $s->url() }}</a>
                        <div class="flex flex-wrap gap-1 pt-1 text-xs">
                            @if ($s->pickup)<span class="badge">{{ __('استلام') }}</span>@endif
                            @if ($s->delivery && $s->zones->where('is_active', true)->isNotEmpty())<span class="badge">{{ __('توصيل لـ :count مناطق', ['count' => $s->zones->where('is_active', true)->count()]) }} · {{ collect([$s->zones->where('is_active', true)->min('fee'), $s->zones->where('is_active', true)->max('fee')])->map($f)->unique()->join('–') }}</span>
                            @elseif ($s->delivery)<span class="badge">{{ __('توصيل') }} {{ (float) $s->delivery_fee ? $f($s->delivery_fee) : __('مجاني') }}@if ($s->free_delivery_over !== null) · {{ __('مجاني فوق') }} {{ $f($s->free_delivery_over) }}@endif</span>@endif
                            @if ((float) $s->min_order)<span class="badge">{{ __('أقل طلب') }} {{ $f($s->min_order) }}</span>@endif
                            <span class="badge">{{ __(':count دقيقة تجهيز', ['count' => $s->prep_minutes]) }}</span>
                        </div>
                    </div>
                </div>
                @if ($s->delivery)
                    <div class="mt-4 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <div class="mb-1 flex flex-wrap items-center gap-x-2 gap-y-1"><h4 class="font-semibold">{{ __('مناطق التوصيل') }}</h4><span class="text-xs text-slate-500">{{ $s->zones->isEmpty() ? __('بدون مناطق: رسوم واحدة لكل العناوين') : __('العميل يختار منطقته، والرسوم حسبها') }}</span><button type="button" class="btn btn-ghost ms-auto !py-1 text-sm" onclick="openForm('dlg-zone', {is_active: 1}, '{{ route('online-stores.zones.store', $s) }}', 'POST')">+ {{ __('منطقة') }}</button></div>
                        @if ($s->zones->isNotEmpty())
                            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                                @foreach ($s->zones as $z)
                                    @php
                                        $zMin = $z->min_order !== null && (float) $z->min_order > (float) $s->min_order ? $f($z->min_order) : ((float) $s->min_order ? $f($s->min_order) : null);
                                        $zFree = $z->free_over !== null ? $f($z->free_over) : ($s->free_delivery_over !== null ? $f($s->free_delivery_over) : null);
                                    @endphp
                                    <li @class(['flex flex-wrap items-start gap-x-3 gap-y-1 py-2', 'opacity-50' => ! $z->is_active])>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-medium">{{ $z->name }}@unless ($z->is_active) <span class="badge">{{ __('متوقفة') }}</span>@endunless</div>
                                            @if ($z->areas)<div class="truncate text-xs text-slate-500" title="{{ $z->areas }}">{{ $z->areas }}</div>@endif
                                            <div class="mt-1 flex flex-wrap gap-x-3 text-xs text-slate-500">
                                                <span>{{ __('الرسوم') }} <b class="tabular-nums text-slate-800 dark:text-slate-100">{{ (float) $z->fee ? $f($z->fee) : __('مجاني') }}</b></span>
                                                @if ($zMin)<span>{{ __('أقل طلب') }} <span class="tabular-nums">{{ $zMin }}</span></span>@endif
                                                @if ($zFree && (float) $z->fee)<span>{{ __('مجاني فوق') }} <span class="tabular-nums">{{ $zFree }}</span></span>@endif
                                                @if ($z->eta_minutes)<span>{{ __(':count دقيقة', ['count' => $z->eta_minutes]) }}</span>@endif
                                            </div>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-3 text-xs">
                                            <button type="button" class="underline" onclick="openForm('dlg-zone', {{ json_encode($z->only(['name', 'areas', 'eta_minutes', 'sort']) + ['fee' => (float) $z->fee, 'min_order' => $z->min_order, 'free_over' => $z->free_over, 'is_active' => $z->is_active]) }}, '{{ route('online-stores.zones.update', [$s, $z]) }}')">{{ __('تعديل') }}</button>
                                            <form method="POST" action="{{ route('online-stores.zones.destroy', [$s, $z]) }}" onsubmit="return confirm('{{ __('حذف منطقة :name؟', ['name' => $z->name]) }}')">@csrf @method('DELETE')<button class="text-rose-600 underline">{{ __('حذف') }}</button></form>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
                <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                    <span class="text-slate-500">{{ __(':count طلب · :open مفتوح', ['count' => $s->orders_count, 'open' => $s->open_count]) }}</span>
                    <span class="ms-auto"></span>
                    @if ($s->state() !== 'open')<a href="{{ \App\Http\Middleware\StoreGate::previewUrl($s) }}" target="_blank" class="btn btn-ghost !py-1" data-preview-link>{{ __('معاينة المتجر') }}</a>@endif
                    <a href="{{ route('online-stores.maintenance', $s) }}" class="btn btn-ghost !py-1" data-maintenance-link>{{ __('صفحة الصيانة') }}@if ($n = $s->openAlerts()->whereNull('notified_at')->count()) <span class="tabular-nums text-slate-500" title="{{ __('ينتظرون الافتتاح') }}">{{ $n }}</span>@endif</a>
                    <a href="{{ route('online-stores.design', $s) }}" class="btn btn-ghost !py-1" data-design-link>{{ __('تصميم المتجر') }}</a>
                    <a href="{{ route('online-stores.compare', $s) }}" class="btn btn-ghost !py-1" data-compare-link>{{ __('المقارنة') }}@if (\App\Services\StoreCompare::settings($s)['on']) <span class="text-slate-500">✓</span>@endif</a>
                    <a href="{{ route('online-stores.banners', $s) }}" class="btn btn-ghost !py-1" data-banners-link>{{ __('البنرات الإعلانية') }}</a>
                    <a href="{{ route('online-stores.addons', $s) }}" class="btn btn-ghost !py-1" data-addons-link>{{ __('الإضافات') }}@if ($n = count(\App\Support\Addons::storeEnabled($s))) <span class="tabular-nums text-slate-500">{{ $n }}</span>@endif</a>
                    <button type="button" class="btn btn-ghost !py-1" onclick="navigator.clipboard?.writeText('{{ $s->url() }}').then(() => this.textContent = '{{ __('تم النسخ') }} ✓')">{{ __('نسخ الرابط') }}</button>
                    <a href="https://wa.me/?text={{ rawurlencode(($s->delivery ? __('اطلب من :store عبر الإنترنت واستلم من الفرع أو بالتوصيل', ['store' => $s->name]) : __('اطلب من :store عبر الإنترنت واستلم من الفرع', ['store' => $s->name])).': '.$s->url()) }}" target="_blank" class="btn btn-ghost !py-1">{{ __('مشاركة واتساب') }}</a>
                    <a href="{{ Barcode::qrDataUri($s->url(), 600) }}" download="qr-{{ $s->slug }}.svg" class="btn btn-ghost !py-1">{{ __('تحميل QR') }}</a>
                    <button type="button" class="btn btn-ghost !py-1" onclick="openForm('dlg-store', {{ json_encode($s->only(['name', 'slug', 'branch_id', 'location_id', 'stock_source', 'reserve_on', 'tagline', 'notice', 'phone', 'prep_minutes']) + ['stock_included' => array_values(array_diff($sellLocs, array_map('intval', $s->stock_excluded ?? []))), 'state' => $s->state(), 'pickup' => $s->pickup, 'delivery' => $s->delivery, 'own_delivery' => $s->own_delivery, 'require_login' => $s->require_login, 'customer_cancel_items' => $s->customer_cancel_items, 'customer_cancel_order' => $s->customer_cancel_order, 'customer_notes' => $s->customer_notes, 'delivery_fee' => (float) $s->delivery_fee, 'free_delivery_over' => $s->free_delivery_over, 'min_order' => (float) $s->min_order]) }}, '{{ route('online-stores.update', $s) }}')">{{ __('تعديل') }}</button>
                </div>
            </div>
        @empty
            <div class="card text-center text-slate-500 lg:col-span-2">{{ __('لا يوجد متجر بعد. أنشئ متجرًا لفرع واطبع رمز QR في المحل أو شاركه في واتساب وإنستقرام.') }}</div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-store" :label="__('متجر')" :action="route('online-stores.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('المتجر') }}</div>
        <div><label class="label" for="st-name">{{ __('اسم المتجر') }}</label><input id="st-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="st-slug">{{ __('الرابط') }}</label><div class="flex items-center gap-1" dir="ltr"><span class="text-xs text-slate-500">{{ url('/s') }}/</span><input id="st-slug" name="slug" class="input" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="riyadh"></div></div>
        <div><label class="label" for="st-branch">{{ __('الفرع') }}</label><select id="st-branch" name="branch_id" class="input" required data-on-open onchange="const f = this.form; [...f.location_id.options].forEach(o => o.hidden = o.value && o.dataset.branch !== this.value); if (f.location_id.selectedOptions[0]?.hidden) f.location_id.value = ''; stockSourceUi(f);"><option value="">{{ __('اختر') }}</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->name }}@if ($b->isCloud()) ({{ __('سحابي') }})@endif</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="st-tag">{{ __('العبارة الترحيبية') }}</label><input id="st-tag" name="tagline" class="input" maxlength="255" placeholder="{{ __('مثال: كل احتياجات بيتك — استلم خلال 30 دقيقة') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="st-notice">{{ __('رسالة أعلى المتجر') }}</label><input id="st-notice" name="notice" class="input" maxlength="500" placeholder="{{ __('ساعات العمل، مناطق التوصيل…') }}"></div>
        <div><label class="label" for="st-phone">{{ __('جوال التواصل') }}</label><input id="st-phone" name="phone" class="input" dir="ltr" maxlength="20" placeholder="05xxxxxxxx"></div>
        <div class="fd-sec">{{ __('المخزون') }}</div>
        @php $srcHelp = ['location' => __('يُعرض رصيد موقع التجهيز وحده، ومنه يُحجز ويُخصم.'), 'branch' => __('يُعرض مجموع المتاح في كل مواقع الفرع، ويُجهَّز الطلب من الموقع الذي يغطيه.'), 'all' => __('يُعرض مجموع المتاح في كل الفروع النشطة، ويُجهَّز الطلب من موقع التجهيز إن غطّاه، وإلا من الموقع الذي يغطيه بأكبر رصيد، ويمكن تحويله من صفحة الطلب.')]; @endphp
        <div><label class="label" for="st-src">{{ __('مصدر المخزون') }}</label><select id="st-src" name="stock_source" class="input" data-on-open onchange="stockSourceUi(this.form)">@foreach (\App\Models\OnlineStore::STOCK_SOURCES as $k => $label)<option value="{{ $k }}" data-help="{{ $srcHelp[$k] }}">{{ __($label) }}</option>@endforeach</select><div id="st-src-help" class="mt-1 text-xs text-slate-500">{{ $srcHelp['location'] }}</div></div>
        @unless (\App\Models\OnlineStore::reserveLock())
            <div><label class="label" for="st-reserve">{{ __('حجز الكمية') }}</label><select id="st-reserve" name="reserve_on" class="input">@foreach (\App\Models\OnlineStore::RESERVE_ON as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('عند وصول الطلب: لا تُباع الكمية نفسها لعميل آخر قبل قبوله، ويُفك الحجز إذا رُفض الطلب أو أُلغي.') }}</p></div>
        @endunless
        <div><label class="label" for="st-loc">{{ __('موقع التجهيز') }}</label><select id="st-loc" name="location_id" class="input" required onchange="stockSourceUi(this.form)"><option value="">{{ __('اختر') }}</option>@foreach ($branches as $b)@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $l->name }} ({{ __(Location::TYPES[$l->type] ?? $l->type) }})</option>@endforeach @endforeach</select><div class="mt-1 text-xs text-slate-500">{{ __('المعرض أو المستودع الأساسي للطلبات في الفرع المختار.') }}</div></div>
        <fieldset id="st-excl" class="sm:col-span-2" hidden>
            <legend class="label">{{ __('المواقع التي يُباع منها أونلاين') }}</legend><input type="hidden" name="stock_included_sent" value="1">
            <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                @foreach ($branches as $b)@foreach ($b->locations->where('type', '!=', 'service_center') as $l)
                    <label class="flex items-center gap-2 text-sm" data-branch="{{ $b->id }}" data-loc="{{ $l->id }}"><input type="checkbox" name="stock_included[]" value="{{ $l->id }}"> {{ $l->name }} <span class="text-xs text-slate-500">· {{ $b->name }}</span></label>
                @endforeach @endforeach
            </div>
            <div class="mt-1 text-xs text-slate-500">{{ __('أزل العلامة عن موقع لا تريد البيع منه، مثل مستودع المرتجعات أو التالف: لا يدخل رصيده في المعروض ولا يُجهَّز منه.') }}</div>
        </fieldset>
        <div class="fd-sec">{{ __('الطلبات والتوصيل') }}</div>
        <div class="sm:col-span-2"><label class="label" for="st-state">{{ __('حالة المتجر') }}</label><select id="st-state" name="state" class="input" data-on-open onchange="document.getElementById('st-state-help').textContent = this.selectedOptions[0].dataset.help">@foreach (\App\Models\OnlineStore::STATES as $k => $label)<option value="{{ $k }}" data-help="{{ ['open' => __('يرى العملاء المتجر ويطلبون منه.'), 'closed' => __('يرى العملاء المتجر ومنتجاته مع شريط «المتجر مغلق»، ولا يستطيعون الطلب.'), 'maintenance' => __('يرى العملاء صفحة الصيانة فقط، وأنت ترى المتجر كاملًا برابط «معاينة المتجر».')][$k] }}">{{ __($label) }}</option>@endforeach</select><div id="st-state-help" class="mt-1 text-xs text-slate-500">{{ __('يرى العملاء المتجر ويطلبون منه.') }}</div></div>
        <div class="flex flex-wrap items-center gap-4 sm:col-span-2">
                        <label class="flex items-center gap-2 text-sm"><input type="hidden" name="pickup" value="0"><input type="checkbox" name="pickup" value="1" checked> {{ __('استلام من الفرع') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="delivery" value="0"><input type="checkbox" name="delivery" value="1"> {{ __('توصيل') }}</label>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="own_delivery" value="0"><input type="checkbox" name="own_delivery" value="1" checked> {{ __('بمندوب المتجر') }}</label>
        </div>
        @if ($branches->contains(fn ($b) => $b->isCloud()))<p class="-mt-1 text-xs text-slate-500 sm:col-span-2">{{ __('الفرع السحابي لا يُستلم منه: يظهر «الاستلام من الفرع» للعميل فقط حين يكون في مصدر المخزون فرع له محل.') }}</p>@endif
        <label class="fd-check sm:col-span-2"><input type="hidden" name="require_login" value="0"><input type="checkbox" name="require_login" value="1" checked><span><span class="block font-medium">{{ __('دخول العميل برقم الجوال عند إتمام الطلب') }}</span><span class="text-xs text-slate-500">{{ \App\Support\Sms::available() ? __('يصله رمز تحقق برسالة نصية، ويُربط الطلب بحسابه ويتابعه من «طلباتي».') : __('يحتاج ضبط مزوّد الرسائل النصية في الخادم. حتى ذلك يطلب العميل باسمه وجواله.') }}</span></span></label>
        <div><label class="label" for="st-fee">{{ __('رسوم التوصيل') }}</label><input id="st-fee" name="delivery_fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-free">{{ __('توصيل مجاني فوق') }}</label><input id="st-free" name="free_delivery_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بدون') }}"></div>
        <div><label class="label" for="st-min">{{ __('أقل قيمة للطلب') }}</label><input id="st-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-prep">{{ __('مدة التجهيز (دقيقة)') }}</label><input id="st-prep" name="prep_minutes" type="number" min="0" max="1440" class="input" dir="ltr"></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الأسعار والعروض الترويجية هي أسعار الفرع نفسها (شاملة الضريبة). رسوم التوصيل تدخل الفاتورة كخدمة «رسوم التوصيل».') }}</p>
        <div class="fd-sec">{{ __('سياسة تعديل الطلب') }}</div>
        <p class="-mt-2 text-xs text-slate-500 sm:col-span-2">{{ __('ما يستطيعه العميل في صفحة طلبه قبل أن يبدأ الفرع التجهيز.') }}</p>
        <label class="fd-check"><input type="hidden" name="customer_cancel_items" value="0"><input type="checkbox" name="customer_cancel_items" value="1" checked><span><span class="block font-medium">{{ __('إلغاء بعض المنتجات') }}</span><span class="text-xs text-slate-500">{{ __('يُعاد حساب الإجمالي والتوصيل والعروض، ويُسترد الفرق المدفوع إلكترونيًا.') }}</span></span></label>
        <label class="fd-check"><input type="hidden" name="customer_cancel_order" value="0"><input type="checkbox" name="customer_cancel_order" value="1" checked><span><span class="block font-medium">{{ __('إلغاء الطلب كله') }}</span><span class="text-xs text-slate-500">{{ __('ويُسترد المدفوع إلكترونيًا كاملًا.') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="customer_notes" value="0"><input type="checkbox" name="customer_notes" value="1" checked><span><span class="block font-medium">{{ __('إضافة ملاحظة على الطلب') }}</span><span class="text-xs text-slate-500">{{ __('ما دام الطلب مفتوحًا، وتظهر لك في صفحة الطلب بوقتها.') }}</span></span></label>
    </x-form-dialog>

    <x-form-dialog id="dlg-zone" :label="__('منطقة توصيل')" :action="'#'">
        <div class="sm:col-span-2"><label class="label" for="z-name">{{ __('اسم المنطقة') }}</label><input id="z-name" name="name" class="input" required maxlength="120" placeholder="{{ __('مثال: شمال الرياض') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="z-areas">{{ __('الأحياء') }}</label><input id="z-areas" name="areas" class="input" maxlength="500" placeholder="{{ __('الملقا، الياسمين، النرجس، حطين') }}"><div class="mt-1 text-xs text-slate-500">{{ __('تظهر للعميل تحت المنطقة ليعرف منطقته.') }}</div></div>
        <div><label class="label" for="z-fee">{{ __('رسوم التوصيل') }}</label><input id="z-fee" name="fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('0 = مجاني') }}"></div>
        <div><label class="label" for="z-eta">{{ __('مدة التوصيل (دقيقة)') }}</label><input id="z-eta" name="eta_minutes" type="number" min="0" max="1440" class="input" dir="ltr" placeholder="{{ __('بعد التجهيز') }}"></div>
        <div><label class="label" for="z-min">{{ __('أقل قيمة للطلب') }}</label><input id="z-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('حد المتجر') }}"></div>
        <div><label class="label" for="z-free">{{ __('توصيل مجاني فوق') }}</label><input id="z-free" name="free_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('حد المتجر') }}"></div>
        <div><label class="label" for="z-sort">{{ __('الترتيب') }}</label><input id="z-sort" name="sort" type="number" min="0" max="999" class="input" dir="ltr" placeholder="{{ __('تلقائي') }}"></div>
        <label class="flex items-center gap-2 self-end pb-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" checked> {{ __('التوصيل متاح لها') }}</label>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الحقل الفارغ يأخذ شرط المتجر العام. لا يقل أقل طلب للمنطقة عن حد المتجر.') }}</p>
    </x-form-dialog>
    <script>
        // مصدر المخزون: شرح الخيار، وقائمة المواقع المستثناة (مواقع الفرع فقط في «كل مواقع الفرع»، وموقع التجهيز لا يُستثنى)
        function stockSourceUi(f) {
            const src = f.stock_source.value, box = document.getElementById('st-excl');
            document.getElementById('st-src-help').textContent = f.stock_source.selectedOptions[0]?.dataset.help ?? '';
            box.hidden = src === 'location';
            box.querySelectorAll('[data-loc]').forEach(l => {
                const off = l.dataset.loc === f.location_id.value || (src === 'branch' && l.dataset.branch !== f.branch_id.value);
                l.hidden = off;
                if (off) l.querySelector('input').checked = true; // موقع التجهيز يُباع منه دائمًا، ومواقع الفروع الأخرى خارج المصدر لا تُستثنى
            });
        }
    </script>
</x-layouts.app>
