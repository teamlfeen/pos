<x-layouts.admin title="المدفوعات الإلكترونية" subtitle="كل محاولات الدفع عبر HyperPay: من المالك ومن التجديد التلقائي.">
    @php $fmt = fn ($d) => $d?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'); @endphp
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="card">
            <p class="text-sm text-slate-500">الربط بـ HyperPay</p>
            <p class="mt-1 text-lg font-bold">{{ ['live' => 'الإنتاج', 'test' => 'بيئة الاختبار', 'simulator' => 'المحاكي المحلي'][$gateway['mode']] ?? $gateway['mode'] }}</p>
            <p class="mt-1 text-xs text-slate-500">
                {{ $gateway['enabled'] ? 'مفعّل: '.collect($gateway['methods'])->map(fn ($m) => \App\Models\OnlinePayment::METHODS[$m])->join('، ') : 'غير مفعّل (المفاتيح ناقصة)' }}
                <br>الإشعارات (<bdi dir="ltr">webhook</bdi>): {{ $gateway['webhook'] ? 'مضبوطة' : 'غير مضبوطة' }}
            </p>
        </div>
        <div class="card"><p class="text-sm text-slate-500">المحصّل هذا الشهر</p><p class="mt-1 text-2xl font-extrabold"><bdi>{{ number_format($month['paid'], 2) }}</bdi> <x-sar /></p></div>
        <div class="card"><p class="text-sm text-slate-500">عمليات ناجحة هذا الشهر</p><p class="mt-1 text-2xl font-extrabold">{{ $month['count'] }}</p></div>
        <div class="card"><p class="text-sm text-slate-500">مرفوضة هذا الشهر</p><p class="mt-1 text-2xl font-extrabold">{{ $month['failed'] }}</p></div>
    </div>

    <form method="GET" class="mt-4 flex flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1 basis-60"><label class="label">بحث</label><input name="q" value="{{ $q }}" class="input" placeholder="المتجر أو المرجع"></div>
        <div><label class="label">الحالة</label><select name="status" class="input"><option value="">الكل</option>@foreach (\App\Models\OnlinePayment::STATUSES as $k => [$l])<option value="{{ $k }}" @selected($status === $k)>{{ $l }}</option>@endforeach</select></div>
        <div><label class="label">المصدر</label><select name="source" class="input"><option value="">الكل</option><option value="renewal" @selected(request('source') === 'renewal')>التجديد التلقائي</option></select></div>
        <button class="btn btn-primary">عرض</button>
    </form>

    <section class="card mt-4 overflow-x-auto p-0">
        <table class="table">
            <thead><tr><th>التاريخ</th><th>المتجر</th><th>البند</th><th>المبلغ</th><th>الوسيلة</th><th>الحالة</th><th>رمز النتيجة</th><th>المرجع</th></tr></thead>
            <tbody>
            @forelse ($payments as $o)
                <tr class="whitespace-nowrap">
                    <td><bdi>{{ $fmt($o->created_at) }}</bdi></td>
                    <td><a class="hover:underline" href="{{ route('admin.stores.show', $o->establishment_id) }}">{{ $o->establishment?->name }}</a></td>
                    <td>{{ $o->label() }}@if ($o->recurring) <span class="badge">تلقائي</span>@endif</td>
                    <td><bdi>{{ number_format($o->amount, 2) }}</bdi> <x-sar /></td>
                    <td>{{ $o->methodLabel() }}@if ($o->last4) <bdi dir="ltr">•••• {{ $o->last4 }}</bdi>@endif</td>
                    <td><span class="badge {{ $o->statusBadge() }}">{{ $o->statusLabel() }}</span></td>
                    <td dir="ltr" class="text-end font-mono text-xs" title="{{ $o->result_message }}">{{ $o->result_code ?? '—' }}</td>
                    <td dir="ltr" class="text-end font-mono text-xs">{{ $o->merchant_reference }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="py-8 text-center text-slate-500">لا توجد مدفوعات.</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>
    <div class="mt-4">{{ $payments->links() }}</div>
</x-layouts.admin>
