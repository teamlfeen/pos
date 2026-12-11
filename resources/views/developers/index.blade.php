{{-- الواجهة البرمجية العامة (TAS-3371): مفاتيح المنشأة بنطاقاتها وحدودها، والمفتاح يُعرض مرة واحدة بعد إنشائه أو تدويره --}}
<x-layouts.app :title="__('الواجهة البرمجية')">
    <x-slot:actions>
        <button type="button" class="btn btn-primary" onclick='openForm("dlg-key", {rate_limit: 120, scopes: ["products:read"]})'>+ {{ __('مفتاح') }}</button>
    </x-slot:actions>
    @include('developers._nav')

    @if (session('api_key'))
        <div class="card mb-4 space-y-1 text-sm">
            <div class="font-bold">{{ __('المفتاح «:name»', ['name' => session('api_key')['name']]) }}</div>
            <div class="text-slate-500">{{ __('انسخه الآن واحفظه في النظام المربوط، فلن يظهر مرة أخرى. لا تضعه في تطبيق جوال أو صفحة ويب يراها الزوار.') }}</div>
            <code class="block select-all break-all rounded-lg border border-slate-200 p-2 dark:border-slate-700" dir="ltr" data-api-key>{{ session('api_key')['value'] }}</code>
        </div>
    @endif

    <div class="card !p-0">
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>{{ __('المفتاح') }}</th><th>{{ __('نطاقات الوصول') }}</th><th>{{ __('الحد') }}</th><th>{{ __('آخر استعمال') }}</th><th>{{ __('آخر 24 ساعة') }}</th><th></th></tr></thead>
                <tbody>
                    @forelse ($keys as $k)
                        @php $st = $stats[$k->id] ?? null; $status = $k->status(); @endphp
                        <tr @class(['opacity-60' => in_array($status, ['revoked', 'expired'], true)])>
                            <td class="min-w-48"><div class="font-semibold">{{ $k->name }} @if ($k->mode === 'test')<span class="badge">{{ __('تجربة') }}</span>@endif
                                    @if ($status === 'revoked')<span class="badge">{{ __('ملغى') }}</span>@elseif ($status === 'expired')<span class="badge">{{ __('منتهٍ') }}</span>@elseif ($status === 'expiring')<span class="badge">{{ __('ينتهي :t', ['t' => $k->expires_at->diffForHumans()]) }}</span>@endif</div>
                                <div class="text-xs text-slate-500"><span dir="ltr">{{ $k->key_hint }}</span> · {{ __('أنشأه :name :t', ['name' => $k->creator?->name ?? '—', 't' => $k->created_at->diffForHumans()]) }}</div>
                                @if ($k->allowed_ips)<div class="text-xs text-slate-500">{{ __('من :ips فقط', ['ips' => implode('، ', $k->allowed_ips)]) }}</div>@endif</td>
                            <td class="min-w-40 text-xs">@foreach ($k->scopes ?? [] as $s)<span class="badge mb-1" dir="ltr">{{ $s }}</span> @endforeach</td>
                            <td class="whitespace-nowrap tabular-nums">{{ __(':n/دقيقة', ['n' => $k->rate_limit]) }}</td>
                            <td class="whitespace-nowrap text-sm">{{ $k->last_used_at?->diffForHumans() ?? __('لم يُستعمل') }}@if ($k->last_used_ip)<div class="text-xs text-slate-500" dir="ltr">{{ $k->last_used_ip }}</div>@endif</td>
                            <td class="whitespace-nowrap tabular-nums">@if ($st)<a class="underline" href="{{ route('developers.requests', ['key' => $k->public_id]) }}">{{ (int) $st->total }}</a>@if ($st->failed) · <a class="underline" href="{{ route('developers.requests', ['key' => $k->public_id, 'status' => 'client']) }}">{{ __(':n خطأ', ['n' => (int) $st->failed]) }}</a>@endif @else 0 @endif</td>
                            <td class="whitespace-nowrap text-end">
                                @if ($k->isActive())
                                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-key", {{ json_encode(["name" => $k->name, "scopes" => $k->scopes, "rate_limit" => $k->rate_limit, "allowed_ips" => implode("\n", $k->allowed_ips ?? []), "expires_at" => $k->expires_at?->toDateString()]) }}, @json(route("developers.keys.update", $k)))'>{{ __('تعديل') }}</button>
                                    <button type="button" class="btn btn-ghost !py-1.5" onclick='openForm("dlg-rotate", {grace: 24}, @json(route("developers.keys.rotate", $k)), "POST")'>{{ __('تدوير') }}</button>
                                    <form method="POST" action="{{ route('developers.keys.revoke', $k) }}" class="inline" onsubmit="return confirm(@js(__('إلغاء المفتاح يوقف كل نظام يستعمله فورًا. متابعة؟')))">@csrf<button class="btn btn-ghost !py-1.5 !text-rose-600">{{ __('إلغاء') }}</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-sm text-slate-500">{{ __('لا مفاتيح بعد. أنشئ مفتاحًا لكل نظام تربطه (متجر، أو محاسبة، أو تطبيق توصيل)، بالنطاقات التي يحتاجها فقط.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4 space-y-2 text-sm" data-sandbox>
        <div class="font-bold">{{ __('بيئة التجربة') }}</div>
        @if ($sandbox)
            <p class="text-slate-500">{{ __('منشأة تجريبية مستقلة ببيانات جاهزة، ومفاتيح التجربة lf_test_ تعمل عليها وحدها. لا يخرج منها شيء إلى شخص حقيقي: لا رسائل ولا بريد، والدفع فيها محاكاة.') }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach ([['products', 'منتج'], ['customers', 'عميل'], ['invoices', 'فاتورة'], ['shipment_types', 'نوع شحن'], ['dining_tables', 'طاولة']] as [$k, $label])
                    @if ($summary[$k])<span class="badge">{{ $summary[$k] }} {{ __($label) }}</span>@endif
                @endforeach
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-ghost" onclick='openForm("dlg-key", {rate_limit: 600, mode: "test", scopes: ["products:read"]})'>+ {{ __('مفتاح تجربة') }}</button>
                <form method="POST" action="{{ route('developers.sandbox.store') }}" class="inline-flex gap-2" onsubmit="return confirm(@js(__('تُحذف بيانات التجربة الحالية ومفاتيحها وتُنشأ بيئة جديدة. متابعة؟')))">@csrf
                    <label class="sr-only" for="sb-kind2">{{ __('نوع البيئة') }}</label>
                    <select id="sb-kind2" name="kind" class="input !w-auto" required>@foreach ($kinds as $k => [$label])<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select>
                    <button class="btn btn-ghost">{{ __('إعادة الضبط') }}</button></form>
                <form method="POST" action="{{ route('developers.sandbox.destroy') }}" class="inline" onsubmit="return confirm(@js(__('تُحذف بيئة التجربة بكل بياناتها ومفاتيحها. متابعة؟')))">@csrf @method('DELETE')<button class="btn btn-ghost !text-rose-600">{{ __('حذف البيئة') }}</button></form>
            </div>
        @else
            <p class="text-slate-500">{{ __('جرّب الربط قبل أن يمس بياناتك: تُنشأ منشأة تجريبية ببيانات جاهزة (أصناف بأرصدة، وعملاء، ومبيعات)، ومفاتيح lf_test_ تعمل عليها وحدها.') }}</p>
            <form method="POST" action="{{ route('developers.sandbox.store') }}" class="flex flex-wrap items-end gap-2">@csrf
                <div><label class="label" for="sb-kind">{{ __('نوع البيئة') }}</label>
                    <select id="sb-kind" name="kind" class="input" required>@foreach ($kinds as $k => [$label])<option value="{{ $k }}">{{ __($label) }}</option>@endforeach</select></div>
                <button class="btn btn-primary">{{ __('إنشاء بيئة التجربة') }}</button>
            </form>
        @endif
        <p class="text-xs text-slate-500">{{ __('الدليل والمرجع وتجربة الطلبات في بوابة المطورين:') }} <a class="underline" href="{{ route('developer-portal') }}" target="_blank" dir="ltr">{{ route('developer-portal') }}</a></p>
    </div>

    <div class="card mt-4 space-y-2 text-sm">
        <div class="font-bold">{{ __('البدء') }}</div>
        <p class="text-slate-500">{{ __('أرسل المفتاح في كل طلب بالترويسة Authorization، وأرسل Idempotency-Key فريدًا مع كل عملية إنشاء. جرّب الربط أولًا بهذا الطلب:') }}</p>
        <code class="block overflow-x-auto whitespace-pre rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700" dir="ltr">curl {{ $base }}/me \
  -H "Authorization: Bearer lf_live_…"</code>
        <p class="text-xs text-slate-500">{{ __('للأخطاء شكل واحد، والقوائم مرقّمة بالمؤشر، ومعرّف كل طلب في الترويسة X-Request-Id تجده في «سجل الطلبات».') }}</p>
        <code class="block overflow-x-auto whitespace-pre rounded-lg border border-slate-200 p-2 text-xs dark:border-slate-700" dir="ltr">{"error": {"type", "code", "message", "param", "request_id"}}
GET /products?limit=50&amp;starting_after=&lt;id&gt;  →  {"data", "has_more", "next_cursor"}</code>
    </div>

    <x-form-dialog id="dlg-key" :label="__('مفتاح')" :action="route('developers.keys.store')">
        <div class="sm:col-span-2"><label class="label" for="ak-name">{{ __('الاسم') }}</label>
            <input id="ak-name" name="name" class="input" required maxlength="100" placeholder="{{ __('مثل: نظام المحاسبة') }}"></div>
        <fieldset class="grid gap-2 sm:col-span-2 sm:grid-cols-2"><legend class="label">{{ __('نطاقات الوصول') }}</legend>
            @foreach ($scopes as $s => [$label, $desc])
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="scopes[]" value="{{ $s }}" class="mt-1">
                    <span><span class="font-semibold">{{ __($label) }}</span> <span class="text-xs text-slate-500" dir="ltr">{{ $s }}</span><span class="block text-xs text-slate-500">{{ __($desc) }}</span></span></label>
            @endforeach
        </fieldset>
        @if ($sandbox)
        <div class="sm:col-span-2"><label class="label" for="ak-mode">{{ __('البيئة') }}</label>
            <select id="ak-mode" name="mode" class="input"><option value="live">{{ __('الإنتاج: بيانات المنشأة (lf_live_)') }}</option><option value="test">{{ __('التجربة: منشأة التجربة (lf_test_)') }}</option></select></div>
        @endif
        <div><label class="label" for="ak-limit">{{ __('حد الطلبات') }}</label>
            <select id="ak-limit" name="rate_limit" class="input" required>@foreach (\App\Models\ApiKey::LIMITS as $n)<option value="{{ $n }}">{{ __(':n/دقيقة', ['n' => $n]) }}</option>@endforeach</select></div>
        <div><label class="label" for="ak-exp">{{ __('ينتهي في') }}</label>
            <input id="ak-exp" name="expires_at" type="date" class="input" min="{{ now()->addDay()->toDateString() }}"></div>
        <div class="sm:col-span-2"><label class="label" for="ak-ips">{{ __('عناوين IP المسموحة') }}</label>
            <textarea id="ak-ips" name="allowed_ips" class="input" rows="2" dir="ltr" placeholder="203.0.113.10&#10;198.51.100.0/24"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('عنوان أو نطاق في كل سطر. اتركه فارغًا لقبول الطلبات من أي عنوان.') }}</p></div>
    </x-form-dialog>

    @if ($first = $keys->first(fn ($k) => $k->isActive()))
    <x-form-dialog id="dlg-rotate" :label="__('تدوير المفتاح')" :title="__('تدوير المفتاح')" :action="route('developers.keys.rotate', $first)">
        <p class="text-sm text-slate-500 sm:col-span-2">{{ __('يُنشأ مفتاح جديد بالنطاقات والحدود نفسها. ضع الجديد في النظام المربوط قبل أن يتوقف القديم.') }}</p>
        <div class="sm:col-span-2"><label class="label" for="ak-grace">{{ __('يتوقف المفتاح القديم') }}</label>
            <select id="ak-grace" name="grace" class="input" required>@foreach (\App\Models\ApiKey::GRACE as $h => $label)<option value="{{ $h }}">{{ __($label) }}</option>@endforeach</select></div>
    </x-form-dialog>
    @endif
</x-layouts.app>
