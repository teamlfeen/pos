@php
    use App\Models\GiftCard;
    $f = fn ($v) => number_format((float) $v, 2);
    $u = auth()->user();
    $tz = config('app.display_timezone');
    $open = in_array($card->status, ['active', 'redeemed'], true);
@endphp
<x-layouts.app :title="GiftCard::TYPES[$card->type].' '.$card->maskedCode()" :subtitle="$card->recipient_name ? 'باسم '.$card->recipient_name : null">
    <x-slot:actions>
        <a href="{{ route('gift-cards.index') }}" class="btn btn-ghost">كل البطاقات</a>
        <a href="{{ route('gift-cards.print', [$card, 'autoprint' => 1]) }}" target="_blank" class="btn btn-ghost">طباعة البطاقة</a>
        <a href="{{ route('gift-cards.print', [$card, 'format' => '80', 'autoprint' => 1]) }}" target="_blank" class="btn btn-ghost">حراري</a>
        <a href="{{ route('gift-cards.print', [$card, 'pdf' => 1]) }}" target="_blank" class="btn btn-ghost">PDF</a>
        <button type="button" class="btn btn-ghost" onclick="navigator.clipboard?.writeText(@js($publicUrl)).then(() => this.textContent = 'تم النسخ ✓')">رابط الرصيد</button>
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4">
            {{-- البطاقة كما تُطبع --}}
            <div class="relative aspect-[1.586] overflow-hidden rounded-2xl bg-slate-900 p-5 text-white shadow-lg dark:bg-white dark:text-slate-900">
                <div class="flex items-start justify-between">
                    <div><div class="text-xs opacity-60">{{ $u->establishment->name }}</div><div class="mt-0.5 text-lg font-bold">{{ GiftCard::TYPES[$card->type] }}</div></div>
                    <span class="rounded-full border border-current px-2 py-0.5 text-xs opacity-80">{{ GiftCard::STATUSES[$card->status] }}</span>
                </div>
                <div class="absolute inset-x-5 bottom-5">
                    <div class="text-3xl font-bold tabular-nums" dir="ltr">{{ $f($card->balance) }} <span class="text-sm font-normal opacity-60">SAR</span></div>
                    <div class="mt-2 flex items-end justify-between gap-2 text-sm">
                        <span class="font-mono tracking-widest" dir="ltr">{{ $card->displayCode() }}</span>
                        <span class="text-xs opacity-60">@if ($card->expires_on)حتى <bdi dir="ltr">{{ $card->expires_on->format('Y-m') }}</bdi>@else بدون انتهاء @endif</span>
                    </div>
                </div>
            </div>

            <div class="card space-y-2 text-sm">
                <div class="flex justify-between"><span class="text-slate-500">القيمة الأصلية</span><b class="tabular-nums">{{ $f($card->initial_amount) }}</b></div>
                <div class="flex justify-between"><span class="text-slate-500">المستخدم</span><span class="tabular-nums">{{ $f(-$transactions->where('type', 'redeem')->sum('amount') - $transactions->where('type', 'refund')->sum('amount')) }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">الرصيد</span><b class="text-lg tabular-nums">{{ $f($card->balance) }}</b></div>
                <div class="flex justify-between"><span class="text-slate-500">الصلاحية</span><span class="tabular-nums">{{ $card->expires_on?->format('Y-m-d') ?? 'بدون انتهاء' }}</span></div>
                <div class="flex justify-between"><span class="text-slate-500">الإصدار</span><span class="text-end"><bdi dir="ltr">{{ $card->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi> · {{ $card->branch?->code ?? 'المنشأة' }}<span class="block text-xs text-slate-500">{{ $card->user?->name }}</span></span></div>
                @if ($card->batch)<div class="flex justify-between"><span class="text-slate-500">ضمن إصدار</span><a href="{{ route('gift-cards.index', ['batch' => $card->batch, 'status' => 'all']) }}" class="underline" dir="ltr">{{ $card->batch }}</a></div>@endif
                @if ($card->invoice)<div class="flex justify-between"><span class="text-slate-500">من المرتجع</span><a href="{{ route('invoices.show', $card->invoice) }}" class="underline" dir="ltr">{{ $card->invoice->number }}</a></div>@endif
                @if ($card->party)<div class="flex justify-between"><span class="text-slate-500">العميل</span><a href="{{ route('parties.show', $card->party) }}" class="underline">{{ $card->party->name }}</a></div>@endif
                @if ($card->recipient_phone)<div class="flex justify-between"><span class="text-slate-500">جوال الحامل</span><span dir="ltr">{{ $card->recipient_phone }}</span></div>@endif
                @if ($card->message)<div class="rounded-xl bg-slate-50 p-3 text-center italic dark:bg-slate-800/60">«{{ $card->message }}»</div>@endif
                @if ($card->pin)<div class="flex justify-between"><span class="text-slate-500">الرمز السري</span><span class="font-mono" dir="ltr">{{ $card->pin }}</span></div>@endif
            </div>

            @if ($open)
                <div class="card space-y-2">
                    <div class="font-bold">إجراءات</div>
                    @if ($card->type === 'gift' && ! $card->isExpired())<button type="button" class="btn btn-ghost w-full justify-center" onclick="openForm('dlg-topup')">شحن رصيد</button>@endif
                    @can('price-override')<button type="button" class="btn btn-ghost w-full justify-center" onclick="openForm('dlg-extend', {expires_on: @js($card->expires_on?->format('Y-m-d'))})">تمديد الصلاحية</button>@endcan
                    @if ($u->can('manage-cash') && $u->can('price-override'))<button type="button" class="btn btn-ghost w-full justify-center text-rose-600" onclick="openForm('dlg-cancel')">إلغاء البطاقة</button>@endif
                </div>
            @endif
        </div>

        @php
            $groups = [
                'all' => ['السجل', $transactions],
                'use' => ['الاستخدام', $transactions->whereIn('type', ['redeem', 'refund'])],
                'load' => ['الإصدار والشحن', $transactions->whereIn('type', ['issue', 'topup'])],
                'admin' => ['الصلاحية والإلغاء', $transactions->whereIn('type', ['extend', 'expire', 'cancel'])],
            ];
        @endphp
        <div class="card min-w-0 !pt-2 lg:col-span-2" data-tabs="gift-card">
            <div class="tabs mb-4" role="tablist" aria-label="سجل البطاقة">
                @foreach ($groups as $key => [$label, $list])
                    @if ($key === 'all' || $list->isNotEmpty())<button type="button" role="tab" class="tab" data-tab="{{ $key }}">{{ $label }} <span class="tab-count">{{ $list->count() }}</span></button>@endif
                @endforeach
            </div>
            @foreach ($groups as $key => [$label, $list])
                @continue($key !== 'all' && $list->isEmpty())
                <section data-panel="{{ $key }}" role="tabpanel" class="overflow-x-auto" @if ($key !== 'all') hidden @endif>
                    <table class="table">
                        <thead><tr><th>التاريخ</th><th>الحركة</th><th>المستند / الطريقة</th><th class="text-end">المبلغ</th><th class="text-end">الرصيد بعدها</th><th>بواسطة</th></tr></thead>
                        <tbody>
                        @foreach ($list as $t)
                            <tr>
                                <td class="whitespace-nowrap text-sm tabular-nums text-slate-500">{{ $t->created_at->timezone($tz)->format('Y-m-d H:i') }}<div class="text-xs">{{ $t->branch?->code }}</div></td>
                                <td class="text-sm font-medium">{{ GiftCard::TX_TYPES[$t->type] ?? $t->type }}</td>
                                <td class="text-sm">
                                    @if ($t->invoice)<a href="{{ route('invoices.show', $t->invoice) }}" class="hover:underline" dir="ltr">{{ $t->invoice->number }}</a>@endif
                                    @if ($t->movement){{ \App\Models\CashMovement::VOUCHER_METHODS[$t->movement->method] ?? $t->movement->method }}<span class="text-slate-500"> · {{ $t->movement->terminal?->name ?? $t->movement->financialAccount?->name }}</span>@endif
                                    @if ($t->note && $t->note !== $t->invoice?->number)<div class="text-xs text-slate-500">{{ $t->note }}</div>@endif
                                </td>
                                <td @class(['text-end font-semibold tabular-nums', 'text-emerald-600 dark:text-emerald-400' => $t->amount > 0, 'text-rose-600 dark:text-rose-400' => $t->amount < 0])>{{ (float) $t->amount ? ($t->amount > 0 ? '+' : '').$f($t->amount) : '—' }}</td>
                                <td class="text-end tabular-nums">{{ $f($t->balance_after) }}</td>
                                <td class="text-sm text-slate-500">{{ $t->user?->name ?? 'النظام' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </section>
            @endforeach
        </div>
    </div>

    @if ($open)
        <x-form-dialog id="dlg-topup" label="شحن رصيد" :action="route('gift-cards.top-up', $card)" wide>
            <div class="sm:col-span-2"><label class="label" for="tp-amount">المبلغ</label><input id="tp-amount" name="amount" type="number" step="0.01" min="1" class="input text-lg" required dir="ltr"></div>
            @include('partials.pay-fields', ['prefix' => 'tp'])
        </x-form-dialog>
        <x-form-dialog id="dlg-extend" label="تمديد الصلاحية" :action="route('gift-cards.extend', $card)">
            <div class="sm:col-span-2"><label class="label" for="ex-date">صالحة حتى</label><input id="ex-date" name="expires_on" type="date" class="input" min="{{ now($tz)->toDateString() }}" required></div>
        </x-form-dialog>
        <x-form-dialog id="dlg-cancel" label="إلغاء البطاقة" :action="route('gift-cards.cancel', $card)" wide>
            <div class="sm:col-span-2"><label class="label" for="cn-note">السبب</label><input id="cn-note" name="note" class="input" required maxlength="255" placeholder="مثال: البطاقة مفقودة وصدرت بدلها، طلب العميل استرداد المبلغ"></div>
            <div class="sm:col-span-2"><label class="label" for="cn-refund">الرصيد ({{ $f($card->balance) }})</label>
                <select id="cn-refund" name="refund" class="input" onchange="document.querySelectorAll('#dlg-cancel [data-refund]').forEach(e => { e.hidden = this.value !== 'cash'; e.querySelectorAll('select,input').forEach(i => i.disabled = e.hidden) })">
                    <option value="none">بدون رد — {{ $card->type === 'promo' ? 'يُعكس مصروف القسائم' : 'يتحول لإيراد أرصدة غير مستخدمة' }}</option>
                    @if ($card->type !== 'promo' && (float) $card->balance > 0)<option value="cash">رد المبلغ للعميل من الصندوق</option>@endif
                </select></div>
            <div class="contents" data-refund hidden>@include('partials.pay-fields', ['prefix' => 'cn'])</div>
        </x-form-dialog>
        <script>addEventListener('DOMContentLoaded', () => document.getElementById('cn-refund')?.dispatchEvent(new Event('change')))</script>
    @endif
    @if (session('print_url'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(session('print_url')), '_blank'))</script>@endif
</x-layouts.app>
