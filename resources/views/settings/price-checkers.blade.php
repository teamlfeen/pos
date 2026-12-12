{{-- معاينة الأسعار للعملاء (TAS-2902): أجهزة الفروع وحالتها، ورمز الربط، وشاشة الترحيب --}}
<x-layouts.app :title="__('معاينة الأسعار للعملاء')" :subtitle="__('أجهزة لوحية أو شاشات بقارئ باركود في المعرض أو السوبرماركت: يمسح العميل المنتج فيرى سعره بعد الضريبة والعرض الساري وتوفره في الفرع.')">
    <x-slot:actions><button type="button" class="btn btn-primary" onclick="openForm('dlg-pc')" @disabled($branches->isEmpty())>+ {{ __('جهاز') }}</button></x-slot:actions>

    @if ($pairing && $pairing->pairOpen())
        {{-- رمز الربط: يكتبه الجهاز في صفحة الربط، أو يمسح رمز QR --}}
        <section class="card mb-6 flex flex-wrap items-center gap-6" data-pc-pairing data-status-url="{{ route('price-checkers.status', $pairing) }}">
            <img src="{{ \App\Http\Controllers\PriceCheckerController::qr($pairing) }}" alt="{{ __('رمز QR لربط الجهاز') }}" class="size-40 rounded-xl bg-white p-2">
            <div class="min-w-0 flex-1 basis-64">
                <h2 class="font-bold">{{ __('اربط «:name»', ['name' => $pairing->name]) }}</h2>
                <ol class="mt-2 list-decimal space-y-1 ps-5 text-sm text-slate-600 dark:text-slate-300">
                    <li>{!! __('افتح على الجهاز الرابط :url', ['url' => '<bdi dir="ltr" class="font-mono">'.e(route('pc.pair.form')).'</bdi>']) !!}</li>
                    <li>{{ __('اكتب رمز الربط، أو امسح رمز QR بكاميرا الجهاز.') }}</li>
                </ol>
                <div class="mt-3 font-mono text-5xl font-black tracking-[0.3em] tabular-nums" dir="ltr" data-pc-code>{{ $pairing->pair_code }}</div>
                <p class="mt-1 text-xs text-slate-500" aria-live="polite" data-pc-wait>{{ __('صالح :n دقيقة. تتحدث الصفحة وحدها بعد الربط.', ['n' => \App\Models\PriceChecker::TTL_MINUTES]) }}</p>
            </div>
        </section>
        <script>
            (() => {
                const box = document.querySelector('[data-pc-pairing]');
                const t = setInterval(async () => {
                    const r = await fetch(box.dataset.statusUrl, {headers: {Accept: 'application/json'}}).then((x) => x.json()).catch(() => null);
                    if (r && (r.paired || !r.open)) { clearInterval(t); location.reload(); }
                }, 3000);
            })();
        </script>
    @endif

    <section class="card overflow-x-auto p-0" data-pc-devices>
        <table class="table">
            <thead><tr><th>{{ __('الجهاز') }}</th><th class="max-sm:hidden">{{ __('الفرع') }}</th><th class="max-sm:hidden">{{ __('الحالة') }}</th><th class="max-md:hidden">{{ __('آخر اتصال') }}</th><th class="max-md:hidden">{{ __('عمليات المسح') }}</th><th></th></tr></thead>
            <tbody>
            @forelse ($devices as $d)
                <tr data-pc-device="{{ $d->public_id }}">
                    @php($pcState = ! $d->isPaired() ? ['badge-warn', $d->pairOpen() ? __('بانتظار الربط') : __('غير مربوط')] : ($d->isOnline() ? ['badge-good', __('متصل')] : ['', __('غير متصل')]))
                    <td class="font-semibold">{{ $d->name }}@if ($d->user_agent)<div class="max-w-56 truncate text-xs font-normal text-slate-500 max-sm:max-w-40" dir="ltr" title="{{ $d->user_agent }}">{{ $d->user_agent }}</div>@endif<div class="text-xs font-normal text-slate-500 sm:hidden">{{ $d->branch?->name }}</div><span class="badge {{ $pcState[0] }} mt-1 sm:hidden">{{ $pcState[1] }}</span></td>
                    <td class="max-sm:hidden">{{ $d->branch?->name }}</td>
                    <td class="max-sm:hidden"><span class="badge {{ $pcState[0] }}">{{ $pcState[1] }}</span></td>
                    <td class="text-sm tabular-nums text-slate-500 max-md:hidden"><bdi dir="ltr">{{ $d->last_seen_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? '—' }}</bdi></td>
                    <td class="tabular-nums max-md:hidden">{{ number_format($d->scans) }}</td>
                    <td class="text-end sm:whitespace-nowrap">
                        <form method="POST" action="{{ route('price-checkers.reissue', $d) }}" class="block whitespace-nowrap sm:inline">@csrf<button class="text-sm underline">{{ $d->isPaired() ? __('إعادة الربط') : __('رمز ربط') }}</button></form>
                        <form method="POST" action="{{ route('price-checkers.destroy', $d) }}" class="mt-1 block sm:ms-3 sm:mt-0 sm:inline" onsubmit="return confirm(@js(__('حذف الجهاز وفك ربطه؟ تتوقف شاشته فورًا.')))">@csrf @method('DELETE')<button class="text-sm text-rose-600 underline">{{ __('حذف') }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا أجهزة بعد. أضف جهازًا واربطه برمز من 6 أرقام.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </section>

    <section class="card mt-6" data-pc-settings>
        <div class="mb-3 flex items-center justify-between gap-2">
            <h2 class="font-bold">{{ __('شاشة الترحيب') }}</h2>
            <button type="button" class="btn btn-ghost !py-1 text-sm" onclick='openForm("dlg-pc-settings", {{ json_encode(["message_ar" => $settings["message_ar"], "message_en" => $settings["message_en"], "offers" => $settings["offers"] ? 1 : 0, "seconds" => $settings["seconds"]], JSON_HEX_APOS | JSON_UNESCAPED_UNICODE) }}, "{{ route('price-checkers.settings') }}")'>{{ __('تعديل') }}</button>
        </div>
        <dl class="grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
            <div><dt class="text-xs text-slate-500">{{ __('الرسالة بالعربية') }}</dt><dd>{{ $settings['message_ar'] }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('الرسالة بالإنجليزية') }}</dt><dd dir="ltr" class="text-start">{{ $settings['message_en'] }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('عروض الأسبوع') }}</dt><dd>{{ $settings['offers'] ? __('تظهر العروض الجارية في الفرع') : __('مخفية') }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('مدة عرض السعر') }}</dt><dd>{{ __(':n ثوانٍ ثم العودة للترحيب', ['n' => $settings['seconds']]) }}</dd></div>
        </dl>
        <p class="mt-3 text-xs text-slate-500">{{ __('الشعار واسم المتجر من هوية الفرع أو المنشأة، والشاشة تتبع الوضع الفاتح أو الداكن للجهاز، والعميل يبدّل اللغة من زرها.') }}</p>
    </section>

    <x-form-dialog id="dlg-pc" :label="__('جهاز معاينة الأسعار')" :action="route('price-checkers.store')" :hint="__('بعد الحفظ يظهر رمز ربط من 6 أرقام ورمز QR صالحان 15 دقيقة.')">
        <div><label class="label" for="pc-name">{{ __('اسم الجهاز') }}</label><input id="pc-name" name="name" class="input" required maxlength="80" placeholder="{{ __('مثل: ممر الألبان') }}"></div>
        <div><label class="label" for="pc-branch">{{ __('الفرع') }}</label><select id="pc-branch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    </x-form-dialog>

    <x-form-dialog id="dlg-pc-settings" :label="__('شاشة الترحيب')" :action="route('price-checkers.settings')">
        <div class="sm:col-span-2"><label class="label" for="pc-msg-ar">{{ __('الرسالة بالعربية') }}</label><input id="pc-msg-ar" name="message_ar" class="input" maxlength="120" placeholder="{{ \App\Services\PriceCheckers::DEFAULTS['message_ar'] }}"></div>
        <div class="sm:col-span-2"><label class="label" for="pc-msg-en">{{ __('الرسالة بالإنجليزية') }}</label><input id="pc-msg-en" name="message_en" class="input" dir="ltr" maxlength="120" placeholder="{{ \App\Services\PriceCheckers::DEFAULTS['message_en'] }}"></div>
        <div><label class="label" for="pc-seconds">{{ __('مدة عرض السعر (ثوانٍ)') }}</label><input id="pc-seconds" name="seconds" type="number" class="input" min="4" max="30" required inputmode="numeric"></div>
        <label class="fd-check self-end"><input type="hidden" name="offers" value="0"><input type="checkbox" name="offers" value="1"><span>{{ __('إظهار عروض الأسبوع الجارية') }}</span></label>
    </x-form-dialog>
</x-layouts.app>
