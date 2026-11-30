<x-layouts.admin title="الرسائل النصية" subtitle="مزوّد الرسائل لرمز التحقق عند دخول عملاء المتاجر الإلكترونية. بلا مزوّد يُتم العملاء الطلب كضيوف ويختفي زر الدخول.">
    @php $on = $active['driver'] !== 'log'; @endphp
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.sms.update') }}" class="card space-y-4 lg:col-span-2">
            @csrf @method('PUT')
            <h2 class="font-bold">المزوّد</h2>
            <div>
                <label class="label" for="sms-driver">المزوّد</label>
                <select id="sms-driver" name="driver" class="input" onchange="document.getElementById('sms-url').closest('div').classList.toggle('hidden', this.value !== 'madar')">
                    <option value="">موقوف (بلا رسائل)</option>
                    @foreach (\App\Support\Sms::DRIVERS as $k => $name)
                        <option value="{{ $k }}" @selected(old('driver', $saved['driver'] ?? '') === $k)>{{ $name }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">المدار التقنية هي المزوّد المستخدم في إقامتك (app.mobile.net.sa).</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="sms-key">مفتاح الربط (API Key)</label>
                    <input id="sms-key" name="key" type="password" class="input font-mono" dir="ltr" autocomplete="new-password" placeholder="{{ $hasKey ? '•••••••• محفوظ — اتركه فارغًا لإبقائه' : '' }}">
                </div>
                <div>
                    <label class="label" for="sms-sender">اسم المرسل</label>
                    <input id="sms-sender" name="sender" class="input" dir="ltr" maxlength="20" value="{{ old('sender', $saved['sender'] ?? '') }}" placeholder="LFEEN">
                    <p class="mt-1 text-xs text-slate-500">كما اعتمدته شركة الرسائل بالضبط.</p>
                </div>
            </div>
            <div class="{{ old('driver', $saved['driver'] ?? '') === 'madar' ? '' : 'hidden' }}">
                <label class="label" for="sms-url">رابط الإرسال <span class="font-normal text-slate-400">(اختياري)</span></label>
                <input id="sms-url" name="url" class="input font-mono" dir="ltr" value="{{ old('url', $saved['url'] ?? '') }}" placeholder="{{ \App\Support\Sms::MADAR_URL }}">
            </div>
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><button class="btn btn-primary">حفظ</button></div>
        </form>

        <div class="space-y-5">
            <div class="card">
                <h2 class="font-bold">الحالة</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">الإرسال</dt><dd><span class="badge {{ $on ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'badge-warn' }}">{{ $on ? 'يعمل' : 'موقوف' }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">المزوّد</dt><dd>{{ $on ? \App\Support\Sms::DRIVERS[$active['driver']] : '—' }}@if ($on && $active['source'] === 'env') <span class="text-xs text-slate-400">(من ملف البيئة)</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">اسم المرسل</dt><dd dir="ltr">{{ $on ? $active['sender'] : '—' }}</dd></div>
                    @if ($balance !== null)<div class="flex justify-between gap-3"><dt class="text-slate-500">الرصيد</dt><dd class="font-bold tabular-nums">{{ number_format($balance) }} رسالة</dd></div>@endif
                </dl>
            </div>
            <form method="POST" action="{{ route('admin.sms.test') }}" class="card space-y-3">
                @csrf
                <h2 class="font-bold">رسالة تجريبية</h2>
                <div>
                    <label class="label" for="sms-test">الجوال</label>
                    <input id="sms-test" name="phone" class="input" dir="ltr" inputmode="numeric" maxlength="10" placeholder="05xxxxxxxx" value="{{ old('phone') }}" required>
                </div>
                <button class="btn btn-ghost w-full" @disabled(! $on)>إرسال</button>
            </form>
        </div>
    </div>
</x-layouts.admin>
