@php
    use App\Models\OnlineOrder;
    $f = fn ($v) => number_format((float) $v, 2);
    $tz = config('app.display_timezone');
    $track = \App\Support\StoreDomain::route('store.track', $order->public_token);
    $wa = \App\Support\Countries::intl($order->customer_phone);
    $waText = __('مرحبًا :name، طلبك :number من :store — :status. تتبّع الطلب: :url', ['name' => $order->customer_name, 'number' => $order->number, 'store' => $order->store->name, 'status' => $order->statusLabel(), 'url' => $track]);
    $reached = array_search($order->stage(), array_column($order->timeline(), 0), true);
@endphp
<x-layouts.app :title="__('طلب :number', ['number' => $order->number])" :subtitle="$order->store->name.' · '.$order->branch->name.' · '.__('التجهيز من :location', ['location' => $order->location->name])">
    <x-slot:actions>
        <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode($waText) }}" target="_blank" class="btn btn-ghost">{{ __('واتساب العميل') }}</a>
        {{-- مراسلة العميل من صندوق الرسائل (TAS-2916): المحادثة القائمة للطلب، وإلا محادثة جديدة معبأة --}}
        @if (\App\Support\Addons::on(auth()->user()->establishment, 'messages') && auth()->user()->can('inbox.view'))
            @php $chat = \App\Models\Conversation::where('online_order_id', $order->id)->where('channel', 'customer')->latest('last_message_at')->first(); @endphp
            <a href="{{ $chat ? route('inbox.show', $chat) : route('inbox.index', ['order' => $order->public_id]) }}" class="btn btn-ghost" data-order-chat>{{ $chat ? __('محادثة العميل') : __('مراسلة العميل') }}@if ($chat?->merchant_unread) <span class="badge tabular-nums">{{ $chat->merchant_unread }}</span>@endif</a>
        @endif
        <a href="{{ $track }}" target="_blank" class="btn btn-ghost">{{ __('صفحة التتبع') }} ↗</a>
        {{-- حسب إعداد «قائمة تجهيز طلب المتجر» في صندوق الجهاز: مباشرة على طابعة، أو معاينة يُختار فيها المقاس (TAS-3779) --}}
        <a href="{{ route('online-orders.pick-list', $order) }}" target="_blank" class="btn btn-ghost print:hidden" data-pick-list-print>{{ $order->shipping_carrier_id ? __('طباعة بيان الشحنة') : __('طباعة قائمة التجهيز') }}</a>
        {{-- ملصقات الطلب (TAS-3948): ملصق لكل قطعة باسم العميل وترقيم الطلب والباركود --}}
        @if ($order->status !== 'cancelled' && \App\Support\OrderLabels::on($order->establishment_id))
            <a href="{{ route('order-labels.online', $order) }}" target="_blank" class="btn btn-ghost print:hidden" onclick="if (window.lfeenPrint) { event.preventDefault(); lfeenPrint('label', this.href, {fallback: 'frame'}); }" data-order-labels>{{ __('طباعة ملصقات الطلب') }}</a>
        @endif
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">{{ __('كل الطلبات') }}</a>
    </x-slot:actions>

    <div class="grid gap-4 xl:grid-cols-3">
        <section class="space-y-4 xl:col-span-2">
            @if ($pendingRefund = $refunds->firstWhere('status', 'pending'))
                {{-- على الشاشات الضيقة تأتي البطاقة بعد الأصناف، فيوصل إليها هذا التنبيه (TAS-3960) --}}
                <a href="#refund-{{ $pendingRefund->id }}" class="flex items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm font-semibold text-amber-900 xl:hidden dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200 print:hidden" data-refund-jump><span>{{ __('طلب العميل استرجاع الطلب، وينتظر ردك') }}</span><span aria-hidden="true">↓</span></a>
            @endif
            <div class="card">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <span class="{{ OnlineOrder::TONES[$order->status] }} !text-sm">{{ $order->statusLabel() }}</span>@if ($order->isLate())<span class="badge badge-bad !text-sm">{{ __('متأخر عن مدة المنطقة') }}</span>@endif
                    <span class="badge">{{ __(OnlineOrder::FULFILMENTS[$order->fulfilment]) }}</span>
                    @if ($order->source)<span class="badge">{{ __(\App\Models\StoreIntegration::PROVIDERS[$order->source] ?? $order->source) }} <bdi>#{{ $order->external_number }}</bdi></span>@endif
                    @if ($order->creator)<span class="badge" data-order-creator>{{ __('أدخله :name', ['name' => $order->creator->name]) }}</span>@endif
                    <span class="badge {{ $order->paid_online || $order->settledUpfront() ? 'badge-good' : '' }}" data-order-paid>{{ $order->paid_online && $order->payment_method ? __('مدفوع').' — '.$order->paymentLabel() : ($order->paid_online ? __('مدفوع في :store', ['store' => __(\App\Models\StoreIntegration::PROVIDERS[$order->source] ?? 'المتجر')]) : ($order->settledUpfront() ? ((float) $order->deposit_paid > 0 ? __('مدفوع عند الطلب') : __('مدفوع من الرصيد')) : ($order->payment_method === 'lfeen_pay' || ($payRequests->isNotEmpty() && (float) $order->deposit_paid <= 0) ? ($order->status === 'pending_payment' ? __('بانتظار الدفع — LFEEN Pay') : __('LFEEN Pay — لم يُدفع')) : ((float) $order->deposit_paid > 0 ? __('مدفوع عند الطلب :x، والباقي عند الاستلام', ['x' => number_format((float) $order->deposit_paid, 2)]) : __('الدفع عند الاستلام'))))) }}</span>
                    @if ($order->paid_online && $order->payment)
                        {{-- المحفظة التي استقبلت المبلغ (TAS-3067): حساب التاجر لدى المزود مباشرة، أو محفظة المنصة وتسويتها --}}
                        <span class="badge" data-pay-wallet="{{ $order->payment->mode === 'own' ? 'own' : 'platform' }}">{{ $order->payment->mode === 'own' ? __('إلى حسابك لدى المزوّد') : __('محفظة المنصة') }}</span>
                    @endif
                    @if ($order->preorder)<span class="badge" data-order-preorder>{{ __('طلب مسبق') }}@if ($order->preorder_eta) · {{ __('المتوقع :date', ['date' => \App\Services\Preorders::etaLabel($order->preorder_eta)]) }}@endif</span>@endif
                    @if ((float) $order->balance_used > 0)<span class="badge badge-good" data-order-balance>{{ $order->dueOnDelivery() > 0 ? __('من الرصيد المدفوع مسبقًا :x، والباقي :y عند الاستلام', ['x' => number_format((float) $order->balance_used, 2), 'y' => number_format($order->dueOnDelivery(), 2)]) : __('من الرصيد المدفوع مسبقًا :x', ['x' => number_format((float) $order->balance_used, 2)]) }}</span>
                    @elseif ($order->pay_amount !== null && $order->paid_online)<span class="badge">{{ __('عربون :x، والباقي :y عند الاستلام', ['x' => number_format((float) $order->pay_amount, 2), 'y' => number_format($order->dueOnDelivery(), 2)]) }}</span>@endif
                    @if ($order->invoice)<a href="{{ route('invoices.show', $order->invoice) }}" class="badge badge-good" dir="ltr">{{ $order->invoice->number }}</a>@can('return')<a href="{{ route('invoices.show', [$order->invoice, 'return' => 1]) }}" class="btn btn-ghost btn-sm" data-order-return>{{ __('مرتجع') }}</a>@endcan @endif
                    <span class="ms-auto text-sm text-slate-500 tabular-nums">{{ $order->created_at->timezone($tz)->format('Y-m-d H:i') }}</span>
                </div>
                <ol @class(['grid gap-2', 'sm:grid-cols-8' => count($order->timeline()) === 8, 'sm:grid-cols-7' => count($order->timeline()) === 7, 'sm:grid-cols-6' => count($order->timeline()) === 6, 'sm:grid-cols-5' => count($order->timeline()) === 5, 'sm:grid-cols-4' => count($order->timeline()) === 4])>
                    @foreach ($order->timeline() as $n => [$key, $label, $at])
                        @php $on = $order->status !== 'cancelled' && $reached !== false && $n <= $reached; @endphp
                        <li @class(['rounded-xl border p-2 text-center text-sm', 'border-slate-900 bg-slate-900 text-white dark:border-white dark:bg-white dark:text-slate-900' => $on, 'border-slate-200 text-slate-400 dark:border-slate-800' => ! $on])>
                            <div class="font-semibold">{{ $label }}</div><div class="text-xs tabular-nums opacity-70">{{ $at ? $at->timezone($tz)->format('H:i') : '—' }}</div></li>
                    @endforeach
                </ol>
                @if ($order->status === 'cancelled')<div class="mt-3 rounded-lg bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $order->cancelled_by === 'customer' ? __('ألغاه العميل') : __('ألغاه الفرع') }} — {{ $order->cancel_reason }}</div>@endif
            </div>

            {{-- سجل الطلب (TAS-3928): كل ما جرى عليه بالوقت ومن قام به --}}
            <details class="card" data-order-history>
                <summary class="cursor-pointer font-bold">{{ __('سجل الطلب') }} <span class="badge">{{ count($history) }}</span></summary>
                <ol class="mt-3 space-y-3 border-s-2 border-slate-200 ps-4 dark:border-slate-700">
                    @foreach ($history as $h)
                        <li class="relative text-sm"><span class="absolute -start-[1.4rem] top-1.5 size-2.5 rounded-full bg-slate-900 dark:bg-white"></span>
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3"><b>{{ $h['title'] }}</b><span class="text-xs tabular-nums text-slate-500" dir="ltr">{{ \Illuminate\Support\Carbon::parse($h['at'])->timezone($tz)->format('Y-m-d H:i') }}</span></div>
                            @if ($h['by'] || $h['note'])<div class="text-xs text-slate-500">{{ $h['by'] }}@if ($h['by'] && $h['note']) — @endif{{ $h['note'] }}</div>@endif</li>
                    @endforeach
                </ol>
            </details>

            <div class="card overflow-x-auto">
                {{-- حشوة أضيق على الجوال ليظهر عمود الإجمالي كاملًا بلا تمرير (BUG-4254) --}}
                <table class="table max-sm:[&_:is(th,td)]:px-1.5" data-order-items>
                    <thead><tr><th>{{ __('الصنف') }}</th><th class="text-end">{{ __('الكمية') }}</th><th class="text-end">{{ __('السعر') }}</th><th class="text-end">{{ __('الخصم') }}</th><th class="text-end">{{ __('الإجمالي') }}</th><th class="print:table-cell hidden">✓</th></tr></thead>
                    <tbody>
                    @foreach ($order->items as $i)
                        <tr>
                            <td>{{ $i->name }}<div class="text-xs text-slate-500" dir="ltr" style="text-align:right">{{ $i->product?->sku }}</div>@if ($st = $i->product?->storageLabel())<span class="badge mt-0.5" title="{{ __('ظروف التخزين') }}" data-item-storage>{{ $st }}</span>@endif @if ($i->modifiers)<div class="text-xs text-slate-600 dark:text-slate-300" data-item-mods>+ {{ $i->modifiersText() }}</div>@endif @if ($i->form)@include('partials.order-form-rows', ['form' => $i->form, 'uploads' => $orderUploads ??= \App\Models\OrderUpload::where('online_order_id', $order->id)->get()->keyBy('token')])@endif @if ($i->note)<div class="mt-0.5 rounded bg-amber-50 px-1.5 py-0.5 text-xs text-amber-900 dark:bg-amber-950/50 dark:text-amber-200" data-item-note>✎ {{ $i->note }}</div>@endif @if ($i->promotion_name)<div class="text-xs text-emerald-700 dark:text-emerald-400">🏷 {{ $i->promotion_name }}</div>@endif</td>
                            <td class="text-end tabular-nums">{{ rtrim(rtrim(number_format((float) $i->quantity, 3), '0'), '.') }} {{ $i->unit_name }}</td>
                            <td class="text-end tabular-nums">{{ $f($i->price) }}</td>
                            <td class="text-end tabular-nums text-slate-500">{{ (float) $i->discount ? $f($i->discount) : '—' }}</td>
                            <td class="text-end font-semibold tabular-nums">{{ $f($i->line_total) }}</td>
                            <td class="hidden print:table-cell">☐</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot class="text-sm">
                        <tr><td colspan="4" class="text-end text-slate-500">{{ __('الأصناف (شامل الضريبة)') }}</td><td class="text-end tabular-nums">{{ $f($order->subtotal) }}</td></tr>
                        @if ($order->fulfilment === 'delivery')<tr><td colspan="4" class="text-end text-slate-500">{{ __('التوصيل') }}</td><td class="text-end tabular-nums">{{ (float) $order->total - (float) $order->subtotal > 0 ? $f((float) $order->total - (float) $order->subtotal) : ($order->awaitsAddress() ? __('يُحسب بعد العنوان') : __('مجاني')) }}</td></tr>@endif
                        {{-- المطلوب تحصيله بعد المدفوع إلكترونيًا والرصيد المدفوع مسبقًا (TAS-3372)، كما في الشارة وملصق الشحن --}}
                        @if ($order->prepaid() > 0 || (float) $order->balance_used > 0 || (float) $order->deposit_paid > 0)
                            <tr><td colspan="4" class="text-end text-slate-500">{{ __('الإجمالي') }}</td><td class="text-end tabular-nums">{{ $f($order->total) }}</td></tr>
                            @if ($order->prepaid() > 0)<tr data-order-paid-online><td colspan="4" class="text-end text-slate-500">{{ __('مدفوع إلكترونيًا') }}</td><td class="text-end tabular-nums">−{{ $f($order->prepaid()) }}</td></tr>@endif
                            @if ((float) $order->balance_used > 0)<tr data-order-balance-used><td colspan="4" class="text-end text-slate-500">{{ __('من الرصيد المدفوع مسبقًا') }}</td><td class="text-end tabular-nums">−{{ $f($order->balance_used) }}</td></tr>@endif
                            @if ((float) $order->deposit_paid > 0)<tr data-order-deposit><td colspan="4" class="text-end text-slate-500">{{ __('مدفوع عند الطلب') }}</td><td class="text-end tabular-nums">−{{ $f($order->deposit_paid) }}</td></tr>@endif
                        @endif
                        <tr><td colspan="4" class="text-end font-bold">{{ __('المطلوب تحصيله') }}</td><td class="text-end text-lg font-bold tabular-nums" data-order-due>{{ $f($order->dueOnDelivery()) }}</td></tr>
                    </tfoot>
                </table>
                @if ($order->gift)
                    {{-- «أرسل كهدية» (TAS-2786): المستلم ورسالة الإهداء، وإخفاء السعر يعني ألا تُرفق الفاتورة بالهدية --}}
                    <div class="mt-3 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" data-order-gift>
                        <div class="mb-1 font-semibold">🎁 {{ __('الطلب هدية') }}</div>
                        <div>{{ __('المستلم:') }} <b>{{ $order->gift['name'] }}</b>@if (! empty($order->gift['phone'])) · <a href="tel:{{ $order->gift['phone'] }}" dir="ltr" class="underline">{{ $order->gift['phone'] }}</a>@endif</div>
                        @if (! empty($order->gift['message']))<div class="mt-1 whitespace-pre-line rounded-lg bg-slate-50 px-2 py-1.5 dark:bg-slate-800/60">«{{ $order->gift['message'] }}»</div>@endif
                        @if (! empty($order->gift['hide_price']))<div class="mt-1 text-xs font-medium text-amber-700 dark:text-amber-400">{{ __('أخفِ السعر: لا تُرفق الفاتورة مع الهدية.') }}</div>@endif
                        @if (\App\Support\Gifting::on($order->store?->establishment))
                            {{-- محل الهدايا (TAS-2934): المرسل، والبطاقة للطباعة، وصورة التسليم التي يراها المرسل --}}
                            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                                <span>{{ __('المرسل على البطاقة:') }} <b>{{ ! empty($order->gift['anonymous']) ? __('مجهول') : ($order->gift['from'] ?? $order->customer_name) }}</b></span>
                                @if (! empty($order->gift['card']))<span>{{ __('القالب:') }} <b>{{ \App\Support\Gifting::cardLabel($order->gift['card']) }}</b></span>@endif
                                @if (! empty($order->gift['occasion']) && ($occ = \App\Support\Gifting::occasion($order->store->establishment, $order->gift['occasion'])))<span>{{ __('المناسبة:') }} <b>{{ \App\Support\Gifting::occasionName($occ) }}</b></span>@endif
                            </div>
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                <a href="{{ route('gifting.card', $order) }}" target="_blank" class="btn btn-ghost btn-sm" data-gift-card-print>🖨 {{ __('طباعة بطاقة الإهداء') }}</a>
                                @if (empty($order->gift['photo']))
                                    <form method="POST" action="{{ route('gifting.photo', $order) }}" enctype="multipart/form-data" class="inline">@csrf
                                        <label class="btn btn-ghost btn-sm cursor-pointer">📷 {{ __('صورة التسليم') }}<input type="file" name="photo" accept="image/*" capture="environment" class="sr-only" onchange="this.form.submit()"></label>
                                    </form>
                                @endif
                            </div>
                            @if (! empty($order->gift['photo']))
                                <div class="mt-3 flex items-start gap-3" data-gift-photo>
                                    <a data-preview href="{{ route('gifting.photo.file', $order) }}" target="_blank"><img src="{{ route('gifting.photo.file', $order) }}" alt="{{ __('صورة التسليم') }}" class="h-24 w-24 rounded-lg object-cover"></a>
                                    <div class="text-xs text-slate-500">{{ __('صورة التسليم يراها المرسل في صفحة طلبه.') }}
                                        <form method="POST" action="{{ route('gifting.photo.destroy', $order) }}" class="mt-1">@csrf @method('DELETE')<button class="text-red-600 underline">{{ __('حذف الصورة') }}</button></form></div>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif
                @if ($order->deliver_on)
                    <div class="mt-3 flex items-center gap-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700" data-order-slot>
                        🗓 {{ __('موعد التسليم:') }} <b>{{ \App\Support\Gifting::dayLabel($order->deliver_on) }}</b> · <bdi>{{ \App\Support\Gifting::windowLabel($order->deliver_window) }}</bdi>
                    </div>
                @endif
                @if ($order->customer_notes)
                    {{-- ملاحظات العميل بعد الطلب من صفحة طلبه (سياسة المتجر customer_notes) --}}
                    <div class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm dark:border-amber-900 dark:bg-amber-950/40" data-customer-notes>
                        <div class="mb-1 font-semibold">{{ __('ملاحظات العميل') }}</div>
                        @foreach ($order->customer_notes as $n)
                            <div class="py-0.5"><span class="text-xs tabular-nums text-slate-500">{{ \Illuminate\Support\Carbon::parse($n['at'])->timezone(config('app.display_timezone'))->format('m-d H:i') }}</span> · {{ $n['text'] }}</div>
                        @endforeach
                    </div>
                @endif
                @if ($order->removed_items)
                    {{-- ما ألغاه العميل من صفحة طلبه قبل التجهيز (TAS-2783) --}}
                    <div class="mt-3 rounded-xl bg-slate-50 p-3 text-sm dark:bg-slate-800/60" data-removed-items>
                        <div class="mb-1 font-semibold">{{ __('ألغى العميل قبل التجهيز') }}</div>
                        @foreach ($order->removed_items as $r)
                            <div class="flex justify-between text-slate-500"><span>{{ rtrim(rtrim(number_format((float) $r['quantity'], 3), '0'), '.') }} × {{ $r['name'] }}</span><span class="tabular-nums">{{ $f($r['amount']) }}</span></div>
                        @endforeach
                    </div>
                @endif
            </div>
            @if ($digital->isNotEmpty())
                {{-- TAS-3561: المشتريات الرقمية وطريقة إيصالها (البريد آليًا من بريد المتجر، وواتساب من هنا) --}}
                @php
                    $live = $digital->reject->isRevoked();
                    $dWays = $digital->flatMap(fn ($d) => \App\Services\DigitalGoods::ways($d->product, $order->branch_id))->unique();
                    $dMailMissing = $digital->contains(fn ($d) => \App\Services\DigitalGoods::mailMissing($d->product, $order->branch_id));
                    // ما اختاره العميل عند الطلب (BUG-5113) يقدّم زر واتساب، وإلا ما ضبطه المتجر
                    $waFirst = $order->digital_send ? $order->digital_send === 'whatsapp' : $dWays->contains('whatsapp');
                @endphp
                <div class="card text-sm" data-order-digital>
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-bold">{{ __('المشتريات الرقمية') }}</h2>
                        @if ($live->isNotEmpty() && $order->party?->phone)
                            <a href="{{ \App\Services\DigitalGoods::whatsappUrl($order->party->phone, \App\Services\DigitalGoods::whatsappText($live, $order->store?->name ?? $order->establishment->name)) }}" target="_blank" rel="noopener" @class(['btn !py-1.5', 'btn-primary' => $waFirst, 'btn-ghost' => ! $waFirst]) data-digital-wa>{{ __('إرسال عبر واتساب') }}</a>
                        @endif
                    </div>
                    @if ($order->digital_send)
                        <p class="mb-2 text-slate-600 dark:text-slate-300" data-digital-choice>{{ __('اختار العميل:') }} <b>{{ match ($order->digital_send) { 'email' => __('البريد الإلكتروني'), 'whatsapp' => __('واتساب — أرسلها إليه من الزر أعلاه'), default => __('صفحة الطلب فقط') } }}</b>@if ($order->digital_send === 'email' && $order->digital_email) <bdi dir="ltr">{{ $order->digital_email }}</bdi>@endif</p>
                    @endif
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($digital as $d)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <div class="min-w-0 flex-1"><span class="font-medium">{{ $d->product->label() }}</span>@if ($d->code) <span class="text-xs text-slate-500" dir="ltr">…{{ $d->code->hint }}</span>@endif
                                    <div class="text-xs text-slate-500">{{ __(\App\Services\DigitalGoods::KINDS[$d->kind] ?? '') }}@if ($d->emailed_at) · {{ __('أُرسل بالبريد') }}@endif @if ($d->opened_at) · {{ __('فتحه العميل') }}@endif @if ($d->kind === 'file') · {{ __('حُمّل :n مرة', ['n' => $d->downloads]) }}@endif</div>
                                </div>
                                @if ($d->isRevoked())<span class="badge">{{ __('ملغى') }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-xs text-slate-500">{{ __('طريقة التوصيل:') }} {{ $dWays->map(fn ($w) => ['page' => __('صفحة الطلب'), 'email' => __('البريد الإلكتروني'), 'whatsapp' => __('واتساب')][$w])->implode('، ') }}</p>
                    @if ($dMailMissing)
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-300 bg-amber-50 p-2.5 text-xs dark:border-amber-700 dark:bg-amber-950/40" data-mail-missing>
                            <span>{{ __('اخترت البريد الإلكتروني لهذه المنتجات، ولا يوجد بريد مربوط، فلم يُرسل.') }}</span>
                            @can('settings')<a href="{{ route('mail-accounts.index') }}" class="font-semibold underline">{{ __('ربط البريد') }}</a>@endcan
                        </div>
                    @endif
                </div>
            @endif
            @php $canDeliver = ! in_array($order->status, ['cancelled', ...\App\Models\OnlineOrder::UNPAID], true); @endphp
            @if ($order->deliverables->isNotEmpty() || ($canDeliver && ($order->fulfilment === 'digital' || $order->items->contains(fn ($i) => $i->product?->type === 'service'))))
                {{-- TAS-2928، BUG-4238: ما يُسلَّم للعميل في صفحة طلبه (ملف أو رابط أو نص)، ويصله تنبيه برابط الطلب --}}
                <div class="card text-sm" data-order-files>
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <div><h2 class="font-bold">{{ __('تسليم العمل للعميل') }}</h2><p class="text-xs text-slate-500">{{ __('ملف أو رابط أو نص يجده العميل في صفحة طلبه، ويصله تنبيه بذلك.') }}</p></div>
                        @if ($canDeliver)<button type="button" class="btn btn-primary !py-1.5 text-sm" onclick="openForm('dlg-deliver')" data-deliver-open>{{ __('+ تسليم للعميل') }}</button>@endif
                    </div>
                    @if ($order->deliverables->isNotEmpty())
                    <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($order->deliverables as $d)
                            <li class="flex flex-wrap items-center gap-2 py-2">
                                <div class="min-w-0 flex-1">@if ($d->href())<a href="{{ $d->href() }}" target="_blank" rel="noopener" class="break-words font-medium underline"><bdi>{{ $d->name }}</bdi></a>@else<b class="break-words font-medium"><bdi>{{ $d->name }}</bdi></b>@endif
                                    <div class="text-xs text-slate-500">{{ __(\App\Models\OrderDeliverable::KINDS[$d->kind]) }}@if ($d->item) · {{ $d->item->name }}@endif · {{ $d->grant ? $d->grant->client?->name : $d->user?->name }} · <bdi dir="ltr">{{ $d->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</bdi>@if ($d->downloads) · {{ __('حُمِّل :n مرة', ['n' => $d->downloads]) }}@endif</div>
                                    @if ($d->kind === 'text')<div class="mt-1 line-clamp-3 whitespace-pre-line break-words text-xs text-slate-600 dark:text-slate-300">{{ $d->body }}</div>@endif
                                    @if ($d->note)<div class="text-xs text-slate-500">{{ $d->note }}</div>@endif
                                </div>
                                <form method="POST" action="{{ route('online-orders.deliverables.destroy', [$order, $d->id]) }}" onsubmit="return confirm(@js(__('حذف «:name»؟ لن يظهر للعميل بعد الآن.', ['name' => $d->name])))">@csrf @method('DELETE')<button class="btn btn-ghost !px-2 !py-1 text-xs text-rose-600" data-deliverable-delete>{{ __('حذف') }}</button></form>
                            </li>
                        @endforeach
                    </ul>
                    @else
                    <p class="rounded-lg bg-slate-50 p-3 text-xs text-slate-500 dark:bg-slate-800/60" data-deliver-empty>{{ __('لم يُسلَّم شيء بعد. حين تنتهي من العمل سلّمه هنا، فيظهر للعميل في صفحة طلبه.') }}</p>
                    @endif
                </div>
            @endif
        </section>

        <aside class="space-y-4">
            {{-- طلبات استرجاع المنتجات الرقمية (TAS-3960): الموافقة تصدر مرتجعًا وترد المبلغ وتلغي الوصول، والرفض بسبب يصل للعميل --}}
            @foreach ($refunds as $rf)
                <div @class(['card space-y-2 text-sm print:hidden', 'ring-2 ring-amber-400 dark:ring-amber-600' => $rf->status === 'pending']) id="refund-{{ $rf->id }}" data-refund-request>
                    <div class="flex flex-wrap items-center justify-between gap-2"><span class="font-bold">{{ __('طلب استرجاع من العميل') }}</span><span class="{{ \App\Models\DigitalRefundRequest::TONES[$rf->status] }}">{{ __(\App\Models\DigitalRefundRequest::STATUSES[$rf->status]) }}</span></div>
                    <div class="text-xs text-slate-500">{{ $rf->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</div>
                    @if ($rf->reason)<p class="rounded-lg bg-slate-50 p-2 leading-6 dark:bg-slate-800/60"><span class="text-slate-500">{{ __('السبب:') }}</span> <bdi>{{ $rf->reason }}</bdi></p>@endif
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">@foreach ($rf->items as $it)<li class="flex justify-between gap-2 py-1"><span class="min-w-0 truncate">{{ $it['name'] }}</span><span class="tabular-nums text-slate-500">× {{ rtrim(rtrim(number_format((float) $it['quantity'], 3, '.', ''), '0'), '.') }}</span></li>@endforeach</ul>
                    <div class="flex justify-between font-semibold"><span>{{ __('المبلغ') }}</span><span class="tabular-nums">{{ $f($rf->creditNote?->total ?? $rf->amount) }}</span></div>
                    @if ($rf->status === 'pending')
                        <div class="grid grid-cols-2 gap-2 pt-1">
                            @can('return')<button type="button" class="btn btn-primary" onclick="document.getElementById('dlg-refund-approve-{{ $rf->id }}').showModal()">{{ __('موافقة واسترداد') }}</button>@endcan
                            <button type="button" class="btn btn-ghost text-rose-600" onclick="document.getElementById('dlg-refund-reject-{{ $rf->id }}').showModal()">{{ __('رفض') }}</button>
                        </div>
                        <dialog id="dlg-refund-approve-{{ $rf->id }}" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                            <form method="POST" action="{{ route('online-orders.refunds.decide', [$order, $rf->id, 'approve']) }}" class="space-y-4 p-6">@csrf
                                <h3 class="text-lg font-bold">{{ __('الموافقة على الاسترجاع') }} {{ $order->number }}</h3>
                                <p class="text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('يصدر مرتجع (إشعار دائن) بمبلغ :amount، ويُرد إلى طريقة الدفع نفسها، ويُلغى وصول العميل إلى الملف أو الرمز. والرمز الذي لم يُفتح يعود إلى المخزون.', ['amount' => $f($rf->amount)]) }}</p>
                                <div><label class="label" for="rf-note-{{ $rf->id }}">{{ __('رسالة للعميل') }}</label><input id="rf-note-{{ $rf->id }}" name="note" class="input" maxlength="500" placeholder="{{ __('اختياري') }}"></div>
                                <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button><button class="btn btn-primary">{{ __('موافقة واسترداد') }}</button></div>
                            </form>
                        </dialog>
                        <dialog id="dlg-refund-reject-{{ $rf->id }}" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
                            <form method="POST" action="{{ route('online-orders.refunds.decide', [$order, $rf->id, 'reject']) }}" class="space-y-4 p-6">@csrf
                                <h3 class="text-lg font-bold">{{ __('رفض الاسترجاع') }} {{ $order->number }}</h3>
                                <div><label class="label" for="rf-reject-{{ $rf->id }}">{{ __('السبب (يصل للعميل)') }}</label><input id="rf-reject-{{ $rf->id }}" name="note" class="input" required maxlength="500"></div>
                                <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button><button class="btn btn-primary">{{ __('رفض') }}</button></div>
                            </form>
                        </dialog>
                    @else
                        <div class="text-xs text-slate-500">{{ $rf->decider?->name }} · {{ $rf->decided_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}@if ($rf->creditNote) · <a href="{{ route('invoices.show', $rf->creditNote) }}" class="underline">{{ __('المرتجع :n', ['n' => $rf->creditNote->number]) }}</a>@endif</div>
                        @if ($rf->decision_note)<p class="text-xs leading-5">{{ $rf->decision_note }}</p>@endif
                    @endif
                </div>
            @endforeach
            @if ($lfeenOn || $payRequests->isNotEmpty())
                @php
                    $lpOpen = $payRequests->first(fn ($r) => $r->state() === 'open');
                    $lpUrl = $lpOpen ? $lpOpen->shareUrl() : null;
                    $lpText = $lpOpen ? __('مرحبًا، رابط دفع طلب :number من :store بمبلغ :amount: :url', ['number' => $order->number, 'store' => $order->store->name, 'amount' => $f($order->total), 'url' => $lpUrl]) : null;
                @endphp
                <div class="card space-y-3 text-sm print:hidden scroll-mt-20" id="lfeen-pay" data-lfeen-merchant>
                    <div class="flex items-center gap-2"><span class="font-bold" dir="ltr">LFEEN Pay</span>@if ($lpOpen)<span class="{{ $lpOpen->tone() }}">{{ $lpOpen->stateLabel() }}</span>@endif</div>
                    @if ($lpOpen)
                        <div class="flex gap-2">
                            <input class="input min-w-0 flex-1 font-mono text-xs" dir="ltr" readonly value="{{ $lpUrl }}" aria-label="{{ __('رابط الدفع') }}" onfocus="this.select()" data-lp-url>
                            <button type="button" class="btn btn-ghost shrink-0" onclick="navigator.clipboard?.writeText(@js($lpUrl)).then(() => toast(@js(__('نُسخ رابط الدفع.')), 'success'))">{{ __('نسخ') }}</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <a class="btn btn-primary" target="_blank" rel="noopener" href="https://wa.me/{{ $wa }}?text={{ rawurlencode($lpText) }}">{{ __('واتساب العميل') }}</a>
                            <a class="btn btn-ghost border border-slate-300 dark:border-slate-700" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode($lpText) }}">{{ __('واتساب لشخص آخر') }}</a>
                        </div>
                    @elseif ($lfeenOn)
                        <p class="text-slate-500">{{ __('أنشئ رابط دفع جاهزًا لهذا الطلب، وأرسله للعميل أو لمن سيدفع عنه. يصلك الطلب فور الدفع.') }}</p>
                        <form method="POST" action="{{ route('online-orders.lfeen-pay', $order) }}" class="space-y-2">@csrf
                            <label class="sr-only" for="lp-msg">{{ __('رسالة للدافع (اختياري)') }}</label>
                            <textarea id="lp-msg" name="message" rows="2" maxlength="300" class="input" placeholder="{{ __('رسالة للدافع (اختياري)') }}"></textarea>
                            <button class="btn btn-primary w-full" data-lp-create>{{ __('أنشئ رابط الدفع') }}</button>
                        </form>
                    @endif
                    @if ($payRequests->isNotEmpty())
                        <ul class="divide-y divide-slate-100 text-xs dark:divide-slate-800" data-lp-history>
                            @foreach ($payRequests as $r)
                                <li class="flex flex-wrap items-center gap-2 py-2">
                                    <span class="{{ $r->tone() }}">{{ $r->stateLabel() }}</span>
                                    <span class="text-slate-500">{{ $r->source === 'merchant' ? __('من المتجر').($r->user ? ' · '.$r->user->name : '') : __('من العميل') }}</span>
                                    <span class="ms-auto tabular-nums text-slate-500" dir="ltr">{{ $r->created_at->timezone($tz)->format('m-d H:i') }}</span>
                                    @if ($r->state() === 'open')
                                        <form method="POST" action="{{ route('online-orders.lfeen-pay.cancel', [$order, $r->id]) }}" class="w-full text-end" onsubmit="return confirm(@js(__('إلغاء رابط الدفع؟ لن يعمل بعد ذلك.')))">@csrf
                                            <button class="underline">{{ __('إلغاء الرابط') }}</button>
                                        </form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            <div class="card space-y-2 text-sm">
                <div class="font-bold">{{ __('العميل') }}</div>
                <div>{{ $order->customer_name }}@if ($order->party) · <a href="{{ route('parties.show', $order->party) }}" class="underline">{{ __('الملف') }}</a>@endif</div>
                <div><a href="tel:{{ $order->customer_phone }}" class="tabular-nums underline" dir="ltr">{{ $order->customer_phone }}</a></div>
                @if ($order->zone_name)<div><span class="text-slate-500">{{ __('المنطقة:') }}</span> {{ $order->zone_name }}@if ($order->eta_minutes) · {{ __(':minutes دقيقة توصيل', ['minutes' => $order->eta_minutes]) }}@endif</div>@endif
                @if ($order->awaitsAddress())<div data-awaits-address><span class="text-slate-500">{{ __('العنوان:') }}</span> {{ __('يحدده العميل من رابط الدفع، ثم تُضاف رسوم التوصيل.') }}</div>@endif
                @if ($order->address)<div><span class="text-slate-500">{{ __('العنوان:') }}</span> <x-na-pin /> @if ($order->city){{ $order->city }} — @endif{{ $order->address }} · <a href="{{ $order->mapUrl() }}" target="_blank" rel="noopener" class="underline">@if ($order->hasPin())<x-pin /> {{ __('الموقع الدقيق') }}@else {{ __('الخريطة') }}@endif</a></div>@endif
                @if ($order->notes)<div class="rounded-lg bg-amber-50 p-2 text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ __('ملاحظة العميل:') }} {{ $order->notes }}</div>@endif
                @if ($order->processor)<div class="text-xs text-slate-500">{{ __('آخر إجراء:') }} {{ $order->processor->name }}</div>@endif
            </div>

            @if ($order->fulfilment === 'delivery' && $order->shipping_carrier_id)
                @php $driver = $order->carrier ? \App\Shipping\Carriers::driver($order->carrier) : null; @endphp
                <div class="card space-y-2 text-sm" data-shipment>
                    <div class="font-bold">{{ __('الشحن') }}: {{ $order->carrier_name }}</div>
                    @if ($order->shipment_status || $order->carrier?->test_mode)
                        <div class="flex flex-wrap gap-1.5">
                            @if ($order->shipment_status)<span class="badge whitespace-nowrap {{ $order->shipment_status === 'delivered' ? 'badge-good' : (in_array($order->shipment_status, ['returned', 'failed'], true) ? 'badge-bad' : '') }}">{{ __(\App\Shipping\Carrier::STATUSES[$order->shipment_status] ?? $order->shipment_status) }}</span>@endif
                            @if ($order->carrier?->test_mode && \App\Shipping\Carriers::driver($order->carrier)->automatic() && $order->carrier->code !== 'test')<span class="badge badge-warn whitespace-nowrap">{{ __('بيئة الشركة التجريبية') }}</span>@endif
                        </div>
                    @endif
                    @if ($order->city)<div><span class="text-slate-500">{{ __('المدينة:') }}</span> {{ $order->city }}@if ($order->weight) · <span class="text-slate-500">{{ __('الوزن التقديري:') }}</span> <bdi class="tabular-nums">{{ rtrim(rtrim(number_format($order->weight, 3), '0'), '.') }}</bdi> {{ __('كجم') }}@endif</div>@endif
                    @if ($order->awb)
                        <div><span class="text-slate-500">{{ __('رقم البوليصة:') }}</span> <bdi class="font-mono font-semibold" dir="ltr">{{ $order->awb }}</bdi>@if ($u = $order->trackingUrl()) · <a href="{{ $u }}" target="_blank" rel="noopener" class="underline">{{ __('التتبع لدى الشركة') }}</a>@endif</div>
                        @if ($order->carrier_service)<div data-carrier-service><span class="text-slate-500">{{ __('شركة الشحن:') }}</span> {{ $order->carrier_service }}@if ($order->shipping_cost !== null) · <span class="text-slate-500">{{ __('التكلفة:') }}</span> <bdi class="tabular-nums">{{ number_format((float) $order->shipping_cost, 2) }}</bdi> <x-sar />@endif</div>@endif
                        @if ($order->shipment_events)
                            <ol class="space-y-1 border-s-2 border-slate-200 ps-3 text-xs dark:border-slate-700">
                                @foreach (array_slice(array_reverse($order->shipment_events), 0, 5) as $e)
                                    <li><span class="tabular-nums text-slate-500" dir="ltr">{{ filled($e['at'] ?? null) ? \Illuminate\Support\Carbon::parse($e['at'])->timezone($tz)->format('m-d H:i') : '' }}</span> {{ $e['text'] }}@if (! empty($e['city'])) — {{ $e['city'] }}@endif</li>
                                @endforeach
                            </ol>
                        @endif
                        <div class="flex flex-wrap gap-2 print:hidden">
                            <a href="{{ route('online-orders.shipping-label', $order) }}" target="_blank" class="btn btn-ghost !py-1.5" data-label-open>{{ __('طباعة البوليصة') }}</a>
                            @if ($order->isOpen() && $driver?->automatic())
                                <form method="POST" action="{{ route('online-orders.action', [$order, 'track']) }}">@csrf<button class="btn btn-ghost !py-1.5">{{ __('تحديث الحالة') }}</button></form>
                            @endif
                            @if ($order->status === 'out_for_delivery' && $driver?->cancellable() && in_array($order->shipment_status, [null, 'created'], true))
                                <form method="POST" action="{{ route('online-orders.action', [$order, 'cancel-shipment']) }}" onsubmit="return confirm(@js(__('إلغاء الشحنة :awb لدى شركة الشحن؟ يعود الطلب «جاهزًا» لتشحنه من جديد.', ['awb' => $order->awb])))" data-cancel-shipment>@csrf<button class="btn btn-ghost !py-1.5 text-rose-600">{{ __('إلغاء الشحنة') }}</button></form>
                            @endif
                        </div>
                        @if ($order->isOpen() && $driver && ! $driver->automatic())
                            <form method="POST" action="{{ route('online-orders.action', [$order, 'track']) }}" class="flex gap-2 print:hidden">@csrf
                                <select name="status" class="input !py-1.5" required aria-label="{{ __('حالة الشحنة') }}">@foreach (\App\Shipping\Carrier::STATUSES as $k => $v)<option value="{{ $k }}" @selected($order->shipment_status === $k)>{{ __($v) }}</option>@endforeach</select>
                                <button class="btn btn-ghost !py-1.5 whitespace-nowrap">{{ __('حفظ') }}</button>
                            </form>
                        @endif
                        @if ($order->shipment_status === 'delivered' && $order->isOpen())<div class="rounded-lg bg-emerald-50 p-2 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200">{{ __('وصلت الشحنة للعميل. أصدر الفاتورة بالتحصيل من صندوق الفرع حين تحوّل الشركة المبلغ.') }}</div>@endif
                    @elseif ($order->isOpen())
                        <div class="text-slate-500">{{ in_array($order->status, ['accepted', 'ready'], true) ? __('أنشئ البوليصة حين يجهز الطلب.') : __('اقبل الطلب أولًا ثم أنشئ البوليصة.') }}</div>
                    @endif
                    @error('awb')<div class="text-rose-600">{{ $message }}</div>@enderror
                </div>
            @elseif ($order->fulfilment === 'delivery')
                <div class="card space-y-2 text-sm">
                    <div class="flex items-center gap-2"><div class="font-bold">{{ __('المندوب') }}</div>
                        @if ($order->collected_method)<span class="{{ $order->inCustody() ? 'badge badge-warn' : 'badge badge-good' }} ms-auto">{{ $order->collected_method === 'card' ? __('حُصّل بالشبكة') : ($order->inCustody() ? __('نقد في عهدته') : \App\Platform\PosControls::words(__('سُلّم للصندوق'), __('سُلّم النقد'))) }}</span>@endif
                    </div>
                    @if ($order->driver)
                        <div>{{ $order->driver->name }}@if ($order->driver->phone) · <a href="tel:{{ $order->driver->phone }}" class="tabular-nums underline" dir="ltr">{{ $order->driver->phone }}</a>@endif</div>
                        <div class="text-xs text-slate-500">
                            @if ($order->assigned_at){{ __('عُيّن :time', ['time' => $order->assigned_at->format('H:i')]) }}@endif
                            @if ($order->arrived_at) · {{ __('وصل إلى العميل :time', ['time' => $order->arrived_at->format('H:i')]) }}@endif
                            @if ($order->delivered_at) · {{ __('سلّم :time وحصّل', ['time' => $order->delivered_at->format('H:i')]) }} <span class="tabular-nums">{{ number_format((float) $order->collected_amount, 2) }}</span>@endif
                            @if ($order->settlement) · <a href="{{ route('account-transfers.voucher', $order->settlement) }}" class="underline">{{ __('سند') }} {{ $order->settlement->number }}</a>@endif
                        </div>
                    @else
                        <div class="text-slate-500">{{ __('لم يُعيَّن مندوب بعد.') }}</div>
                    @endif
                    @if ($order->isOpen() && $drivers->isNotEmpty())
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'assign']) }}" class="flex gap-2 print:hidden">@csrf
                            <select name="driver_id" class="input !py-1.5" required aria-label="{{ __('المندوب') }}"><option value="">{{ __('اختر مندوبًا') }}</option>@foreach ($drivers as $d)<option value="{{ $d->id }}" @selected($order->driver_id === $d->id)>{{ $d->name }}</option>@endforeach</select>
                            <button class="btn btn-ghost !py-1.5 whitespace-nowrap">{{ $order->driver ? __('تغيير') : __('تعيين') }}</button>
                        </form>
                    @elseif ($order->isOpen())
                        <div class="text-xs text-slate-500">{{ __('أعطِ موظفًا دور «مندوب توصيل» (أو صلاحية التوصيل) في فرع :branch لكي يظهر هنا وفي تطبيقه.', ['branch' => $order->branch->name]) }}</div>
                    @endif
                </div>
            @endif

            @if ($order->pickup_split && in_array($order->status, ['new', 'accepted'], true))
                <div class="card space-y-1 text-sm print:hidden" data-pickup-split>
                    <div class="font-bold">{{ __('التجهيز من أكثر من فرع') }}</div>
                    <p class="text-slate-600 dark:text-slate-300">{{ __('اختار العميل الاستلام من :branch ووافق على تجهيز طلبه من أكثر من فرع: انقل الكمية الناقصة إلى هذا الفرع بتحويل مخزون.', ['branch' => $order->branch->name]) }} <a href="{{ route('transfers.index') }}" class="underline">{{ __('تحويلات المخزون') }}</a></p>
                </div>
            @endif

            @if ($sources)
                @php $here = collect($sources)->firstWhere('id', $order->location_id); @endphp
                <div class="card space-y-2 text-sm print:hidden" data-order-source>
                    <div class="flex items-center gap-2"><div class="font-bold">{{ __('موقع التجهيز') }}</div><span class="badge ms-auto">{{ __(\App\Models\OnlineStore::STOCK_SOURCES[$order->store->stock_source]) }}</span></div>
                    <div>{{ $order->location->name }} · {{ $order->branch->name }}</div>
                    @if ($here && $here['short'])
                        <div class="rounded-lg bg-amber-50 p-2 text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ trans_choice('{1} صنف واحد لا يكفي رصيده هنا|{2} صنفان لا يكفي رصيدهما هنا|[3,10] :count أصناف لا يكفي رصيدها هنا|[11,*] :count صنفًا لا يكفي رصيدها هنا', $here['short']) }} — @if (\App\Support\StockSites::canTransfer($order->store->establishment)){{ __('حوّل الطلب إلى موقع يغطيه، أو انقل الكمية بتحويل مخزون.') }} <a href="{{ route('transfers.index') }}" class="underline">{{ __('تحويلات المخزون') }}</a>@else{{ __('حوّل الطلب إلى موقع يغطيه.') }}@endif</div>
                    @else
                        <div class="text-xs text-slate-500">{{ __('الرصيد هنا يغطي الطلب كله.') }}</div>
                    @endif
                    @if (count($sources) > 1)
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'relocate']) }}" class="space-y-2" onsubmit="return confirm(@js(__('تحويل الطلب إلى الموقع المختار؟ يصير الطلب من طلبات فرعه.')))">@csrf
                            <label class="label !mb-1" for="relocate-loc">{{ __('تحويل الطلب إلى') }}</label><select id="relocate-loc" name="location_id" class="input !py-1.5" required>
                                @foreach ($sources as $src)@continue($src['id'] === $order->location_id)
                                    <option value="{{ $src['id'] }}">{{ $src['name'] }} · {{ $src['branch'] }} — {{ $src['short'] ? trans_choice('{1} ينقصه صنف|{2} ينقصه صنفان|[3,10] تنقصه :count أصناف|[11,*] ينقصه :count صنفًا', $src['short']) : __('يغطي الطلب') }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-ghost w-full">{{ __('تحويل الطلب') }}</button>
                        </form>
                    @endif
                </div>
            @endif

            @if ($order->isOpen())
                <div class="card space-y-2 print:hidden">
                    <div class="font-bold">{{ __('الإجراء التالي') }}</div>
                    @if ($order->status === 'preorder')
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('ينتظر وصول المنتج المطلوب مسبقًا. عند وصوله اضغط «وصل المنتج» في تبويب «طلبات مسبقة»، فيصير الطلب جديدًا ويصل العميل تنبيه.') }}</p>
                        <a href="{{ route('online-orders.index', ['tab' => 'preorder']) }}" class="btn btn-ghost w-full">{{ __('طلبات مسبقة') }}</a>
                    @endif
                    @if ($order->status === 'new')
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'accept']) }}">@csrf<button class="btn btn-primary w-full">{{ __('قبول وبدء التجهيز') }}</button></form>
                    @endif
                    @if (in_array($order->status, ['new', 'accepted'], true))
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'ready']) }}">@csrf<button class="btn btn-ghost w-full">{{ $order->shipping_carrier_id ? __('جاهز للشحن') : ($order->fulfilment === 'delivery' ? __('جاهز للتوصيل') : ($order->fulfilment === 'digital' ? __('جاهز للتسليم') : __('جاهز للاستلام'))) }}</button></form>
                    @endif
                    @if ($order->shipping_carrier_id && ! $order->awb && in_array($order->status, ['accepted', 'ready'], true))
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'ship']) }}" class="space-y-2" data-ship>@csrf
                            @if ($order->carrier && ! \App\Shipping\Carriers::driver($order->carrier)->automatic())
                                <input name="awb" class="input font-mono" dir="ltr" required maxlength="60" placeholder="{{ __('رقم البوليصة') }}" aria-label="{{ __('رقم البوليصة من موقع :name', ['name' => $order->carrier_name]) }}">
                                <button class="btn btn-primary w-full">{{ __('حفظ البوليصة وتسليم الشحنة') }}</button>
                            @else
                                @if ($order->carrier->code === 'torod')
                                    @php $mode = $order->carrier->settings['courier'] ?? 'cheapest'; @endphp
                                    <div data-torod-quotes data-url="{{ route('online-orders.shipping-quotes', $order) }}">
                                        <label class="label" for="ship-service">{{ __('شركة الشحن عبر طرود') }}</label>
                                        <div class="space-y-2">
                                            <select id="ship-service" name="service" class="input w-full" @required($mode === 'manual')>
                                                @if ($mode === 'manual')<option value="">{{ __('اعرض الأسعار ثم اختر') }}</option>@else<option value="">{{ $mode === 'fastest' ? __('الأسرع تلقائيًا') : __('الأرخص تلقائيًا') }}</option>@endif
                                            </select>
                                            <button type="button" class="btn btn-ghost w-full" onclick="torodQuotes(this)">{{ __('عرض الأسعار') }}</button>
                                        </div>
                                    </div>
                                @endif
                                <button class="btn btn-primary w-full">{{ __('إنشاء البوليصة لدى :name', ['name' => $order->carrier_name]) }}</button>
                            @endif
                        </form>
                    @endif
                    @if ($order->fulfilment === 'delivery' && ! $order->shipping_carrier_id && in_array($order->status, ['accepted', 'ready'], true))
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'dispatch']) }}" class="space-y-2">@csrf
                            @if ($drivers->isNotEmpty() && ! $order->driver_id)<select name="driver_id" class="input" aria-label="{{ __('المندوب') }}"><option value="">{{ __('بدون تعيين مندوب') }}</option>@foreach ($drivers as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                            @elseif ($order->driver_id)<input type="hidden" name="driver_id" value="{{ $order->driver_id }}">@endif
                            <button class="btn btn-ghost w-full">{{ __('خرج مع :name', ['name' => $order->driver?->name ?? __('المندوب')]) }}</button>
                        </form>
                    @endif
                    @if ($order->status === 'out_for_delivery' && $order->driver_id)
                        <form method="POST" action="{{ route('online-orders.action', [$order, 'deliver']) }}" class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" onsubmit="return confirm(@js(__('تأكيد تسليم الطلب وإصدار الفاتورة؟')))">@csrf
                            <div class="text-sm font-semibold">{{ __('تم التسليم — المندوب حصّل') }} <span class="tabular-nums">{{ number_format((float) $order->total, 2) }}</span></div>
                            <div class="flex gap-4 text-sm">
                                <label class="flex items-center gap-1.5"><input type="radio" name="method" value="cash" checked onchange="this.form.querySelector('[data-term]').hidden = true"> {{ __('نقد (عهدة)') }}</label>
                                @if ($terminals->isNotEmpty())<label class="flex items-center gap-1.5"><input type="radio" name="method" value="card" onchange="this.form.querySelector('[data-term]').hidden = false"> {{ __('شبكة') }}</label>@endif
                            </div>
                            <select name="payment_terminal_id" class="input" data-term hidden aria-label="{{ __('جهاز الشبكة') }}">@foreach ($terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select>
                            <button class="btn btn-primary w-full">{{ __('تم التسليم وإصدار الفاتورة') }}</button>
                            <div class="text-xs text-slate-500">{{ __('يسجّله المندوب عادةً من تطبيقه. يدخل النقد في عهدته حتى يسلّمه إلى الصندوق من «عهدة المندوبين».') }}</div>
                        </form>
                    @endif
                    @if ($order->status === 'pending_payment' && $payRequests->isNotEmpty())
                        {{-- ينتظر دافع LFEEN Pay (مراجعة TAS-2824): لا تحصيل في الصندوق حتى يُدفع الرابط أو يُلغى الطلب، فلا يُدفع مرتين --}}
                        <div class="border-t border-slate-200 pt-2 text-sm text-slate-500 dark:border-slate-800" data-await-pay>{{ $order->created_by ? __('الطلب مسودة بانتظار الدفع برابط LFEEN Pay، ويصير جديدًا بعد الدفع. أو أكّد دفعه هنا بطريقة أخرى، أو ألغِه.') : __('ينتظر الطلب الدفع برابط LFEEN Pay. يصير جديدًا بعد الدفع، أو ألغِه من هنا.') }}</div>
                        @if ($order->created_by && $order->awaitsAddress())
                            <p class="rounded-xl bg-slate-50 p-3 text-xs leading-5 text-slate-600 dark:bg-slate-800/60 dark:text-slate-300" data-awaits-address-hint>{{ __('يمكن تأكيد الدفع بطريقة أخرى بعد أن يحدد العميل عنوانه من الرابط وتُضاف رسوم التوصيل.') }}</p>
                        @elseif ($order->created_by)
                            {{-- مسودة الطلب اليدوي (TAS-3956): يُكمل دفعها بطريقة أخرى كمسودة نقطة البيع، فتُغلق روابطها ويصير الطلب جديدًا --}}
                            <form method="POST" action="{{ route('online-orders.pay-draft', $order) }}" class="space-y-2 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-pay-draft onsubmit="return confirm(@js(__('تأكيد قبض الدفعة؟ يُلغى رابط الدفع المفتوح.')))">@csrf
                                <div class="text-sm font-semibold">{{ __('تأكيد الدفع بطريقة أخرى') }}</div>
                                <div class="grid grid-cols-3 gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800" role="radiogroup" aria-label="{{ __('طريقة الدفع') }}">
                                    @foreach (['cash' => __('نقد'), 'card' => __('شبكة'), 'transfer' => __('تحويل')] as $k => $l)
                                        @continue(($k === 'card' && $terminals->isEmpty()) || ($k === 'transfer' && $bankAccounts->isEmpty()))
                                        <label class="pk-seg"><input type="radio" name="payments[0][method]" value="{{ $k }}" class="sr-only" @checked($k === 'cash') onchange="const f = this.form; f.querySelector('[data-term]').hidden = this.value !== 'card'; f.querySelector('[data-transfer]').hidden = this.value !== 'transfer'; f.querySelectorAll('[data-term] select, [data-transfer] input, [data-transfer] select').forEach((el) => el.disabled = el.closest('[hidden]') !== null)"><span>{{ $l }}</span></label>
                                    @endforeach
                                </div>
                                <div><label class="label" for="pd-amount">{{ __('المبلغ المقبوض') }}</label><input id="pd-amount" name="payments[0][amount]" type="number" min="0.01" max="{{ (float) $order->total }}" step="0.01" inputmode="decimal" dir="ltr" class="input" value="{{ number_format((float) $order->total, 2, '.', '') }}" required></div>
                                <div data-term hidden><select name="payments[0][payment_terminal_id]" class="input" disabled aria-label="{{ __('جهاز الشبكة') }}">@foreach ($terminals as $t)<option value="{{ $t->id }}">{{ $t->name }} · {{ $t->terminal_id }}</option>@endforeach</select></div>
                                <div data-transfer hidden class="grid grid-cols-2 gap-2"><select name="payments[0][financial_account_id]" class="input" disabled aria-label="{{ __('الحساب البنكي') }}">@foreach ($bankAccounts as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select><input name="payments[0][reference]" class="input" maxlength="60" dir="ltr" disabled placeholder="{{ __('رقم التحويل') }}" required></div>
                                <p class="text-xs text-slate-500">{{ __('الأقل من الإجمالي عربون، والباقي يُحصَّل عند التسليم.') }}</p>
                                <button class="btn btn-primary w-full">{{ __('تأكيد الدفع') }}</button>
                            </form>
                        @endif
                    @endif
                    @if ($order->awaitsShipment() && $order->status !== 'pending_payment')
                        {{-- طلب شركة الشحن (BUG-4955): الفاتورة بعد التسليم، فالمدفوع تصدر فاتورته آليًا والمستحق يُحصَّل بعد وصول الشحنة --}}
                        <div class="border-t border-slate-200 pt-2 text-sm text-slate-500 dark:border-slate-800" data-invoice-after-delivery>{{ $order->settledUpfront() ? __('تصدر الفاتورة آليًا عند تسليم الشحنة للعميل، ويُطبع مع الشحنة بيان الشحنة.') : __('يظهر التحصيل وإصدار الفاتورة بعد تسليم الشحنة للعميل، ويُطبع مع الشحنة بيان الشحنة.') }}</div>
                    @endif
                    @unless ($order->status === 'pending_payment' || $order->awaitsShipment())
                    @if ($channelInvoice)
                    {{-- فرع بلا محل (TAS-3923): الفاتورة من هنا على صندوق القناة، بلا نقطة بيع ولا وردية --}}
                    <form method="POST" action="{{ route('online-orders.action', [$order, 'complete']) }}" @class(['space-y-2 border-t border-slate-200 pt-2 dark:border-slate-800', 'hidden' => $order->status === 'preorder']) data-channel-invoice onsubmit="return confirm(@js(__('تأكيد تسليم الطلب وإصدار الفاتورة؟')))">@csrf
                        @if (($due = $order->dueOnDelivery()) > 0)
                            <div class="text-sm font-semibold">{{ __('المستحق عند الاستلام') }} <span class="tabular-nums">{{ number_format($due, 2) }}</span></div>
                            <div class="flex gap-4 text-sm">
                                <label class="flex items-center gap-1.5"><input type="radio" name="method" value="cash" checked onchange="this.form.querySelector('[data-transfer]').hidden = true"> {{ __('نقد') }}</label>
                                @if ($bankAccounts->isNotEmpty())<label class="flex items-center gap-1.5"><input type="radio" name="method" value="transfer" onchange="this.form.querySelector('[data-transfer]').hidden = false"> {{ __('تحويل بنكي') }}</label>@endif
                            </div>
                            <div class="grid gap-2" data-transfer hidden>
                                <select name="financial_account_id" class="input" aria-label="{{ __('الحساب المحوَّل إليه') }}">@foreach ($bankAccounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                                <input name="reference" class="input" placeholder="{{ __('رقم التحويل') }}" aria-label="{{ __('رقم التحويل') }}">
                            </div>
                        @else
                            <div class="text-xs text-slate-500">{{ __('الطلب مدفوع في المتجر، فتصدر فاتورته بالأسعار نفسها ويُرحَّل المبلغ إلى حساب بوابة الدفع.') }}</div>
                        @endif
                        <button class="btn btn-primary w-full">{{ __('تم التسليم وإصدار الفاتورة') }}</button>
                    </form>
                    @else
                    <div @class(['border-t border-slate-200 pt-2 dark:border-slate-800', 'hidden' => $order->status === 'preorder'])>
                        <div class="mb-1 text-xs text-slate-500">{{ __('التسليم والتحصيل يصدر فاتورة بالأسعار نفسها من صندوق الفرع:') }}</div>
                        @forelse ($registers as $r)
                            <a href="{{ route('pos', ['register' => $r->id, 'online' => $order->id]) }}" class="btn btn-primary mb-1 w-full">{{ __('تحصيل في :name', ['name' => $r->name]) }}</a>
                        @empty
                            <div class="text-sm text-amber-700 dark:text-amber-300">{{ __('افتح وردية على صندوق في :branch للتحصيل.', ['branch' => $order->branch->name]) }}</div>
                        @endforelse
                    </div>
                    @endif
                    @endunless
                    <button type="button" class="btn btn-ghost w-full text-rose-600" onclick="document.getElementById('dlg-cancel').showModal()">{{ __('إلغاء الطلب') }}</button>
                </div>
            @endif
            @if ($digitalCancel && ! $order->isOpen() && auth()->user()->can('return'))
                {{-- الطلب الرقمي المكتمل يلغيه التاجر أيضًا (TAS-3960): مرتجع كامل ورد المبلغ وإلغاء الوصول --}}
                <div class="card space-y-2 text-sm print:hidden" data-digital-cancel>
                    <p class="text-xs leading-5 text-slate-500">{{ __('إلغاء الطلب المكتمل يصدر مرتجعًا كاملًا لفاتورته، ويرد المبلغ إلى طريقة الدفع نفسها، ويلغي وصول العميل إلى المنتجات الرقمية.') }}</p>
                    <button type="button" class="btn btn-ghost w-full text-rose-600" onclick="document.getElementById('dlg-cancel').showModal()">{{ __('إلغاء الطلب') }}</button>
                </div>
            @endif

            <div class="card flex items-center gap-3 text-sm print:hidden">
                <img src="{{ $trackQr }}" alt="" class="h-24 w-24 rounded bg-white p-1">
                <div><div class="font-semibold">{{ __('رابط تتبع العميل') }}</div><button type="button" class="mt-1 underline" onclick="navigator.clipboard?.writeText('{{ $track }}').then(() => this.textContent = __('تم النسخ ✓'))">{{ __('نسخ الرابط') }}</button></div>
            </div>
        </aside>
    </div>


    <dialog id="dlg-cancel" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ route('online-orders.action', [$order, 'cancel']) }}" class="space-y-4 p-6">@csrf
            <h3 class="text-lg font-bold">{{ __('إلغاء الطلب') }} {{ $order->number }}</h3>
            <div><label class="label" for="cn-reason">{{ __('السبب (يظهر للعميل)') }}</label>
                <input id="cn-reason" name="reason" class="input" required maxlength="255" placeholder="{{ __('اختر سببًا أو اكتب') }}">
                {{-- أسباب جاهزة بأزرار بألوان الواجهة (قائمة datalist يرسمها المتصفح بلون النظام، فتظهر سوداء في الوضع الفاتح على ماك) --}}
                <div class="mt-2 flex flex-wrap gap-1.5">@foreach (['الصنف غير متوفر حاليًا', 'العنوان خارج نطاق التوصيل', 'تعذر التواصل مع العميل', 'طلب العميل الإلغاء'] as $r)<button type="button" class="rounded-full border border-slate-300 px-3 py-1 text-xs hover:bg-slate-100 dark:border-slate-600 dark:hover:bg-slate-800" onclick="const i = document.getElementById('cn-reason'); i.value = this.textContent; i.focus()">{{ __($r) }}</button>@endforeach</div></div>
            <p class="text-xs text-slate-500">{{ $digitalCancel ? ($order->invoice_id ? __('يصدر مرتجع كامل لفاتورة الطلب، ويُرد المبلغ إلى طريقة الدفع نفسها، ويُلغى وصول العميل إلى المنتجات الرقمية. والرمز الذي فتحه العميل لا يعود إلى المخزون.') : __('يُلغى وصول العميل إلى المنتجات الرقمية، ويُرد المدفوع إلكترونيًا. والرمز الذي فتحه العميل لا يعود إلى المخزون.')) : __('يُفك حجز الكمية فورًا.') }}</p>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('رجوع') }}</button><button class="btn btn-primary">{{ __('إلغاء الطلب') }}</button></div>
        </form>
    </dialog>
    @if (session('print_label') && $order->awb)
        <script>
            // البوليصة فور إصدارها (TAS-3834): التطبيق يطبعها على طابعته المحفوظة، والويب على طابعة البوليصة في صندوق الجهاز، وجهاز بلا إعداد طباعة لا يتغير
            addEventListener('load', () => { const a = document.querySelector('[data-label-open]'); if (a) window.lfeenPrint?.route?.(a.href); });
        </script>
    @endif
    @if ($order->carrier?->code === 'torod' && ! $order->awb)
        <script>
            // أسعار شركات الشحن عبر طرود: تُملأ في القائمة (الاسم — السعر · المدة)، والأولى هي الأرخص أو الأسرع حسب الإعداد
            async function torodQuotes(btn) {
                const box = btn.closest('[data-torod-quotes]'), sel = box.querySelector('select');
                btn.disabled = true; btn.textContent = @js(__('جارٍ جلب الأسعار…'));
                try {
                    const r = await fetch(box.dataset.url, { headers: { Accept: 'application/json' } }), j = await r.json();
                    if (!r.ok) throw new Error(Object.values(j.errors || {})[0]?.[0] || j.message || r.status);
                    if (!j.quotes.length) throw new Error(@js(__('لا توجد شركة شحن متاحة لدى طرود لهذا الطلب (المدينة أو الوزن).')));
                    [...sel.options].slice(1).forEach(o => o.remove());
                    for (const q of j.quotes) {
                        const fee = (q.rate + q.cod_fee).toFixed(2);
                        sel.add(new Option(`${q.name} — ${fee} ${j.cur}${q.eta ? ' · ' + q.eta : ''}`, q.id));
                    }
                    if (sel.required) sel.value = j.quotes[0].id;
                    sel.focus();
                } catch (e) { toast(e.message, 'error'); }
                btn.disabled = false; btn.textContent = @js(__('تحديث الأسعار'));
            }
        </script>
    @endif
    @if ($canDeliver ?? false)
    {{-- BUG-4238: تسليم عمل الطلب للعميل --}}
    <x-form-dialog id="dlg-deliver" :label="__('تسليم للعميل')" :title="__('تسليم العمل للعميل')" :action="route('online-orders.deliverables.store', $order)" :multipart="true" :submit="__('تسليم')" :hint="__('يظهر للعميل في صفحة طلبه فورًا، ويصله تنبيه برابط الطلب.')">
        <div class="sm:col-span-2"><span class="label">{{ __('نوع التسليم') }}</span>
            <div class="grid grid-cols-3 gap-2" role="radiogroup" data-deliver-kinds>
                @foreach (['file' => __('ملف'), 'link' => __('رابط'), 'text' => __('نص')] as $k => $l)
                    <label class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-slate-200 p-2 text-sm font-medium has-checked:border-slate-900 has-checked:bg-slate-900 has-checked:text-white dark:border-slate-700 dark:has-checked:border-white dark:has-checked:bg-white dark:has-checked:text-slate-900"><input type="radio" name="kind" value="{{ $k }}" class="sr-only" @checked($k === 'file') required>{{ $l }}</label>
                @endforeach
            </div>
        </div>
        <div class="sm:col-span-2" data-kind="file"><label class="label" for="dl-file">{{ __('الملف') }}</label><input id="dl-file" name="file" type="file" class="input" accept="{{ collect(\App\Models\McpUpload::FILE_EXT)->map(fn ($e) => '.'.$e)->implode(',') }}"><p class="mt-1 text-xs text-slate-500">{{ __('حتى 50 ميغابايت: PDF، وWord، وExcel، وPowerPoint، والصور، والصوت والفيديو، وZIP.') }}</p></div>
        <div class="sm:col-span-2 hidden" data-kind="link"><label class="label" for="dl-link">{{ __('الرابط') }}</label><input id="dl-link" name="link" type="url" maxlength="500" class="input" dir="ltr" placeholder="https://"></div>
        <div class="sm:col-span-2 hidden" data-kind="text"><label class="label" for="dl-body">{{ __('المحتوى') }}</label><textarea id="dl-body" name="body" rows="6" maxlength="20000" class="input" placeholder="{{ __('مثلًا: الأسئلة المطلوبة، أو بيانات الدخول، أو رمز التفعيل') }}"></textarea></div>
        <div><label class="label" for="dl-name">{{ __('الاسم الظاهر للعميل') }}</label><input id="dl-name" name="name" maxlength="150" class="input" placeholder="{{ __('اختياري') }}"></div>
        @if ($order->items->count() > 1)
        <div><label class="label" for="dl-item">{{ __('البند') }}</label><select id="dl-item" name="item" class="input"><option value="">{{ __('الطلب كله') }}</option>@foreach ($order->items as $i)<option value="{{ $i->id }}">{{ $i->name }}</option>@endforeach</select></div>
        @endif
        <div class="sm:col-span-2"><label class="label" for="dl-note">{{ __('ملاحظة للعميل') }}</label><input id="dl-note" name="note" maxlength="500" class="input" placeholder="{{ __('اختياري') }}"></div>
    </x-form-dialog>
    <script>
        (() => {
            const dlg = document.getElementById('dlg-deliver');
            const sync = () => { const k = dlg.querySelector('[name=kind]:checked')?.value || 'file'; dlg.querySelectorAll('[data-kind]').forEach(el => { const on = el.dataset.kind === k; el.classList.toggle('hidden', !on); el.querySelector('input,textarea').required = on; }); };
            dlg.querySelectorAll('[name=kind]').forEach(r => r.addEventListener('change', sync)); sync();
        })();
    </script>
    @endif
</x-layouts.app>
