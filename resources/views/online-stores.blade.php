@php
    use App\Models\Location;
    use App\Support\Barcode;
    $f = fn ($v) => number_format((float) $v, 2);
    // مواقع البيع أونلاين تُعرض بالإيجاب (المؤشَّر يُباع منه)، وتُحفظ مستثناةً في stock_excluded
    $storePay = app(\App\Services\StorePayments::class);
    $sellLocs = $branches->flatMap(fn ($b) => $b->locations->where('type', '!=', 'service_center')->pluck('id'))->map(fn ($id) => (int) $id)->values()->all();
    // كل متجر إلكتروني فرع مستقل (TAS-3866): فروع «متجر إلكتروني» وفروع المتاجر القائمة، والمتجر الجديد على فرع إلكتروني لا متجر عليه أو فرع جديد
    $storeBranchIds = $stores->pluck('branch_id')->map(fn ($id) => (int) $id)->all();
    // وفروع قناة «متجر إلكتروني» (BranchChannels، محلًا كانت أو بلا مقر)
    $storeBranches = $branches->filter(fn ($b) => $b->hasChannel('store') || in_array($b->id, $storeBranchIds, true));
    $newStoreBranch = $storeBranches->first(fn ($b) => $b->hasChannel('store') && ! in_array($b->id, $storeBranchIds, true))?->id ?? 'new';
    $branchCharge = \App\Platform\ExtraCharges::preview(auth()->user()->establishment_id, 'branches');
