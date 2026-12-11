{{-- Webhooks الصادرة (TAS-3371، المرحلة 3): نقاط الاستقبال بأحداثها وسرّ توقيعها وحالة إرسالها --}}
<x-layouts.app :title="__('Webhooks')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-hook", {events: ["*"]})'>+ {{ __('نقطة استقبال') }}</button>
    </x-slot:actions>
    @include('developers._nav')

    @if (session('webhook_secret'))
        <div class="card mb-4 space-y-1 text-sm">
            <div class="font-bold">{{ __('سرّ التوقيع لـ :url', ['url' => session('webhook_secret')['url']]) }}</div>
            <div class="text-slate-500">{{ __('احفظه في الخادم المستقبِل، وتحقق به من الترويسة Lfeen-Signature في كل طلب قبل أن تعالجه.') }}</div>
            <code class="block select-all break-all rounded-lg border border-slate-200 p-2 dark:border-slate-700" dir="ltr" data-webhook-secret>{{ session('webhook_secret')['value'] }}</code>
        </div>
    @endif

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('رابط الاستقبال') }}</th><th>{{ __('الأحداث') }}</th><th>{{ __('آخر 24 ساعة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($hooks as $h)
                        @php $st = $stats[$h->id] ?? null; @endphp
                        <tr @class(['opacity-60' => ! $h->is_active])>
                            <td class="min-w-64"><div class="break-all font-semibold" dir="ltr">{{ $h->url }}</div>
                                <div class="text-xs text-slate-500">{{ $h->description ?: __('بلا وصف') }}
                                    @if (! $h->is_active)<span class="badge">{{ $h->disabled_reason === 'failing' ? __('موقوفة لتكرار الفشل') : __('موقوفة') }}</span>
                                    @elseif ($h->failing_since)<span class="badge">{{ __('تفشل منذ :t', ['t' => $h->failing_since->diffForHumans()]) }}</span>@endif</div></td>
                            <td class="min-w-40 text-xs">@if (in_array('*', $h->events ?? [], true))<span class="badge">{{ __('كل الأحداث') }}</span>@else @foreach ($h->events as $e)<span class="badge mb-1" dir="ltr">{{ $e }}</span> @endforeach @endif</td>
                            <td class="whitespace-nowrap tabular-nums">@if ($st)<a class="underline" href="{{ route('developers.deliveries', ['webhook' => $h->public_id]) }}">{{ (int) $st->total }}</a>@if ($st->failed) · <a class="underline" href="{{ route('developers.deliveries', ['webhook' => $h->public_id, 'status' => 'failed']) }}">{{ __(':n فشل', ['n' => (int) $st->failed]) }}</a>@endif @if ($st->pending) · {{ __(':n بانتظار الإعادة', ['n' => (int) $st->pending]) }}@endif @else 0 @endif</td>
                            <td class="whitespace-nowrap text-end">
                                <x-menu :label="__('إجراءات')">
                                    <button type="button" role="menuitem" class="menu-item" onclick='openForm("dlg-hook", {{ json_encode(["url" => $h->url, "description" => $h->description, "events" => $h->events]) }}, @json(route("developers.webhooks.update", $h)))'>{{ __('تعديل') }}</button>
                                    <form method="POST" action="{{ route('developers.webhooks.test', $h) }}">@csrf<button role="menuitem" class="menu-item w-full">{{ __('إرسال حدث تجريبي') }}</button></form>
                                    <form method="POST" action="{{ route('developers.webhooks.secret', $h) }}">@csrf<button role="menuitem" class="menu-item w-full">{{ __('إظهار سرّ التوقيع') }}</button></form>
                                    <form method="POST" action="{{ route('developers.webhooks.rotate', $h) }}" onsubmit="return confirm(@js(__('السرّ القديم يتوقف فورًا، فحدّث الخادم المستقبِل بالجديد. متابعة؟')))">@csrf<button role="menuitem" class="menu-item w-full">{{ __('تدوير السرّ') }}</button></form>
                                    <form method="POST" action="{{ route('developers.webhooks.toggle', $h) }}">@csrf<button role="menuitem" class="menu-item w-full">{{ $h->is_active ? __('إيقاف') : __('تفعيل') }}</button></form>
                                    <form method="POST" action="{{ route('developers.webhooks.destroy', $h) }}" onsubmit="return confirm(@js(__('حذف نقطة الاستقبال يحذف سجل إرسالها. متابعة؟')))">@csrf @method('DELETE')<button role="menuitem" class="menu-item w-full text-rose-600">{{ __('حذف') }}</button></form>
                                </x-menu>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="py-10 text-center text-sm text-slate-500">{{ __('لا نقاط استقبال بعد. أضف رابطًا في نظامك يستقبل الأحداث فور وقوعها، بدل أن يسأل الواجهة البرمجية كل دقيقة.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4 space-y-2 text-sm">
        <div class="font-bold">{{ __('التحقق من التوقيع') }}</div>
        <p class="text-slate-500">{{ __('كل حدث طلب POST بصيغة JSON، وفيه الترويسة Lfeen-Signature. احسب HMAC-SHA256 للنص «t.البدن» بسرّ النقطة وقارنه بقيمة v1، وارفض الطلب إن كان t أقدم من 5 دقائق. رد بـ 2xx خلال 10 ثوانٍ، وإلا تُعاد المحاولة حتى 8 مرات خلال نحو يوم، وتتوقف النقطة بعد فشل متواصل 3 أيام.') }}</p>
        <code class="block overflow-x-auto whitespace-pre rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700" dir="ltr">Lfeen-Signature: t=1765440000,v1=5257a869e7…
expected = hmac_sha256(secret, t + "." + raw_body)
{"id": "…", "object": "event", "type": "order.created", "created_at": "…", "data": {"object": {…}}}</code>
    </div>

    <x-form-dialog id="dlg-hook" :label="__('نقطة استقبال')" :action="route('developers.webhooks.store')">
        <div class="sm:col-span-2"><label class="label" for="wh-url">{{ __('رابط الاستقبال') }}</label>
            <input id="wh-url" name="url" type="url" class="input" required maxlength="500" dir="ltr" placeholder="https://example.com/lfeen/webhooks"></div>
        <div class="sm:col-span-2"><label class="label" for="wh-desc">{{ __('الوصف') }}</label>
            <input id="wh-desc" name="description" class="input" maxlength="150" placeholder="{{ __('مثل: مزامنة الطلبات مع نظام التوصيل') }}"></div>
        <fieldset class="space-y-2 sm:col-span-2"><legend class="label">{{ __('الأحداث') }}</legend>
            <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" name="events[]" value="*" data-wh-all data-on-open> {{ __('كل الأحداث، ومنها ما يُضاف لاحقًا') }}</label>
            <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2" data-wh-list>
                @foreach ($groups as $g => $gLabel)
                    <div class="space-y-1"><div class="text-xs font-bold text-slate-500">{{ __($gLabel) }}</div>
                        @foreach ($events as $e => [$label, $group])
                            @continue($group !== $g)
                            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="events[]" value="{{ $e }}" class="mt-1"><span>{{ __($label) }} <span class="text-xs text-slate-500" dir="ltr">{{ $e }}</span></span></label>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </fieldset>
    </x-form-dialog>
    <script>
        // «كل الأحداث» يعطّل اختيار الأحداث المفردة
        document.querySelector('[data-wh-all]').addEventListener('change', (e) => document.querySelectorAll('[data-wh-list] input').forEach((i) => { i.disabled = e.target.checked; if (e.target.checked) i.checked = false; }));
    </script>
</x-layouts.app>
