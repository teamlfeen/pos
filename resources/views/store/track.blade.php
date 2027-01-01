@extends('store.layout')
@php
    use App\Models\OnlineOrder;
    $pickBranch = $order->branch ?? $store->branch; // فرع الاستلام الذي اختاره العميل
    $f = fn ($v) => number_format((float) $v, 2);
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');
    $tz = config('app.display_timezone');
    $steps = $order->timeline();
    $reached = array_search($order->stage(), array_column($steps, 0), true);
    $mine = $customer && $customer->id === $order->party_id;
    $digital = \App\Models\DigitalDelivery::with('product', 'order:id,number,public_token', 'invoice:id,number')->where('online_order_id', $order->id)->orderBy('id')->get();
    $deliveredIds = $digital->whereNull('revoked_at')->pluck('product_id')->all();
    // المنتجات الرقمية المسلَّمة كلها (BUG-5113): «تم التسليم» ولو بقيت الفاتورة للمتجر
    $digitalDone = $order->status === 'new' && $order->digitalDelivered();
    // إلغاء بعض المنتجات (TAS-2783): قبل بدء التجهيز، ولطلبات متجرنا، وفيه أكثر من قطعة
    $editable = $store->customer_cancel_items && $order->status === 'new' && ! $order->source && ! $order->invoice_id && $order->items->sum(fn ($i) => (float) $i->quantity) > 1;
    // ملاحظة العميل وإلغاء الطلب كله حسب سياسة المتجر
    $firstNote = trim(\Illuminate\Support\Str::before((string) $order->notes, 'تعذّر'), ' —'); // ملاحظة الطلب بلا ما يكتبه النظام عن الاسترداد
    $canNote = $store->customer_notes && $order->isOpen() && ! in_array($order->status, OnlineOrder::UNPAID, true) && ! $order->source;
    $delivery = (float) $order->total - (float) $order->subtotal;
    $saved = $order->items->sum(fn ($i) => (float) $i->discount);
@endphp
@section('title', __('طلب :number', ['number' => $order->number]).' — '.$store->title())
@section('og')<meta name="robots" content="noindex">@endsection

