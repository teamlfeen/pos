@php
    use App\Models\GiftCard;
    $f = fn ($v) => number_format((float) $v, 2);
    $u = auth()->user();
    $tabs = ['active' => 'السارية', 'redeemed' => 'المستخدمة', 'expired' => 'المنتهية', 'cancelled' => 'الملغاة', 'all' => 'الكل'];
@endphp
<x-layouts.app title="بطاقات الهدايا والقسائم" subtitle="رصيد مدفوع مقدماً يستخدمه حامله في أي فرع كطريقة دفع. يبقى التزاماً على المنشأة حتى يُستخدم أو تنتهي صلاحيته.">
    <x-slot:actions>
        @can('reports')<a href="{{ route('reports.show', 'gift-cards') }}" class="btn btn-ghost">التقرير</a>@endcan
        @can('settings')<button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-gc-settings').showModal()">الإعدادات</button>@endcan
        @can('price-override')<button type="button" class="btn btn-ghost" onclick="openForm('dlg-promo')">+ قسائم ترويجية</button>@endcan
        <button type="button" class="btn btn-primary" onclick="openForm('dlg-sell')">+ بيع بطاقة هدية</button>
    </x-slot:actions>

    <div class="mb-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="الأرصدة القائمة (التزام 2109)" :value="$summary['outstanding']" money :hint="$summary['active'].' بطاقة سارية'" />
        <x-stat label="المبيع والمشحون هذا الشهر" :value="$summary['sold_month']" money hint="دخل الصندوق بدون ضريبة — الضريبة على فاتورة الاستخدام" />
        <x-stat label="المستخدم في الفواتير هذا الشهر" :value="$summary['redeemed_month']" money />
        <x-stat label="تنتهي خلال 30 يوم" :value="$summary['expiring']" :tone="$summary['expiring'] ? 'warn' : null" :hint="'أرصدة منتهية هذه السنة '.$f($summary['breakage_year'])" />
    </div>

    <form method="GET" action="{{ route('gift-cards.index') }}" class="card mb-4 flex flex-wrap items-end gap-3 !p-3" id="gc-check">
        <div class="min-w-64 flex-1"><label class="label !text-xs" for="gc-q">رقم البطاقة أو اسم الحامل أو الجوال</label>
            <input id="gc-q" name="q" value="{{ request('q') }}" class="input text-lg tracking-wider" dir="ltr" autocomplete="off" placeholder="امسح باركود البطاقة…" autofocus></div>
        <div><label class="label !text-xs" for="gc-type">النوع</label><select id="gc-type" name="type" class="input !w-44"><option value="">الكل</option>@foreach (GiftCard::TYPES as $k => $l)<option value="{{ $k }}" @selected($type === $k)>{{ $l }}</option>@endforeach</select></div>
        <input type="hidden" name="status" value="{{ $status }}">
        <button class="btn btn-primary">بحث</button>
    </form>

    <div class="mb-3 flex flex-wrap gap-1 border-b border-slate-200 dark:border-slate-800">
        @foreach ($tabs as $k => $l)
            <a href="{{ request()->fullUrlWithQuery(['status' => $k, 'page' => null]) }}" @class(['-mb-px border-b-2 px-3 py-2 text-sm', 'border-slate-900 font-semibold dark:border-white' => $status === $k, 'border-transparent text-slate-500 hover:text-slate-900 dark:hover:text-white' => $status !== $k])>
                {{ $l }} <span class="text-xs text-slate-400 tabular-nums">{{ $k === 'all' ? $counts->sum() : ($counts[$k] ?? 0) }}</span></a>
        @endforeach
        @if (request('batch'))<span class="ms-auto self-center text-sm">الإصدار <b dir="ltr">{{ request('batch') }}</b> · <a href="{{ route('gift-cards.batch', request('batch')) }}" target="_blank" class="underline">طباعة الكل</a> · <a href="{{ route('gift-cards.index') }}" class="text-slate-500 underline">إلغاء الفلتر</a></span>@endif
    </div>

    <div class="card overflow-x-auto">
        <table class="table">
            <thead><tr><th>البطاقة</th><th>النوع</th><th>الحامل</th><th>الإصدار</th><th class="text-end">القيمة</th><th class="text-end">الرصيد</th><th>الصلاحية</th><th>الحالة</th><th></th></tr></thead>
            <tbody>
            @forelse ($list as $c)
                <tr>
                    <td class="whitespace-nowrap"><a href="{{ route('gift-cards.show', $c) }}" class="font-medium tabular-nums hover:underline" dir="ltr">{{ $c->displayCode() }}</a>@if ($c->batch)<div class="text-xs text-slate-500" dir="ltr">{{ $c->batch }}</div>@endif</td>
                    <td class="whitespace-nowrap text-sm">{{ GiftCard::TYPES[$c->type] }}</td>
                    <td class="text-sm">{{ $c->party?->name ?? $c->recipient_name ?? '—' }}@if ($c->recipient_phone)<div class="text-xs text-slate-500" dir="ltr">{{ $c->recipient_phone }}</div>@endif</td>
                    <td class="whitespace-nowrap text-sm text-slate-500 tabular-nums">{{ $c->created_at->timezone(config('app.display_timezone'))->format('Y-m-d') }}<div class="text-xs">{{ collect([$c->branch?->code ?? 'كل الفروع', $c->user?->name])->filter()->implode(' · ') }}</div></td>
                    <td class="text-end tabular-nums text-slate-500">{{ $f($c->initial_amount) }}</td>
                    <td class="text-end font-bold tabular-nums">{{ $f($c->balance) }}</td>
                    <td class="whitespace-nowrap text-sm tabular-nums">@if ($c->expires_on)<span @class(['text-rose-600' => $c->status === 'active' && $c->expires_on->lte(now()->addDays(30))])>{{ $c->expires_on->format('Y-m-d') }}</span>@else<span class="text-slate-400">بدون</span>@endif</td>
                    <td><span class="{{ GiftCard::TONES[$c->status] }}">{{ GiftCard::STATUSES[$c->status] }}</span></td>
                    <td class="whitespace-nowrap text-sm"><a href="{{ route('gift-cards.print', $c) }}" target="_blank" class="hover:underline">طباعة</a></td>
                </tr>
            @empty
                <tr><td colspan="9" class="py-10 text-center text-slate-500">لا توجد بطاقات{{ request('q') ? ' تطابق البحث' : '' }}.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $list->links() }}</div>
    </div>

    <x-form-dialog id="dlg-sell" label="بطاقة هدية" :action="route('gift-cards.store')" wide>
        <div class="sm:col-span-2"><label class="label">القيمة</label>
            <div class="flex flex-wrap gap-2">
                @foreach ([50, 100, 200, 300, 500, 1000] as $v)<button type="button" class="btn btn-ghost tabular-nums" onclick="this.closest('form').amount.value={{ $v }}">{{ $v }}</button>@endforeach
                <input name="amount" type="number" step="0.01" min="1" max="{{ \App\Services\GiftCardService::MAX_AMOUNT }}" class="input !w-36 text-lg" required dir="ltr" value="{{ old('amount') }}" aria-label="القيمة">
            </div></div>
        <div><label class="label" for="sl-qty">عدد البطاقات</label><input id="sl-qty" name="quantity" type="number" min="1" max="100" value="{{ old('quantity', 1) }}" class="input" dir="ltr"><div class="mt-1 text-xs text-slate-500">أكثر من بطاقة = إصدار واحد يُطبع مع بعض (هدايا موظفين، شركات).</div></div>
        <div><label class="label" for="sl-exp">صالحة حتى</label><input id="sl-exp" name="expires_on" type="date" class="input" min="{{ now()->addDay()->toDateString() }}" value="{{ old('expires_on') }}"><div class="mt-1 text-xs text-slate-500">{{ $settings['validity_months'] ? 'فارغ = '.$settings['validity_months'].' شهر من اليوم' : 'فارغ = بدون انتهاء' }}</div></div>
        @include('gift-cards.holder', ['px' => 'sl'])
        @include('partials.pay-fields', ['prefix' => 'sl'])
        <p class="text-xs text-slate-500 sm:col-span-2">يدخل المبلغ الصندوق كالتزام (2109) بدون فاتورة ضريبية — البطاقة قسيمة متعددة الأغراض، والضريبة تُحسب على فاتورة المشتريات عند استخدامها.</p>
    </x-form-dialog>

    @can('price-override')
        <x-form-dialog id="dlg-promo" label="قسائم ترويجية" :action="route('gift-cards.promo')" wide>
            <div><label class="label" for="pr-amount">قيمة القسيمة</label><input id="pr-amount" name="amount" type="number" step="0.01" min="1" class="input text-lg" required dir="ltr"></div>
            <div><label class="label" for="pr-qty">العدد</label><input id="pr-qty" name="quantity" type="number" min="1" max="500" value="1" class="input" dir="ltr"></div>
            <div><label class="label" for="pr-branch">الفرع</label><select id="pr-branch" name="branch_id" class="input"><option value="">كل الفروع (المنشأة)</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->code }} · {{ $b->name }}</option>@endforeach</select></div>
            <div><label class="label" for="pr-exp">صالحة حتى</label><input id="pr-exp" name="expires_on" type="date" class="input" min="{{ now()->addDay()->toDateString() }}"></div>
            <div class="sm:col-span-2"><label class="label" for="pr-note">سبب الإصدار</label><input id="pr-note" name="note" class="input" required maxlength="255" placeholder="مثال: حملة اليوم الوطني، تعويض عميل عن تأخير طلب"></div>
            @include('gift-cards.holder', ['px' => 'pr'])
            <p class="text-xs text-slate-500 sm:col-span-2">بدون قبض: تُقيَّد مصروف قسائم ترويجية (5224) مقابل الالتزام. القسيمة اللي تنتهي بدون استخدام تعكس المصروف، وما يُرد رصيدها نقداً.</p>
        </x-form-dialog>
    @endcan

    @can('settings')
        <dialog id="dlg-gc-settings" class="m-auto w-full max-w-md rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
            <form method="POST" action="{{ route('gift-cards.settings') }}" class="space-y-4 p-6">@csrf @method('PUT')
                <h3 class="text-lg font-bold">إعدادات بطاقات الهدايا</h3>
                <div><label class="label" for="st-months">مدة الصلاحية الافتراضية (شهر)</label><input id="st-months" name="validity_months" type="number" min="0" max="120" value="{{ $settings['validity_months'] }}" class="input" dir="ltr"><div class="mt-1 text-xs text-slate-500">0 = بدون انتهاء. الرصيد المنتهي يتحول لإيراد (4221) تلقائياً كل ليلة.</div></div>
                <label class="flex items-start gap-2 text-sm"><input type="hidden" name="require_pin" value="0"><input type="checkbox" name="require_pin" value="1" @checked($settings['require_pin']) class="mt-1"> رمز سري من 4 أرقام لكل بطاقة جديدة (يُطلب عند الاستخدام، ويُطبع تحت طبقة الخدش أو يُرسل للحامل)</label>
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">إلغاء</button><button class="btn btn-primary">حفظ</button></div>
            </form>
        </dialog>
    @endcan

    @if (session('print_url'))<script>addEventListener('DOMContentLoaded', () => window.open(@js(session('print_url')), '_blank'))</script>@endif
    @if ($errors->any() && old('amount'))<script>addEventListener('DOMContentLoaded', () => document.getElementById(@js(old('note') !== null ? 'dlg-promo' : 'dlg-sell')).showModal())</script>@endif
</x-layouts.app>