@endphp
<x-layouts.app :title="__('المتجر الإلكتروني')" :subtitle="__('متجر عام لكل فرع: يطلب العميل من جواله استلامًا أو توصيلًا، ويحجز الطلب الكمية من الموقع الذي تختاره، ثم يتحول إلى فاتورة عند التسليم.')">
    <x-slot:actions>
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">{{ __('الطلبات') }}</a>
        @php $alertsWaiting = \App\Models\StockAlert::whereIn('online_store_id', $stores->pluck('id'))->whereNull('notified_at')->count(); @endphp
        @if ($stores->contains(fn ($s) => \App\Support\Addons::storeOn($s, 'store_online_payment') || \App\Support\Addons::storeOn($s, 'store_bnpl')) || \App\Models\StoreWalletEntry::where('establishment_id', auth()->user()->establishment_id)->exists())
            <a href="{{ route('online-stores.wallet') }}" class="btn btn-ghost" data-wallet-link>{{ __('محفظة المدفوعات الإلكترونية') }}</a>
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
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-store', {state: 'open', pickup: 1, require_login: 1, customer_cancel_items: 1, customer_cancel_order: 1, customer_notes: 1, branch_id: {{ Js::from($newStoreBranch) }}, stock_source: 'location', reserve_on: 'order', stock_included: {{ json_encode($sellLocs) }}, ...{{ json_encode(collect(\App\Support\OrderUpdates::STATUSES)->mapWithKeys(fn ($v, $k) => ["order_updates[$k][text]" => __($v[2])])) }}})">+ {{ __('متجر') }}</button>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    <p class="mb-4 text-sm text-slate-500">{{ __('الأسعار: يبيع المتجر بـ«سعر الأونلاين» المحدد في نافذة الصنف، والصنف الذي ليس له سعر أونلاين يُباع بسعر المحل.') }}
        @if ($onlineList = \App\Services\PriceLists::online(auth()->user()->establishment_id))<a href="{{ route('price-lists.show', $onlineList) }}" class="underline">{{ __('قائمة سعر الأونلاين') }}</a>@endif</p>

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($stores as $s)
            @php
                $zonesOn = $s->zones->where('is_active', true);
                $codOff = \App\Services\StorePayments::codSwitchedOff($s);
                $codShown = $storePay->cod($s);
                $online = $storePay->methods($s);
                $addonsOn = count(\App\Support\Addons::storeEnabled($s));
                $waitingOpen = $s->openAlerts()->whereNull('notified_at')->count();
                $shareText = ($s->delivery ? __('اطلب من :store عبر الإنترنت واستلم من الفرع أو بالتوصيل', ['store' => $s->name]) : __('اطلب من :store عبر الإنترنت واستلم من الفرع', ['store' => $s->name])).': '.$s->url();
                // بطاقات الإعدادات: [المفتاح، العنوان، الرابط، الأيقونة، ملخص الحالة، روابط فرعية]
                $groups = [
                    ['payments', __('طرق الدفع'), route('online-stores.payments', $s), 'M3 6h18v12H3zM3 10h18M7 15h3',
                        collect([$codOff ? ($codShown ? __('عند الاستلام متوقف، ويظهر مؤقتًا') : __('عند الاستلام متوقف')) : __('الدفع عند الاستلام'), $online ? __(':count طرق إلكترونية', ['count' => count($online)]) : __('بلا دفع إلكتروني')])->join(' · '), []],
                    ['shipping', __('الشحن والتوصيل'), route('shipping.index', ['store' => $s->public_id]), 'M3 7h11v9H3zM14 10h4l3 3v3h-7M7 19a2 2 0 100-4 2 2 0 000 4zM17 19a2 2 0 100-4 2 2 0 000 4z',
                        collect([$s->pickup ? __('استلام من الفرع') : null,
                            $s->delivery ? ($zonesOn->isNotEmpty() ? __('توصيل لـ :count مناطق', ['count' => $zonesOn->count()]) : __('توصيل').' '.((float) $s->delivery_fee ? $f($s->delivery_fee) : __('مجاني'))) : null,
                            (float) $s->min_order ? __('أقل طلب').' '.$f($s->min_order) : null])->filter()->join(' · ') ?: __('لا استلام ولا توصيل'), []],
                    ['design', __('تصميم المتجر'), route('online-stores.design', $s), 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.6-.4-1 0-.8.7-1.4 1.5-1.4H16a5 5 0 005-5c0-4.4-4-8-9-8zM7.5 12h.01M9.5 8h.01M14.5 8h.01',
                        __('الواجهة والصفحات والقوائم'), [
                            ['editor', __('المحرر المرئي والثيمات'), route('online-stores.themes.index', $s), null],
                            ['banners', __('البنرات الإعلانية'), route('online-stores.banners', $s), null],
                            ['compare', __('المقارنة'), route('online-stores.compare', $s), \App\Services\StoreCompare::settings($s)['on'] ? '✓' : null],
                            ['maintenance', __('صفحة الصيانة'), route('online-stores.maintenance', $s), $waitingOpen ?: null],
                        ]],
                    ['addons', __('الإضافات'), route('online-stores.addons', $s), 'M12 4v16M4 12h16',
                        $addonsOn ? __(':count إضافة مفعّلة', ['count' => $addonsOn]) : __('لا إضافات مفعّلة'), []],
                ];
            @endphp
            <article class="card flex flex-col gap-0 !p-0" data-store-card="{{ $s->public_id }}">
                {{-- 1. الحالة والرابط والـQR --}}
                <div class="flex flex-col gap-4 p-4 sm:flex-row sm:p-5">
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <h3 class="text-lg font-bold leading-6">{{ $s->name }}</h3>
                            <span class="{{ $s->is_active ? 'badge badge-good' : 'badge' }} whitespace-nowrap" data-state-badge="{{ $s->state() }}">{{ ['open' => __('يستقبل طلبات'), 'closed' => __('مغلق مؤقتًا'), 'maintenance' => __('صيانة')][$s->state()] }}</span>
                        </div>
                        <p class="text-sm text-slate-500">{{ $s->branch->name }} · {{ __('التجهيز من :location', ['location' => $s->location->name]) }} · {{ $s->prep_minutes !== null ? __(':count دقيقة تجهيز', ['count' => $s->prep_minutes]) : __('مدة التجهيز غير محددة') }}</p>
                        <p class="text-xs text-slate-500">{{ __('المخزون:') }} {{ __(\App\Models\OnlineStore::STOCK_SOURCES[$s->stock_source] ?? '') }} · {{ __('الحجز:') }} {{ __(\App\Models\OnlineStore::RESERVE_ON[$s->reserveOn()]) }}</p>
                        @if ($elsewhere = $s->stockElsewhereCount())
                            {{-- TAS-3771: أصناف تظهر «نفدت الكمية» ورصيدها في مواقع أخرى، فلا يظن التاجر أن المتجر لا يقرأ المخزون --}}
                            <div class="rounded-lg border border-slate-300 bg-slate-50 px-3 py-2 text-xs text-slate-700 dark:border-slate-600 dark:bg-slate-800/60 dark:text-slate-200" data-stock-elsewhere="{{ $elsewhere }}">
                                <p class="font-semibold">{{ trans_choice('{1} صنف واحد يظهر للعملاء «نفدت الكمية» ورصيده في موقع آخر.|{2} صنفان يظهران للعملاء «نفدت الكمية» ورصيدهما في مواقع أخرى.|[3,10] :count أصناف تظهر للعملاء «نفدت الكمية» ورصيدها في مواقع أخرى.|[11,*] :count صنفًا تظهر للعملاء «نفدت الكمية» ورصيدها في مواقع أخرى.', $elsewhere, ['count' => $elsewhere]) }}</p>
                                <p class="mt-0.5">{{ __('مصدر المخزون «موقع التجهيز فقط» يعرض رصيد :location وحده. انقل الكمية إليه، أو اختر «كل مواقع الفرع» أو «كل الفروع» من «تعديل».', ['location' => $s->location->name]) }}</p>
                                @can('stock-transfer')<a href="{{ route('transfers.index') }}" class="mt-1 inline-block font-medium underline underline-offset-2">{{ __('تحويل مخزون') }}</a>@endcan
                            </div>
                        @endif
                        <div class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700">
                            <a href="{{ $s->url() }}" target="_blank" class="min-w-0 flex-1 truncate text-sm font-medium underline-offset-2 hover:underline" dir="ltr" style="text-align:right" data-store-url>{{ $s->url() }}</a>
                            <button type="button" class="shrink-0 text-xs font-medium text-slate-600 hover:underline dark:text-slate-300" onclick="navigator.clipboard?.writeText('{{ $s->url() }}').then(() => this.textContent = '{{ __('تم النسخ') }} ✓')">{{ __('نسخ') }}</button>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <a href="{{ $s->state() !== 'open' ? \App\Http\Middleware\StoreGate::previewUrl($s) : $s->url() }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm" @if ($s->state() !== 'open') data-preview-link @endif>{{ $s->state() !== 'open' ? __('معاينة المتجر') : __('فتح المتجر') }} ↗</a>
                            <a href="https://wa.me/?text={{ rawurlencode($shareText) }}" target="_blank" class="btn btn-ghost !py-1.5 text-sm">{{ __('مشاركة واتساب') }}</a>
                            <a href="{{ Barcode::qrBranded($s->url(), 600, $s->establishment) }}" download="qr-{{ $s->slug }}.svg" class="btn btn-ghost !py-1.5 text-sm">{{ __('تحميل QR') }}</a>
                        </div>
                    </div>
                    <img src="{{ Barcode::qrBranded($s->url(), 200, $s->establishment) }}" alt="QR {{ $s->name }}" class="hidden size-32 shrink-0 self-start rounded-xl border border-slate-200 bg-white p-2 sm:block dark:border-slate-700">
                </div>

                {{-- خريطة الموقع لمحركات البحث (TAS-3778): يُضيفها التاجر في Google Search Console --}}
                <p class="border-t border-slate-200 px-4 py-2 text-xs text-slate-500 sm:px-5 dark:border-slate-800" data-sitemap>{{ __('خريطة الموقع لمحركات البحث:') }}
                    <a href="{{ \App\Support\StoreDomain::route('store.sitemap', $s->slug) }}" target="_blank" class="font-mono underline" dir="ltr">{{ \App\Support\StoreDomain::route('store.sitemap', $s->slug) }}</a>
                    <span class="block">{{ __('أضفها في Google Search Console ليفهرس المنتجات والأقسام أسرع.') }}</span></p>

                {{-- 2. الإعدادات مجمّعة --}}
                <div class="border-t border-slate-200 p-4 sm:p-5 dark:border-slate-800">
                    <div class="mb-3 flex items-center gap-2">
                        <h4 class="text-sm font-bold">{{ __('الإعدادات') }}</h4>
                        <span class="ms-auto"></span>
                        <button type="button" class="btn btn-ghost !py-1.5 text-sm" data-edit-store="{{ $s->public_id }}" onclick="openForm('dlg-store', {{ json_encode($s->only(['name', 'name_en', 'slug', 'branch_id', 'location_id', 'stock_source', 'reserve_on', 'tagline', 'notice', 'phone', 'prep_minutes']) + ['stock_included' => array_values(array_diff($sellLocs, array_map('intval', $s->stock_excluded ?? []))), 'state' => $s->state(), 'pickup' => $s->pickup, 'delivery' => $s->delivery, 'own_delivery' => $s->own_delivery, 'require_login' => $s->require_login, 'login_at' => $s->login_at,] + collect(\App\Support\StoreTracking::ids($s))->mapWithKeys(fn ($v, $k) => ["tracking[$k]" => $v])->all() + [ 'customer_cancel_items' => $s->customer_cancel_items, 'customer_cancel_order' => $s->customer_cancel_order, 'customer_notes' => $s->customer_notes, ...collect(\App\Support\OrderUpdates::settings($s))->flatMap(fn ($v, $k) => ["order_updates[$k][on]" => $v['on'], "order_updates[$k][text]" => $v['text']])->all(), 'delivery_fee' => (float) $s->delivery_fee, 'free_delivery_over' => $s->free_delivery_over, 'min_order' => (float) $s->min_order]) }}, '{{ route('online-stores.update', $s) }}')">{{ __('تعديل') }}</button>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2" data-store-settings>
                        @foreach ($groups as [$key, $title, $href, $icon, $summary, $subs])
                            <div class="flex items-start gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-slate-400 dark:border-slate-700 dark:hover:border-slate-500" data-group="{{ $key }}">
                                <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><svg class="size-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg></span>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ $href }}" class="font-semibold hover:underline" data-{{ $key }}-link>{{ $title }}</a>
                                    <p class="mt-0.5 text-xs text-slate-500" @if ($key === 'payments') data-cod-state="{{ $codOff ? ($codShown ? 'forced' : 'off') : 'on' }}" @endif>{{ $summary }}</p>
                                    @if ($subs)
                                        <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                                            @foreach ($subs as [$sk, $sl, $sh, $sb])<a href="{{ $sh }}" class="text-slate-700 underline-offset-2 hover:underline dark:text-slate-200" data-{{ $sk }}-link>{{ $sl }}@if ($sb) <span class="tabular-nums text-slate-500">{{ $sb }}</span>@endif</a>@endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- 3. الطلبات --}}
                <div class="mt-auto flex flex-wrap items-center gap-2 border-t border-slate-200 px-4 py-3 text-sm sm:px-5 dark:border-slate-800">
                    <span class="text-slate-500">{{ __(':count طلب · :open مفتوح', ['count' => $s->orders_count, 'open' => $s->open_count]) }}</span>
                    <span class="ms-auto"></span>
                    <a href="{{ route('online-stores.overview', ['store' => $s->public_id]) }}" class="btn btn-ghost !py-1.5 text-sm" data-overview-link>{{ __('نظرة عامة') }}</a>
                    <a href="{{ route('online-orders.index') }}" class="btn btn-ghost !py-1.5 text-sm">{{ __('الطلبات') }}</a>
                </div>
            </article>
        @empty
            <div class="card text-center text-slate-500 lg:col-span-2">{{ __('لا يوجد متجر بعد. أنشئ متجرًا لفرع واطبع رمز QR في المحل أو شاركه في واتساب وإنستقرام.') }}</div>
        @endforelse
    </div>

    <x-form-dialog id="dlg-store" :label="__('متجر')" :action="route('online-stores.store')" wide :tabs="true">
        <div class="fd-sec">{{ __('المتجر') }}</div>
        <div><label class="label" for="st-name">{{ __('اسم المتجر') }}</label><input id="st-name" name="name" class="input" required maxlength="120"></div>
        <div><label class="label" for="st-name-en">{{ __('اسم المتجر بالإنجليزية') }}</label><input id="st-name-en" name="name_en" class="input" dir="ltr" maxlength="120" placeholder="{{ __('يظهر في الواجهة الإنجليزية — اختياري') }}"></div>
        <div><label class="label" for="st-slug">{{ __('الرابط') }}</label><div class="flex items-center gap-1" dir="ltr"><span class="text-xs text-slate-500">{{ url('/s') }}/</span><input id="st-slug" name="slug" class="input" required minlength="3" maxlength="40" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="riyadh"></div></div>
        <div><label class="label" for="st-branch">{{ __('فرع المتجر') }}</label><select id="st-branch" name="branch_id" class="input" required data-on-open onchange="document.getElementById('st-branch-note').hidden = this.value !== 'new'; stockSourceUi(this.form);"><option value="new">{{ __('فرع جديد للمتجر') }}</option>@foreach ($storeBranches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->name }} ({{ $b->siteTypeLabel() }})</option>@endforeach</select>
            <p id="st-branch-note" class="mt-1 text-xs text-slate-500" data-store-branch-note>{{ __('كل متجر إلكتروني فرع في منشأتك من نوع «متجر إلكتروني»، يُنشأ باسم المتجر ويُحسب في اشتراكك كأي فرع.') }}@if ($branchCharge > 0) {{ __('سيُضاف :amount ريال إلى فاتورتك القادمة عن المدة المتبقية من اشتراكك.', ['amount' => number_format($branchCharge, 2)]) }}@endif</p></div>
        <div class="sm:col-span-2"><label class="label" for="st-tag">{{ __('العبارة الترحيبية') }}</label><input id="st-tag" name="tagline" class="input" maxlength="255" placeholder="{{ __('مثال: كل احتياجات بيتك — استلم خلال 30 دقيقة') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="st-notice">{{ __('رسالة أعلى المتجر') }}</label><input id="st-notice" name="notice" class="input" maxlength="500" placeholder="{{ __('ساعات العمل، مناطق التوصيل…') }}"></div>
        <div><label class="label" for="st-phone">{{ __('جوال التواصل') }}</label><input id="st-phone" name="phone" class="input" dir="ltr" maxlength="20" placeholder="05xxxxxxxx"></div>
        <div class="fd-sec">{{ __('المخزون') }}</div>
        @php $srcHelp = ['location' => __('يُعرض رصيد موقع التجهيز وحده، ومنه يُحجز ويُخصم.'), 'branch' => __('يُعرض مجموع المتاح في كل مواقع الفرع، ويُجهَّز الطلب من الموقع الذي يغطيه.'), 'all' => __('يُعرض مجموع المتاح في كل الفروع النشطة، ويُجهَّز الطلب من موقع التجهيز إن غطّاه، وإلا من الموقع الذي يغطيه بأكبر رصيد، ويمكن تحويله من صفحة الطلب.')]; @endphp
        <div><label class="label" for="st-src">{{ __('مصدر المخزون') }}</label><select id="st-src" name="stock_source" class="input" data-on-open onchange="stockSourceUi(this.form)">@foreach (\App\Models\OnlineStore::STOCK_SOURCES as $k => $label)<option value="{{ $k }}" data-help="{{ $srcHelp[$k] }}">{{ __($label) }}</option>@endforeach</select><div id="st-src-help" class="mt-1 text-xs text-slate-500">{{ $srcHelp['location'] }}</div></div>
        @unless (\App\Models\OnlineStore::reserveLockFor(auth()->user()->establishment))
            <div><label class="label" for="st-reserve">{{ __('حجز الكمية') }}</label><select id="st-reserve" name="reserve_on" class="input">@foreach (\App\Models\OnlineStore::RESERVE_ON as $k => $label)<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
                <p class="mt-1 text-xs text-slate-500">{{ __('عند وصول الطلب: لا تُباع الكمية نفسها لعميل آخر قبل قبوله، ويُفك الحجز إذا رُفض الطلب أو أُلغي.') }}</p></div>
        @endunless
        <div><label class="label" for="st-loc">{{ __('موقع التجهيز') }}</label><select id="st-loc" name="location_id" class="input" required onchange="stockSourceUi(this.form)"><option value="">{{ __('اختر') }}</option>@foreach ($branches as $b)@if ($b->locations->isNotEmpty())<optgroup label="{{ $b->name }}">@foreach ($b->locations as $l)<option value="{{ $l->id }}" data-branch="{{ $b->id }}">{{ $l->name }} ({{ __(Location::TYPES[$l->type] ?? $l->type) }})</option>@endforeach</optgroup>@endif @endforeach</select><div class="mt-1 text-xs text-slate-500">{{ __('المعرض أو المستودع الذي تُجهَّز منه الطلبات، في أي فرع من فروعك.') }}</div></div>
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
        <div class="sm:col-span-2"><label class="label" for="st-login-at">{{ __('متى يُطلب رمز التحقق؟') }}</label>
            <select id="st-login-at" name="login_at" class="input">
                <option value="start">{{ __('قبل صفحة إتمام الطلب') }}</option>
                <option value="confirm">{{ __('عند تأكيد الطلب، بعد اختيار الشحن والدفع') }}</option>
            </select>
            <p class="mt-1 text-xs text-slate-500">{{ __('الخيار الثاني يرى فيه العميل الشحن والدفع والإجمالي أولًا، فلا يتوقف قبل أن يعرف التكلفة.') }}</p></div>
        <div><label class="label" for="st-fee">{{ __('رسوم التوصيل') }}</label><input id="st-fee" name="delivery_fee" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-free">{{ __('توصيل مجاني فوق') }}</label><input id="st-free" name="free_delivery_over" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="{{ __('بدون') }}"></div>
        <div><label class="label" for="st-min">{{ __('أقل قيمة للطلب') }}</label><input id="st-min" name="min_order" type="number" step="0.01" min="0" class="input" dir="ltr" placeholder="0"></div>
        <div><label class="label" for="st-prep">{{ __('مدة التجهيز (دقيقة)') }}</label><input id="st-prep" name="prep_minutes" type="number" min="0" max="1440" class="input" dir="ltr"><p class="mt-1 text-xs text-slate-500">{{ __('يظهر للعميل في صفحة المنتج وإتمام الطلب. مطلوب مع الاستلام من الفرع، ولا يظهر شيء قبل ضبطه.') }}</p></div>
        <p class="text-xs text-slate-500 sm:col-span-2">{{ __('الأسعار والعروض الترويجية هي أسعار الفرع نفسها (شاملة الضريبة). رسوم التوصيل تدخل الفاتورة كخدمة «رسوم التوصيل».') }}</p>
        <div class="fd-sec">{{ __('سياسة تعديل الطلب') }}</div>
        <p class="-mt-2 text-xs text-slate-500 sm:col-span-2">{{ __('ما يستطيعه العميل في صفحة طلبه قبل أن يبدأ الفرع التجهيز.') }}</p>
        <label class="fd-check"><input type="hidden" name="customer_cancel_items" value="0"><input type="checkbox" name="customer_cancel_items" value="1" checked><span><span class="block font-medium">{{ __('إلغاء بعض المنتجات') }}</span><span class="text-xs text-slate-500">{{ __('يُعاد حساب الإجمالي والتوصيل والعروض، ويُسترد الفرق المدفوع إلكترونيًا.') }}</span></span></label>
        <label class="fd-check"><input type="hidden" name="customer_cancel_order" value="0"><input type="checkbox" name="customer_cancel_order" value="1" checked><span><span class="block font-medium">{{ __('إلغاء الطلب كله') }}</span><span class="text-xs text-slate-500">{{ __('ويُسترد المدفوع إلكترونيًا كاملًا.') }}</span></span></label>
        <label class="fd-check sm:col-span-2"><input type="hidden" name="customer_notes" value="0"><input type="checkbox" name="customer_notes" value="1" checked><span><span class="block font-medium">{{ __('إضافة ملاحظة على الطلب') }}</span><span class="text-xs text-slate-500">{{ __('ما دام الطلب مفتوحًا، وتظهر لك في صفحة الطلب بوقتها.') }}</span></span></label>
        {{-- رسائل حالة الطلب للعميل (TAS-3280): SMS من رصيد الرسائل، ولكل حالة نص بمتغيرات --}}
        <div class="fd-sec">{{ __('رسائل حالة الطلب') }}</div>
        <p class="-mt-2 text-xs text-slate-500 sm:col-span-2">{{ __('رسالة SMS لجوال العميل حين تتغير حالة طلبه، من رصيد الرسائل. المتغيرات: :vars', ['vars' => implode(' ', \App\Support\OrderUpdates::VARIABLES)]) }}</p>
        @foreach (\App\Support\OrderUpdates::STATUSES as $k => [$label, $hint])
            <div class="sm:col-span-2 space-y-2">
                <label class="fd-check"><input type="hidden" name="order_updates[{{ $k }}][on]" value="0"><input type="checkbox" name="order_updates[{{ $k }}][on]" value="1"><span><span class="block font-medium">{{ __($label) }}</span><span class="text-xs text-slate-500">{{ __($hint) }}</span></span></label>
                <textarea name="order_updates[{{ $k }}][text]" class="input" rows="2" maxlength="300" aria-label="{{ __('نص رسالة «:status»', ['status' => __($label)]) }}"></textarea>
            </div>
        @endforeach
        {{-- أكواد التتبع والتسويق (TAS-3778): المعرّف فقط، والسكربت الرسمي يكتبه المتجر ويطلق زيارة الصفحة والإضافة للسلة وبدء الدفع والشراء --}}
        <div class="fd-sec">{{ __('التتبع والتسويق') }}</div>
        <p class="-mt-2 text-xs text-slate-500 sm:col-span-2">{{ __('الصق معرّف كل منصة فقط. يقيس المتجر الزيارات والإضافة إلى السلة وبدء الدفع والشراء بقيمته، لتقيس حملاتك الإعلانية.') }}</p>
        @foreach (\App\Support\StoreTracking::PLATFORMS as $key => [$tLabel, $tExample])
            <div><label class="label" for="st-tr-{{ $key }}">{{ $tLabel }}</label><input id="st-tr-{{ $key }}" name="tracking[{{ $key }}]" class="input font-mono text-sm" dir="ltr" maxlength="60" placeholder="{{ $tExample }}" autocomplete="off"></div>
        @endforeach
    </x-form-dialog>

    <script>
        // رابط مباشر إلى حقل في نافذة متجر (?edit=<public_id>&focus=phone) من شريط الجاهزية (TAS-3778)
        addEventListener('DOMContentLoaded', () => {
            const q = new URLSearchParams(location.search), b = q.get('edit') && document.querySelector('[data-edit-store="' + CSS.escape(q.get('edit')) + '"]');
            if (!b) return;
            b.click();
            const f = q.get('focus') && document.querySelector('#dlg-store [name="' + CSS.escape(q.get('focus')) + '"]');
            if (f) setTimeout(() => { f.scrollIntoView({block: 'center'}); f.focus(); }, 60);
        });
        // مصدر المخزون: شرح الخيار، وقائمة المواقع المستثناة (مواقع الفرع فقط في «كل مواقع الفرع»، وموقع التجهيز لا يُستثنى)
        function stockSourceUi(f) {
            const src = f.stock_source.value, box = document.getElementById('st-excl');
            document.getElementById('st-src-help').textContent = f.stock_source.selectedOptions[0]?.dataset.help ?? '';
            box.hidden = src === 'location';
            box.querySelectorAll('[data-loc]').forEach(l => {
                const off = l.dataset.loc === f.location_id.value || (src === 'branch' && l.dataset.branch !== f.location_id.selectedOptions[0]?.dataset.branch);
                l.hidden = off;
                if (off) l.querySelector('input').checked = true; // موقع التجهيز يُباع منه دائمًا، ومواقع الفروع الأخرى خارج المصدر لا تُستثنى
            });
        }
    </script>
</x-layouts.app>