@section('content')
    {{-- مسار التنقل بلون المتجر --}}
    <div class="-mx-4 -mt-6 mb-6 bg-brand-600/10 px-4 py-5 lg:-mx-8 lg:px-8 2xl:-mx-12 2xl:px-12 dark:bg-brand-600/15">
        <nav class="flex flex-wrap items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300" aria-label="{{ __('مسار التنقل') }}" data-track-links>
            <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
            @if ($mine)<a href="{{ \App\Support\StoreDomain::route('store.orders', $store->slug) }}" class="hover:underline">{{ __('طلباتي') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>@endif
            <span class="font-semibold text-slate-900 dark:text-white" dir="ltr">{{ $order->number }}</span>
            <a href="?lang={{ app()->getLocale() === 'ar' ? 'en' : 'ar' }}" data-lang-switch class="sr-only">{{ app()->getLocale() === 'ar' ? 'English' : 'العربية' }}</a>
        </nav>
    </div>

    <div class="mx-auto grid max-w-6xl items-start gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-5">
            {{-- الحالة والمراحل --}}
            <section class="card !p-5 sm:!p-6" data-track-status>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div class="text-xs text-slate-500">{{ __('رقم الطلب') }}</div>
                        <h1 class="text-2xl font-bold tabular-nums" dir="ltr">{{ $order->number }}</h1>
                        <div class="mt-1 text-sm text-slate-500"><time datetime="{{ $order->created_at->toIso8601String() }}">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</time></div>
                    </div>
                    @if ($digitalDone)<span class="badge badge-good !px-3 !py-1 !text-sm" data-digital-done>{{ __('تم التسليم') }}</span>@else<span class="{{ OnlineOrder::TONES[$order->status] }} !px-3 !py-1 !text-sm">{{ $order->statusLabel() }}</span>@endif
                </div>
                    @if ($order->status === 'preorder')<p class="mt-3 text-sm text-slate-500">{{ __('استلمنا طلبك المسبق، وسنبلغك حين يصل المنتج.') }}@if ($order->preorder_eta) {{ __('الوصول المتوقع: :date.', ['date' => $order->preorder_eta->format('Y-m-d')]) }}@endif</p>
                    @elseif ($digitalDone)<p class="mt-3 text-sm font-semibold">{{ __('سُلِّمت مشترياتك الرقمية، وتجدها أدناه.') }}</p>
                    @elseif ($order->status === 'new' && $order->digitalGoods())<p class="mt-3 text-sm text-slate-500">{{ __('استلمنا طلبك، ويسلّمك المتجر منتجاتك الرقمية في هذه الصفحة قريبًا.') }}</p>
                    @elseif ($order->status === 'new' && $order->fulfilment === 'digital' && $order->items->every(fn ($i) => $i->product?->isDigital()))<p class="mt-3 text-sm text-slate-500">{{ __('استلمنا طلبك، ويجهّزه المتجر ثم يسلّمك منتجاتك الرقمية في هذه الصفحة.') }}</p>
                    @elseif ($order->status === 'new')<p class="mt-3 text-sm text-slate-500">{{ __('استلمنا طلبك، وسنؤكده خلال دقائق.') }}</p>
                    @elseif ($order->status === 'accepted')<p class="mt-3 text-sm text-slate-500">{{ $store->prep_minutes !== null ? __('نجهّز طلبك الآن — حوالي :n دقيقة.', ['n' => $store->prep_minutes]) : __('نجهّز طلبك الآن.') }}</p>
                    @elseif ($order->status === 'ready' && $order->shipping_carrier_id)<p class="mt-3 text-sm font-semibold">{{ __('طلبك جاهز وسيُسلَّم إلى :carrier قريبًا.', ['carrier' => $order->carrier_name]) }}</p>
                    @elseif ($order->status === 'ready')<p class="mt-3 text-sm font-semibold">{{ $order->fulfilment === 'delivery' ? __('طلبك جاهز وسيخرج مع المندوب قريبًا.') : __('طلبك جاهز — تفضّل باستلامه من :branch.', ['branch' => $pickBranch->name]) }}</p>
                    @elseif ($order->status === 'out_for_delivery' && $order->awb)<p class="mt-3 text-sm font-semibold">{{ $order->stage() === 'delivered' ? __('وصل طلبك. شكرًا لك!') : ($order->awaitingPickup() ? __('صدرت بوليصة طلبك، وينتظر أن تستلمه :carrier.', ['carrier' => $order->carrier_name]) : __('طلبك مع :carrier: :status.', ['carrier' => $order->carrier_name, 'status' => __(\App\Shipping\Carrier::STATUSES[$order->shipment_status] ?? 'في الطريق')])) }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('رقم الشحنة') }} <bdi class="font-mono font-semibold" dir="ltr">{{ $order->awb }}</bdi>@if ($u = $order->trackingUrl()) · <a class="underline" href="{{ $u }}" target="_blank" rel="noopener">{{ __('تتبّعها لدى الشركة') }}</a>@endif</p>
                    @elseif ($order->status === 'out_for_delivery' && $order->arrived_at)<p class="mt-3 text-sm font-semibold">🛵 {{ __('وصل المندوب إلى موقعك — جهّز المبلغ (نقد أو شبكة).') }}</p>
                    @elseif ($order->status === 'out_for_delivery')<p class="mt-3 text-sm font-semibold">{{ __('طلبك مع المندوب في الطريق إليك.') }}@if ($order->eta_minutes && $order->out_at) {{ __('يصل تقريبًا :time', ['time' => $order->out_at->copy()->addMinutes($order->eta_minutes)->timezone('Asia/Riyadh')->format('g:i')]) }} {{ $order->out_at->copy()->addMinutes($order->eta_minutes)->timezone('Asia/Riyadh')->format('A') === 'AM' ? __('ص') : __('م') }}.@endif</p>
                    @elseif ($order->status === 'pending_payment')<p class="mt-3 text-sm text-slate-500">{{ __('لم يكتمل الدفع بعد، ولا يصل طلبك إلى المتجر حتى تدفع.') }}</p>
                        <a href="{{ \App\Support\StoreDomain::route('store.pay', $order->public_token) }}" class="btn btn-primary mt-3 w-full" data-pay-link>{{ __('أكمل الدفع') }}</a>
                    @elseif ($order->status === 'unpaid')<p class="mt-3 text-sm text-slate-500">{{ __('انتهت مهلة الدفع فأُغلق الطلب. يمكنك الطلب من جديد.') }}</p>
                    @elseif ($order->status === 'cancelled')<p class="mt-3 text-sm text-rose-600">{{ __('أُلغي الطلب') }} — {{ $order->cancel_reason }}</p>
                    @else<p class="mt-3 text-sm text-slate-500">{{ __('شكرًا لك! تم التسليم.') }}</p>
                        @if (\App\Services\ProductReviews::reviewable($order))
                            @php $rl = \App\Services\ProductReviews::lines($order); $done = $rl->whereNotNull('review')->count(); @endphp
                            @if ($rl->isNotEmpty())
                                <a href="{{ \App\Support\StoreDomain::route('store.review', $order->public_token) }}" class="{{ $done < $rl->count() ? 'btn btn-primary' : 'btn btn-ghost' }} mt-3 w-full" data-review-link>
                                    <span aria-hidden="true">★</span> {{ $done < $rl->count() ? __('قيّم مشترياتك') : __('تقييماتك') }}@if ($done && $done < $rl->count()) <span class="tabular-nums opacity-70">({{ $done }}/{{ $rl->count() }})</span>@endif
                                </a>
                            @endif
                        @endif
                    @endif
                @if ($payRequest || $lfeenOn)
                    @include('store.lfeen-pay-share')
                @endif
                @if (! in_array($order->status, ['cancelled', ...OnlineOrder::UNPAID], true))
                    {{-- المراحل في خط زمني (TAS-3301): عمودي في الجوال وأفقي في الشاشات الواسعة، ووقت كل مرحلة تحتها --}}
                    @php
                        $stepIcons = ['preorder' => 'clock', 'new' => 'receipt', 'accepted' => 'box', 'ready' => 'bag', 'out_for_delivery' => 'truck', 'delivered' => 'home', 'completed' => $order->shipping_carrier_id ? 'check' : 'home'];
                        $last = count($steps) - 1;
                    @endphp
                    <div class="mt-6" data-steps>
                        @include('store.timeline', ['items' => array_map(fn ($n) => [
                            'icon' => $stepIcons[$steps[$n][0]] ?? 'check', 'title' => $steps[$n][1],
                            'text' => $steps[$n][2] ? $steps[$n][2]->timezone($tz)->format('H:i') : null,
                            'state' => $reached === false || $n > $reached ? 'todo' : ($n < $reached || $n === $last ? 'done' : 'current'),
                        ], array_keys($steps))])
                    </div>
                @endif
            </section>

            {{-- التحميل أول ما يراه العميل بعد الحالة (BUG-5113) --}}
            @if ($digital->isNotEmpty())
                <section class="card" data-track-digital>
                    <h2 class="mb-1 font-bold">{{ __('منتجاتك الرقمية') }}</h2>
                    <p class="mb-3 text-sm text-slate-500">{{ __('سُلِّمت بعد تأكيد الدفع. احتفظ بها ولا تشاركها مع أحد.') }}</p>
                    @include('digital._items', ['rows' => $digital, 'inline' => false])
                </section>
            @elseif ($order->fulfilment === 'digital' && in_array($order->status, OnlineOrder::UNPAID, true))
                <section class="card text-sm text-slate-500">{{ __('تصلك منتجاتك الرقمية هنا فور تأكيد الدفع.') }}</section>
            @endif

            {{-- المنتجات بصورها، وإلغاء بعضها قبل التجهيز --}}
            <section class="card !p-0" data-track-items>
                <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4 dark:border-slate-800">
                    <h2 class="font-bold">{{ __('المنتجات') }} <span class="text-sm font-normal text-slate-500">({{ $q($order->items->sum('quantity')) }})</span></h2>
                    @if ($editable)<button type="button" class="btn btn-ghost !px-3 !py-1.5 text-sm" data-edit-items aria-expanded="false">{{ __('إلغاء بعض المنتجات') }}</button>@endif
                </div>
                <form method="POST" action="{{ route('store.cancel-items', $order->public_token) }}" data-items-form>@csrf
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @foreach ($order->items as $i)
                            @php
                                $p = $i->product;
                                $thumb = $p?->thumbUrl() ?? $p?->parent?->thumbUrl();
                                $url = $p ? \App\Support\StoreDomain::route('store.product', [$store->slug, $p->parent?->public_id ?? $p->public_id]).($p->parent_id ? '?v='.$p->public_id : '') : null;
                                $locked = in_array($i->product_id, $deliveredIds, true);
                            @endphp
                            <li class="flex gap-4 px-5 py-4" data-item="{{ $i->id }}">
                                <a @if ($url) href="{{ $url }}" @endif class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-xl bg-slate-100 dark:bg-slate-800">
                                    @if ($thumb)<img src="{{ $thumb }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                    @else<span class="text-2xl font-bold text-slate-300 dark:text-slate-600">{{ mb_substr(trim($p?->parent?->label() ?? $i->name), 0, 1) }}</span>@endif
                                </a>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            @if ($url)<a href="{{ $url }}" class="font-semibold leading-6 hover:underline">{{ $p->parent?->label() ?? $p->label() }}</a>@else<span class="font-semibold leading-6">{{ $i->name }}</span>@endif
                                            @if ($p?->parent_id)<div class="text-sm text-slate-500">{{ $p->variantLabel() }}</div>@endif
                                            <div class="mt-0.5 text-xs text-slate-500"><bdi>{{ $q($i->quantity) }} {{ $i->unit_name }}</bdi> × <span class="tabular-nums">{{ $f((float) $i->line_total / max(0.001, (float) $i->quantity)) }}</span>@if ($p?->sku) · <bdi dir="ltr">{{ $p->sku }}</bdi>@endif</div>
                                            @if ($i->modifiers)<div class="mt-0.5 text-xs text-slate-600 dark:text-slate-300">+ {{ $i->modifiersText() }}</div>@endif @if ($i->form)@include('partials.order-form-rows', ['form' => $i->form])@endif
                                            @if ($i->note)<div class="mt-0.5 text-xs text-slate-500">{{ __('ملاحظتك:') }} {{ $i->note }}</div>@endif
                                            @if ($i->promotion_name)<div class="mt-1 text-xs text-emerald-700 dark:text-emerald-400">🏷 <bdi>{{ $i->promotion_name }}</bdi></div>@endif
                                        </div>
                                        <div class="shrink-0 text-end font-semibold tabular-nums">{{ $f($i->line_total) }}</div>
                                    </div>
                                    @if ($editable)
                                        <div class="mt-3 hidden flex-wrap items-center gap-3 rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60" data-cancel-row>
                                            @if ($locked)<span class="text-slate-500">{{ __('سُلِّم رقميًا، فلا يُلغى.') }}</span>
                                            @elseif ((float) $i->quantity > 1 && floor((float) $i->quantity) == (float) $i->quantity)
                                                {{-- منتج واحد في الطلب: تُقلَّل كميته فقط، فإلغاؤه كله إلغاء للطلب (#47) --}}
                                                @php $maxCancel = $order->items->count() === 1 ? (int) $i->quantity - 1 : (int) $i->quantity; @endphp
                                                <label for="ci-{{ $i->id }}">{{ __('الكمية الملغاة') }}</label>
                                                <select id="ci-{{ $i->id }}" name="items[{{ $i->id }}]" class="input !w-auto !py-1" data-cancel-qty data-all="{{ (int) $i->quantity }}">
                                                    @for ($k = 0; $k <= $maxCancel; $k++)<option value="{{ $k }}">{{ $k === 0 ? __('لا شيء') : ($k === (int) $i->quantity ? __('الكل (:n)', ['n' => $k]) : $k) }}</option>@endfor
                                                </select>
                                            @else
                                                <label class="flex items-center gap-2"><input type="checkbox" name="items[{{ $i->id }}]" value="{{ (float) $i->quantity }}" data-cancel-qty> {{ __('ألغِ هذا المنتج') }}</label>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($editable)
                        <div class="hidden flex-wrap items-center justify-between gap-3 border-t border-slate-100 px-5 py-4 dark:border-slate-800" data-cancel-bar>
                            <p class="text-xs text-slate-500">{{ __('نعيد حساب الإجمالي والتوصيل والعروض، ويُسترد الفرق إن كنت دفعت إلكترونيًا.') }}</p>
                            <button class="btn btn-primary" data-cancel-submit disabled>{{ __('إلغاء المنتجات المختارة') }}</button>
                            <p class="hidden w-full text-xs text-rose-600 dark:text-rose-400" data-cancel-all-hint>{{ __('اخترت كل المنتجات، وسياسة المتجر لا تسمح بإلغاء الطلب — تواصل مع المتجر.') }}</p>
                        </div>
                    @endif
                </form>
                @if ($order->removed_items)
                    <div class="border-t border-slate-100 px-5 py-4 dark:border-slate-800" data-removed>
                        <div class="mb-2 text-sm font-semibold text-slate-500">{{ __('منتجات ألغيتها') }}</div>
                        @foreach ($order->removed_items as $r)
                            <div class="flex justify-between py-1 text-sm text-slate-500"><span class="line-through">{{ $q($r['quantity']) }} × {{ $r['name'] }}</span><span class="tabular-nums line-through">{{ $f($r['amount']) }}</span></div>
                        @endforeach
                    </div>
                @endif
            </section>

            @if ($order->awb && $order->shipment_events)
                <section class="card" data-shipment>
                    <h2 class="mb-2 font-bold">{{ __('سجل الشحنة') }}</h2>
                    <ol class="space-y-1.5 text-sm">
                        @foreach (array_reverse($order->shipment_events) as $e)
                            <li class="flex gap-3"><span class="w-24 shrink-0 text-xs tabular-nums text-slate-500" dir="ltr">{{ filled($e['at'] ?? null) ? \Illuminate\Support\Carbon::parse($e['at'])->timezone($tz)->format('m-d H:i') : '' }}</span><span>{{ $e['text'] }}@if (! empty($e['city'])) <span class="text-slate-500">— {{ $e['city'] }}</span>@endif</span></li>
                        @endforeach
                    </ol>
                </section>
            @endif

            @if ($order->deliver_on)
                <section class="card flex items-center gap-3" data-track-slot>
                    <span class="text-2xl" aria-hidden="true">🗓</span>
                    <div><div class="text-xs text-slate-500">{{ $order->fulfilment === 'pickup' ? __('موعد الاستلام') : __('موعد التسليم') }}</div>
                        <b>{{ \App\Support\Gifting::dayLabel($order->deliver_on) }}</b> · <bdi>{{ \App\Support\Gifting::windowLabel($order->deliver_window) }}</bdi></div>
                </section>
            @endif
            @if ($order->gift)
                <section class="card" data-track-gift>
                    <h2 class="mb-2 font-bold">🎁 {{ __('طلبك هدية') }}</h2>
                    <div class="text-sm">{{ __('إلى:') }} <b>{{ $order->gift['name'] }}</b>@if (! empty($order->gift['phone'])) · <bdi dir="ltr">{{ $order->gift['phone'] }}</bdi>@endif</div>
                    @if (! empty($order->gift['message']))<div class="mt-2 whitespace-pre-line rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60">«{{ $order->gift['message'] }}»</div>@endif
                    @if (! empty($order->gift['hide_price']))<div class="mt-2 text-xs text-slate-500">{{ __('لن يظهر السعر للمستلم.') }}</div>@endif
                    @if (! empty($order->gift['anonymous']))<div class="mt-1 text-xs text-slate-500">{{ __('تصل البطاقة باسم «مجهول».') }}</div>@elseif (! empty($order->gift['from']))<div class="mt-1 text-xs text-slate-500">{{ __('من:') }} {{ $order->gift['from'] }}</div>@endif
                    @if (! empty($order->gift['photo']) && \App\Support\Gifting::settings($order->store?->establishment)['photo'])
                        {{-- صورة التسليم (TAS-2934) يرفعها المتجر عند التسليم --}}
                        <figure class="mt-3" data-track-gift-photo>
                            <a href="{{ \App\Support\StoreDomain::route('store.gift-photo', $order->public_token) }}" target="_blank"><img src="{{ \App\Support\StoreDomain::route('store.gift-photo', $order->public_token) }}" alt="{{ __('صورة تسليم الهدية') }}" class="max-h-72 w-full rounded-xl object-cover"></a>
                            <figcaption class="mt-1 text-xs text-slate-500">📷 {{ __('صورة تسليم الهدية') }}</figcaption>
                        </figure>
                    @endif
                </section>
            @endif

            @if ($firstNote !== '' || $order->customer_notes || $canNote)
                <section class="card" data-track-notes>
                    <h2 class="mb-3 font-bold">{{ __('ملاحظات الطلب') }}</h2>
                    @if ($firstNote !== '')<div class="mb-2 rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60"><div class="text-xs text-slate-500">{{ __('ملاحظتك عند الطلب') }}</div>{{ $firstNote }}</div>@endif
                    @foreach ($order->customer_notes ?? [] as $n)
                        <div class="mb-2 rounded-xl bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800/60" data-customer-note><div class="text-xs text-slate-500"><time datetime="{{ $n['at'] }}">{{ \Illuminate\Support\Carbon::parse($n['at'])->timezone($tz)->format('Y-m-d H:i') }}</time></div>{{ $n['text'] }}</div>
                    @endforeach
                    @if ($canNote)
                        <form method="POST" action="{{ route('store.note', $order->public_token) }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end" data-note-form>@csrf
                            <div class="flex-1"><label class="label" for="tr-note">{{ __('أضف ملاحظة للمتجر') }}</label><textarea id="tr-note" name="note" rows="2" class="input" required minlength="2" maxlength="500" placeholder="{{ $order->fulfilment === 'digital' ? __('مثال: سؤال عن المنتج، أو مشكلة في التحميل') : __('مثال: اتصل قبل الوصول، أو غلّف المنتج هدية') }}"></textarea></div>
                            <button class="btn btn-primary shrink-0">{{ __('إرسال الملاحظة') }}</button>
                        </form>
                    @endif
                </section>
            @endif


            @if ($order->deliverables->isNotEmpty())
                {{-- TAS-2928: ملفات وروابط سلّمها المتجر لطلبك --}}
                <section class="card" data-track-files>
                    <h2 class="mb-3 font-bold">{{ __('ما سلّمه المتجر لطلبك') }}</h2>
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($order->deliverables as $d)
                            <li class="flex flex-wrap items-center gap-3 py-2">
                                <div class="min-w-0 flex-1">
                                    <div class="break-words font-medium"><bdi>{{ $d->name }}</bdi></div>
                                    <div class="text-xs text-slate-500">{{ $d->item?->name }}@if ($d->item && $d->note) · @endif{{ $d->note }}</div>
                                </div>
                                @if ($d->kind === 'text')
                                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-sm" data-copy-text onclick="navigator.clipboard?.writeText(this.closest('li').querySelector('[data-text-body]').innerText).then(() => window.toast?.(@js(__('نُسخ المحتوى.')), 'success'))">{{ __('نسخ') }}</button>
                                    <div class="w-full whitespace-pre-line break-words rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800/60" data-text-body>{{ $d->body }}</div>
                                @else
                                <a href="{{ $d->href() }}" @if ($d->kind === 'link') target="_blank" rel="noopener nofollow" @endif class="btn btn-ghost !px-3 !py-1 text-sm">{{ $d->kind === 'link' ? __('فتح الرابط') : __('تحميل') }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>

        <aside class="space-y-5 lg:sticky lg:top-[calc(6rem+var(--closed-h,0px))]">
            {{-- الملخص --}}
            <section class="card" data-track-summary>
                <h2 class="mb-3 font-bold">{{ __('ملخص الطلب') }}</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-slate-500">{{ $saved > 0 ? __('المنتجات قبل الخصم') : __('المنتجات') }}</dt><dd class="tabular-nums">{{ $f((float) $order->subtotal + $saved) }}</dd></div>
                    @if ($saved > 0)<div class="flex justify-between text-emerald-700 dark:text-emerald-400"><dt>{{ __('وفّرت') }}@if ($order->promo_code) <bdi dir="ltr" class="text-xs">({{ $order->promo_code }})</bdi>@endif</dt><dd class="tabular-nums">−{{ $f($saved) }}</dd></div>@endif
                    @if ($order->fulfilment === 'delivery')<div class="flex justify-between"><dt class="text-slate-500">{{ __('التوصيل') }}</dt><dd class="tabular-nums">{{ $delivery > 0 ? $f($delivery) : __('مجاني') }}</dd></div>@endif
                    <div class="flex justify-between border-t border-slate-200 pt-3 text-lg font-bold dark:border-slate-800"><dt>{{ __('الإجمالي') }}</dt><dd class="tabular-nums">{{ $f($order->total) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></dd></div>
                    {{-- الرصيد المدفوع مسبقًا المحجوز على الطلب والمتبقي عند الاستلام (TAS-3372) --}}
                    @if ((float) $order->balance_used > 0)
                        <div class="flex justify-between" data-track-balance><dt class="text-slate-500">{{ __('من رصيدك') }}</dt><dd class="tabular-nums">−{{ $f($order->balance_used) }}</dd></div>
                        @if ($order->prepaid() > 0)<div class="flex justify-between"><dt class="text-slate-500">{{ __('مدفوع إلكترونيًا') }}</dt><dd class="tabular-nums">−{{ $f($order->prepaid()) }}</dd></div>@endif
                        @if ($order->dueOnDelivery() > 0)<div class="flex justify-between font-bold" data-track-due><dt>{{ __('المتبقي عند الاستلام') }}</dt><dd class="tabular-nums">{{ $f($order->dueOnDelivery()) }} <span class="text-xs font-normal text-slate-500">{{ $cur }}</span></dd></div>@endif
                    @endif
                    @if ($payment && (float) $payment->refunded_amount > 0)<div class="flex justify-between text-sm" data-refunded><dt class="text-slate-500">{{ __('المسترد إلى وسيلة الدفع') }}</dt><dd class="tabular-nums">{{ $f($payment->refunded_amount) }}</dd></div>@endif
                </dl>
                <div class="mt-4 flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2.5 text-sm dark:bg-slate-800/60"><span class="text-slate-500">{{ __('الدفع') }}</span><span data-pay-method>{{ ! $order->payment_method && $order->settledUpfront() ? __('مدفوع من الرصيد') : $order->paymentLabel() }}@if ($order->paid_online && $order->payment_method)@php $refunded = $payment ? (float) $payment->refunded_amount : 0; @endphp · @if ($refunded > 0)<span class="font-semibold" data-pay-state="refunded">{{ $refunded + 0.005 >= (float) $payment->amount ? __('مسترد') : __('مسترد جزئيًا') }}</span>@else<span class="font-semibold text-emerald-700 dark:text-emerald-400">{{ __('مدفوع') }}</span>@endif @endif</span></div>
                @if ($order->invoice)
                    <a href="{{ \App\Support\StoreDomain::route('invoices.public', $order->invoice->public_token) }}" class="btn btn-primary mt-4 w-full">{{ \App\Support\InvoiceView::taxFree($order->invoice) ? __('عرض الفاتورة') : __('عرض الفاتورة الضريبية') }}</a>
                @endif
            </section>

            {{-- الاستلام أو التوصيل --}}
            <section class="card text-sm" data-track-fulfilment>
                <h2 class="mb-2 font-bold">{{ __(OnlineOrder::FULFILMENTS[$order->fulfilment]) }}@if ($order->carrier_name) — {{ $order->carrier_name }}@endif</h2>
                @if ($order->fulfilment === 'digital')<div class="mb-2 text-slate-500">{{ $order->items->every(fn ($i) => $i->product?->type === 'service') ? __('بلا استلام ولا توصيل: يتابع المتجر طلبك معك، ويسلّمك العمل في هذه الصفحة.') : ($digital->whereNotNull('emailed_at')->isNotEmpty() ? __('بلا شحن: تُسلَّم المنتجات الرقمية في هذه الصفحة، وأُرسلت إلى بريدك.') : match ($order->digital_send) {
                    'email' => __('بلا شحن: تُسلَّم المنتجات الرقمية في هذه الصفحة، وتُرسل إلى بريدك :email.', ['email' => $order->digital_email]),
                    'whatsapp' => __('بلا شحن: تُسلَّم المنتجات الرقمية في هذه الصفحة، ويرسلها المتجر إلى واتساب على رقم جوالك.'),
                    default => __('بلا شحن: تُسلَّم المنتجات الرقمية في هذه الصفحة.'),
                }) }}</div>
                @elseif ($order->address)<div class="mb-2 text-slate-500"><x-na-pin /> @if ($order->zone_name)<b>{{ $order->zone_name }}</b> — @endif @if ($order->city)<b>{{ $order->city }}</b> — @endif{{ $order->address }}@if ($order->hasPin()) · <a class="underline" target="_blank" rel="noopener" href="{{ $order->mapUrl() }}"><x-pin /> {{ __('موقعك المحدد') }}</a>@endif</div>@else<div class="mb-2 flex items-center gap-3 text-slate-500">@if ($pkLogo = \App\Services\MenuOrdering::pointLogo($pickBranch))<img src="{{ $pkLogo }}" alt="" class="size-10 shrink-0 rounded-lg bg-white object-contain p-0.5 ring-1 ring-slate-200 dark:ring-slate-700" data-pickup-logo>@endif<span>{{ $pickBranch->name }}@if ($line = \App\Models\Branch::addressLine($pickBranch->sellerAddress())) — {{ $line }}@endif</span></div>
                    @if ($order->pickup_split)<div class="mb-2 text-xs text-amber-700 dark:text-amber-400" data-pickup-split>{{ __('نجهّز طلبك من أكثر من فرع، ثم تستلمه من :branch — قد يتأخر التجهيز قليلًا.', ['branch' => $pickBranch->name]) }}</div>@endif
                    <div class="mb-2 flex flex-wrap gap-2 text-sm">@include('partials.branch-location', ['url' => $pickBranch->directionsUrl(), 'title' => $store->title().' — '.$pickBranch->name, 'class' => 'btn btn-ghost !px-3 !py-1.5 text-sm'])</div>@endif
            </section>

            @if ($store->customer_cancel_order && in_array($order->status, ['new', 'pending_payment'], true) && ! $digital->whereNull('revoked_at')->count())
                <form method="POST" action="{{ route('store.cancel', $order->public_token) }}" onsubmit="return confirm(__('إلغاء الطلب؟'))" data-cancel-order>@csrf
                    <button class="btn btn-ghost w-full text-rose-600 dark:text-rose-400">{{ __('إلغاء الطلب') }}</button></form>
            @endif

            {{-- استرجاع المنتجات الرقمية حسب سياسة المتجر (TAS-3960): يُطلب من هنا، ويوافق المتجر أو يرفض --}}
            @php
                $rLines = $digital->isNotEmpty() && $order->status !== 'cancelled' ? \App\Services\DigitalRefunds::lines($order) : collect();
                $rLast = \App\Models\DigitalRefundRequest::where('online_order_id', $order->id)->latest('id')->first();
            @endphp
            @if ($rLast || $rLines->isNotEmpty())
                <section class="card space-y-3 text-sm" id="refund" data-track-refund>
                    <h2 class="font-bold">{{ __('الاسترجاع') }}</h2>
                    @if ($rLast)
                        <div @class(['rounded-xl p-3 leading-6', 'bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200' => $rLast->status === 'pending', 'bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200' => $rLast->status === 'approved', 'bg-slate-100 dark:bg-slate-800' => $rLast->status === 'rejected']) data-refund-status="{{ $rLast->status }}">
                            <b class="block">{{ match ($rLast->status) { 'pending' => __('طلب الاسترجاع عند المتجر'), 'approved' => __('تم الاسترجاع'), default => __('اعتذر المتجر عن الاسترجاع') } }}</b>
                            {{ match ($rLast->status) {
                                'pending' => __('أرسلته في :at، وسيصلك رد المتجر هنا وفي بريدك.', ['at' => $rLast->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i')]),
                                'approved' => __('أُلغي الوصول إلى المنتج، ويُرد المبلغ :amount إلى طريقة الدفع نفسها.', ['amount' => number_format((float) ($rLast->creditNote?->total ?? $rLast->amount), 2).' '.$cur]),
                                default => $rLast->decision_note,
                            } }}
                        </div>
                    @endif
                    @if (\App\Services\DigitalRefunds::requestable($order))
                        <details class="group rounded-xl border border-slate-200 dark:border-slate-700" @if ($errors->has('reason')) open @endif>
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-2 p-3 font-semibold"><span>{{ __('طلب استرجاع') }}</span><span class="text-slate-400 transition group-open:rotate-180" aria-hidden="true">⌄</span></summary>
                            <form method="POST" action="{{ route('store.refund', $order->public_token) }}" class="space-y-3 border-t border-slate-200 p-3 dark:border-slate-700" data-refund-form>@csrf
                                <ul class="space-y-1.5">@foreach ($rLines as $l)
                                    <li class="flex items-start justify-between gap-2"><span class="min-w-0">{{ $l['item']->name }}@unless ($l['ok'])<span class="block text-xs text-slate-500">{{ $l['why'] }}</span>@endunless</span><span @class(['shrink-0 text-xs font-semibold', 'text-emerald-700 dark:text-emerald-400' => $l['ok'], 'text-slate-400' => ! $l['ok']])>{{ $l['ok'] ? __('يُسترجع') : __('لا يُسترجع') }}</span></li>
                                @endforeach</ul>
                                <div><label class="label" for="rf-reason">{{ __('سبب الاسترجاع') }}</label><textarea id="rf-reason" name="reason" rows="3" class="input" required minlength="3" maxlength="500">{{ old('reason') }}</textarea>@error('reason')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                                <p class="text-xs leading-5 text-slate-500">{{ __('يصل طلبك إلى المتجر ليوافق عليه، وعند الموافقة يُلغى وصولك إلى المنتج ويُرد المبلغ.') }}</p>
                                <button class="btn btn-primary w-full">{{ __('إرسال طلب الاسترجاع') }}</button>
                            </form>
                        </details>
                    @elseif (! $rLast)
                        <ul class="space-y-1 text-slate-500">@foreach ($rLines as $l)<li>{{ $l['item']->name }}: {{ $l['why'] ?? __('يُسترجع') }}</li>@endforeach</ul>
                    @endif
                </section>
            @endif

            @if (\App\Services\Messaging::customersOn($store->establishment))
                {{-- «تواصل مع المتجر» عن هذا الطلب (TAS-2916) --}}
                <a href="{{ \App\Support\StoreDomain::route('store.order-contact', $order->public_token) }}" class="btn btn-ghost w-full justify-center gap-2" data-order-contact>
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8 10h8M8 14h5"/></svg>{{ __('تواصل مع المتجر بخصوص الطلب') }}</a>
            @endif

            <div class="flex items-center gap-3 text-xs text-slate-500">
                <img src="{{ $qr }}" alt="" class="h-16 w-16 rounded bg-white p-1">
                <div>{{ __('احفظ هذه الصفحة لمتابعة طلبك.') }}@if ($store->phone)<br>{{ __('للتواصل:') }} <a href="tel:{{ $store->phone }}" class="underline" dir="ltr">{{ $store->phone }}</a>@endif</div>
            </div>
        </aside>
    </div>
@endsection

@push('scripts')
{{-- حدث الشراء لأدوات التسويق (TAS-4162): بعد تأكيد الدفع أو للدفع عند الاستلام، مرة واحدة لكل طلب على أي جهاز (marketing_events)،
     وبمعرّف purchase_<رقم الطلب> نفسه الذي يرسله الخادم --}}
@if (! in_array($order->status, [...OnlineOrder::UNPAID, 'cancelled'], true) && \App\Marketing\MarketingTools::active($store) && \App\Marketing\ServerEvents::claim($order, 'browser_purchase'))
<script>
addEventListener('load', () => window.storeTrack?.('purchase', {id: @json($order->number), value: {{ (float) $order->total }}, items: {{ \Illuminate\Support\Js::from($order->items->map(fn ($i) => ['id' => $i->product?->public_id ?? (string) $i->product_id, 'name' => $i->name, 'qty' => (float) $i->quantity, 'price' => (float) $i->price])->values()) }}}));
</script>
@endif
<script>
(() => {
    const form = document.querySelector('[data-items-form]'), toggle = document.querySelector('[data-edit-items]');
    let editing = false;
    if (toggle) {
        const rows = form.querySelectorAll('[data-cancel-row]'), bar = form.querySelector('[data-cancel-bar]'), submit = form.querySelector('[data-cancel-submit]');
        toggle.addEventListener('click', () => {
            editing = !editing; toggle.setAttribute('aria-expanded', editing);
            toggle.textContent = editing ? __('تراجع') : __('إلغاء بعض المنتجات');
            rows.forEach(r => { r.classList.toggle('hidden', !editing); r.classList.toggle('flex', editing); });
            bar.classList.toggle('hidden', !editing); bar.classList.toggle('flex', editing);
            if (!editing) { form.reset(); form.dispatchEvent(new Event('change')); }
        });
        const qtys = () => [...form.querySelectorAll('[data-cancel-qty]')];
        const picked = () => qtys().some(el => el.type === 'checkbox' ? el.checked : +el.value > 0);
        // كل المنتجات بكل كمياتها (والمسلَّم رقميًا لا يُلغى، فوجوده يمنع ذلك) = إلغاء الطلب نفسه (#47)
        const allPicked = () => !form.querySelector('[data-cancel-row] .text-slate-500') && qtys().length && qtys().every(el => el.type === 'checkbox' ? el.checked : +el.value === +el.dataset.all);
        const orderForm = document.querySelector('[data-cancel-order]'), hint = form.querySelector('[data-cancel-all-hint]');
        form.addEventListener('change', () => {
            const all = allPicked();
            submit.textContent = all && orderForm ? __('إلغاء الطلب') : __('إلغاء المنتجات المختارة');
            submit.disabled = !picked() || (all && !orderForm);
            hint.classList.toggle('hidden', !(all && !orderForm));
        });
        form.addEventListener('submit', e => {
            if (allPicked()) { e.preventDefault(); if (orderForm && confirm(__('إلغاء الطلب؟'))) orderForm.submit(); return; }
            form.querySelectorAll('select[data-cancel-qty]').forEach(s => { s.disabled = +s.value === 0; });
            if (!confirm(__('إلغاء المنتجات المختارة من طلبك؟'))) { e.preventDefault(); form.querySelectorAll('select[data-cancel-qty]').forEach(s => { s.disabled = false; }); }
        });
    }
    @if ($order->isOpen())
    // تحديث الحالة كل 30 ثانية، إلا أثناء تعديل المنتجات
    setInterval(() => { if (!editing && !document.querySelector('dialog[open]')) location.reload(); }, 30000);
    @endif
})();
</script>
@endpush
