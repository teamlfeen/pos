{{-- طلب خدمة واحد (TAS-3147): ملخصه ودفعه، ومراحله حتى التنفيذ أو الرفض مع الاسترداد --}}
<x-layouts.app :title="$order->title()" :subtitle="__('طلب رقم :id', ['id' => $order->public_id])">
    @php
        $tz = config('app.display_timezone');
        $fmt = fn ($d) => $d?->timezone($tz)->format('Y-m-d H:i');
        $steps = [
            [__('أُرسل الطلب'), $order->created_at],
            [__('دُفع المبلغ'), $order->paid_at],
            [__('بدأ التنفيذ'), $order->started_at],
            [$order->status === 'rejected' ? __('رُفض الطلب') : __('نُفّذ'), $order->finished_at],
        ];
    @endphp

    <div class="mb-4"><a href="{{ route('platform-services.index') }}" class="text-sm underline">{{ __('كل الخدمات والطلبات') }}</a></div>

    <div class="grid gap-4 lg:grid-cols-3">
        <section class="card space-y-4 lg:col-span-2" data-order-summary>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="font-bold">{{ __('تفاصيل الطلب') }}</h2>
                <span class="badge {{ $order->statusBadge() }}" data-status="{{ $order->status }}">{{ $order->statusLabel() }}</span>
            </div>
            <dl class="grid gap-3 text-sm sm:grid-cols-3">
                <div><dt class="text-slate-500">{{ __('الباقة') }}</dt><dd class="font-bold">{{ $order->package?->label() ?? $order->package_name }}</dd></div>
                <div><dt class="text-slate-500">{{ $order->service->measure === 'views' ? __('عدد الظهور') : __('مدة الحملة') }}</dt><dd class="font-bold">{{ $order->service->quantityLabel($order->quantity) }}</dd></div>
                <div><dt class="text-slate-500">{{ __('المبلغ شامل الضريبة') }}</dt><dd class="font-bold"><bdi>{{ number_format((float) $order->price, 2) }}</bdi> <x-sar /></dd></div>
            </dl>
            <dl class="space-y-3 border-t border-slate-200 pt-4 text-sm dark:border-slate-800">
                @foreach (\App\Models\ServiceOrder::BRIEF as $k => [$label])
                    @continue(blank($order->brief[$k] ?? null))
                    <div><dt class="text-slate-500">{{ __($label) }}</dt><dd class="mt-0.5 whitespace-pre-line break-words">@if ($k === 'link')<a class="underline" href="{{ $order->brief[$k] }}" target="_blank" rel="noopener noreferrer" dir="ltr">{{ $order->brief[$k] }}</a>@else{{ $order->brief[$k] }}@endif</dd></div>
                @endforeach
            </dl>
            @if (filled($order->result_note))
                <div class="rounded-xl border border-slate-900 p-3 text-sm dark:border-white" data-result>
                    <p class="font-bold">{{ $order->status === 'rejected' ? __('سبب الرفض') : __('رد فريق المنصة') }}</p>
                    <p class="mt-1 whitespace-pre-line break-words">{{ $order->result_note }}</p>
                    @if ($order->refund_status)<p class="mt-2 text-slate-500">{{ __(\App\Models\ServiceOrder::REFUNDS[$order->refund_status]) }}@if ((float) $order->refunded_amount > 0) — <bdi>{{ number_format((float) $order->refunded_amount, 2) }}</bdi> <x-sar />@endif</p>@endif
                </div>
            @endif
        </section>

        <aside class="space-y-4">
            @if ($order->status === 'awaiting_payment' && $isOwner)
                <section class="card" data-pay>
                    <h2 class="font-bold">{{ __('الدفع') }}</h2>
                    @if ($methods || \App\Platform\ServiceBalance::canSpend($order->establishment_id))
                        <form method="POST" action="{{ route('subscription.pay') }}">
                            @csrf
                            <input type="hidden" name="purpose" value="service"><input type="hidden" name="cycle" value="once"><input type="hidden" name="service_order" value="{{ $order->public_id }}">
                            <p class="mt-2 text-sm text-slate-500">{{ __('دفعة واحدة بمبلغ :amount ريال شاملة الضريبة، وتصلك فاتورتها.', ['amount' => number_format((float) $order->price, 2)]) }}</p>
                            @include('billing.partials.methods', ['noSaveCard' => true])
                            @if ($methods)<button class="btn btn-primary mt-5 w-full" data-pay-now>{{ __('ادفع الآن') }}</button>@endif
                        </form>
                    @else
                        <p class="mt-2 text-sm text-slate-500">{{ __('للدفع تواصل مع الدعم') }}@if (config('platform.support_phone')): <bdi dir="ltr">{{ config('platform.support_phone') }}</bdi>@endif</p>
                    @endif
                    <form method="POST" action="{{ route('platform-services.cancel', $order) }}" class="mt-3" onsubmit="return confirm(@js(__('إلغاء هذا الطلب؟')))">
                        @csrf @method('DELETE')
                        <button class="btn btn-ghost w-full">{{ __('إلغاء الطلب') }}</button>
                    </form>
                </section>
            @endif

            <section class="card" data-steps>
                <h2 class="font-bold">{{ __('المراحل') }}</h2>
                <ol class="mt-3 space-y-3 text-sm">
                    @foreach ($steps as [$label, $at])
                        <li class="flex items-start gap-3">
                            <span @class(['mt-1 size-2.5 shrink-0 rounded-full', 'bg-slate-900 dark:bg-white' => $at, 'border border-slate-300 dark:border-slate-600' => ! $at])></span>
                            <span><span @class(['font-bold' => $at, 'text-slate-500' => ! $at])>{{ $label }}</span>@if ($at)<bdi class="block text-xs text-slate-500">{{ $fmt($at) }}</bdi>@endif</span>
                        </li>
                    @endforeach
                </ol>
                @if ($order->payment && $isOwner)
                    <a class="btn btn-ghost mt-4 w-full border border-slate-300 dark:border-slate-700" href="{{ route('subscription.invoice', $order->payment) }}" target="_blank" rel="noopener">{{ __('الفاتورة') }}</a>
                @endif
            </section>
        </aside>
    </div>
</x-layouts.app>
