@php
    use App\Integrations\Stores\StoreSync;
    use App\Models\OnlineOrder;
    use App\Models\StoreIntegration;
    $tz = config('app.display_timezone');
    $when = fn ($t) => $t ? $t->timezone($tz)->format('Y-m-d H:i') : '—';
@endphp
<x-layouts.app title="ربط المتاجر الإلكترونية" subtitle="اربط متجرك في زد أو سلة: تصل طلباته إلى «طلبات المتجر» وتحجز الكمية من موقع المتجر المحلي، والكميات المتوفرة تُرسل إليه حسب رمز الصنف (SKU) كل 15 دقيقة.">
    <x-slot:actions>
        <a href="{{ route('online-orders.index') }}" class="btn btn-ghost">الطلبات</a>
        <a href="{{ route('online-stores.index') }}" class="btn btn-ghost">المتجر الإلكتروني</a>
    </x-slot:actions>

    @if ($errors->any())<div class="mb-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950 dark:text-rose-300">{{ $errors->first() }}</div>@endif

    @if ($stores->isEmpty())
        <div class="card text-sm">يحتاج الربط إلى متجر محلي يحدد الفرع وموقع المخزون. <a href="{{ route('online-stores.index') }}" class="underline">أنشئ متجرًا</a> أولًا.</div>
    @else
        <div class="grid items-start gap-4 lg:grid-cols-2">
            @foreach ($providers as $key => $p)
                @php($i = $integrations[$key] ?? null)
                <div class="card space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-lg font-bold">{{ $p['label'] }}</h3>
                        @if (! $p['available'])
                            <span class="badge">قريبًا</span>
                        @elseif ($i)
                            <span class="badge {{ $i->status === 'connected' ? 'badge-good' : '' }}">{{ StoreIntegration::STATUSES[$i->status] }}</span>
                        @else
                            <span class="badge">غير مربوط</span>
                        @endif
                        @if ($i?->external_store_name)<span class="text-sm text-slate-500">{{ $i->external_store_name }} · #{{ $i->external_store_id }}</span>@endif
                    </div>

                    @if (! $p['available'])
                        <p class="text-sm text-slate-500">ربط {{ $p['label'] }} قيد الإعداد بالطريقة نفسها: طلبات المتجر، ومزامنة المخزون حسب SKU.</p>
                    @else
                        @if (! $p['configured'])
                            <p class="rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700">لإتمام الربط يلزم تطبيق في لوحة شركاء {{ $p['label'] }}، ثم تُضاف بياناته إلى إعدادات الخادم: <bdi dir="ltr" class="whitespace-nowrap">Client ID</bdi> و<bdi dir="ltr" class="whitespace-nowrap">Client Secret</bdi>. يمكنك حفظ الإعدادات الآن.</p>
                        @endif
                        <form method="POST" action="{{ route('integrations.save', $key) }}" class="grid gap-3 sm:grid-cols-2">
                            @csrf
                            <div><label class="label" for="st-{{ $key }}">المتجر المحلي (الفرع والمخزون)</label>
                                <select id="st-{{ $key }}" name="online_store_id" class="input" required>@foreach ($stores as $s)<option value="{{ $s->id }}" @selected($i?->online_store_id === $s->id)>{{ $s->name }} · {{ $s->location->name }}</option>@endforeach</select></div>
                            <div><label class="label" for="ac-{{ $key }}">حساب مستحقات {{ $p['label'] }}</label>
                                <select id="ac-{{ $key }}" name="settlement_account_id" class="input"><option value="">— يختار الكاشير طريقة الدفع —</option>@foreach ($accounts as $a)<option value="{{ $a->id }}" @selected($i?->settlement_account_id === $a->id)>{{ $a->name }}</option>@endforeach</select>
                                <p class="mt-1 text-xs text-slate-500">الطلب المدفوع إلكترونيًا يُفوتر تحويلًا إلى هذا الحساب حتى يحوّل {{ $p['label'] }} المبلغ.</p></div>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="import_orders" value="0"><input type="checkbox" name="import_orders" value="1" class="size-4" @checked($i?->import_orders ?? true)> استيراد الطلبات</label>
                            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="sync_stock" value="0"><input type="checkbox" name="sync_stock" value="1" class="size-4" @checked($i?->sync_stock ?? true)> إرسال الكميات المتوفرة</label>
                            <div class="flex flex-wrap gap-2 sm:col-span-2">
                                <button class="btn btn-ghost">حفظ</button>
                                <button name="connect" value="1" class="btn btn-primary" @disabled(! $p['configured'])>{{ $i?->connected() ? 'إعادة الربط' : 'ربط مع '.$p['label'] }}</button>
                            </div>
                        </form>

                        @if ($i)
                            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 border-t border-slate-200 pt-3 text-sm dark:border-slate-800">
                                <dt class="text-slate-500">آخر إرسال للمخزون</dt><dd class="tabular-nums">{{ $when($i->last_stock_sync_at) }}</dd>
                                <dt class="text-slate-500">آخر طلب مستورد</dt><dd class="tabular-nums">{{ $when($i->last_order_at) }}</dd>
                                @if ($i->token_expires_at)<dt class="text-slate-500">صلاحية الربط حتى</dt><dd class="tabular-nums">{{ $i->token_expires_at->timezone($tz)->format('Y-m-d') }}</dd>@endif
                            </dl>
                            @if ($i->last_error)<p class="rounded-xl bg-amber-50 p-3 text-sm text-amber-800 dark:bg-amber-950 dark:text-amber-200">{{ $i->last_error }}</p>@endif
                            <details class="text-sm"><summary class="cursor-pointer text-slate-500">رابط استقبال الطلبات (Webhook)</summary>
                                <p class="mt-2 text-xs text-slate-500">يُسجَّل تلقائيًا عند الربط. انسخه فقط إذا طلب منك {{ $p['label'] }} إدخاله يدويًا، ولا تشاركه.</p>
                                <input class="input mt-1 text-xs" dir="ltr" readonly value="{{ StoreSync::webhookUrl($i) }}" onclick="this.select()"></details>
                            @if ($i->connected())
                                <div class="flex flex-wrap gap-2">
                                    <form method="POST" action="{{ route('integrations.sync', $key) }}">@csrf<button class="btn btn-ghost">إرسال المخزون الآن</button></form>
                                    <form method="POST" action="{{ route('integrations.disconnect', $key) }}" onsubmit="return confirm('فصل الربط مع {{ $p['label'] }}؟ تتوقف الطلبات ومزامنة المخزون.')">@csrf<button class="btn btn-ghost text-rose-600">فصل الربط</button></form>
                                </div>
                            @endif
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        <div class="card mt-4">
            <h3 class="mb-2 font-semibold">آخر الطلبات المستوردة</h3>
            @if ($orders->isEmpty())
                <p class="text-sm text-slate-500">لم تصل طلبات من المتاجر الخارجية بعد.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="text-slate-500"><tr class="text-right"><th class="py-1">الطلب</th><th>المتجر</th><th>العميل</th><th>الإجمالي</th><th>الحالة</th></tr></thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach ($orders as $o)
                                <tr>
                                    <td class="py-1.5"><a href="{{ route('online-orders.show', $o) }}" class="underline">{{ $o->number }}</a></td>
                                    <td class="whitespace-nowrap">{{ StoreIntegration::PROVIDERS[$o->source] ?? $o->source }} <bdi class="text-slate-500">#{{ $o->external_number }}</bdi></td>
                                    <td>{{ $o->customer_name }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ number_format((float) $o->total, 2) }}@if ($o->paid_online) <span class="badge badge-good">مدفوع</span>@endif</td>
                                    <td class="whitespace-nowrap">{{ OnlineOrder::STATUSES[$o->status] ?? $o->status }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
</x-layouts.app>
