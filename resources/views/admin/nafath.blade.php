@php
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $modes = ['off' => __('موقوف: الاسم الرسمي يُكتب يدويًا'), 'live' => __('حقيقي (نفاذ)'), 'mock' => __('تجربة: نجاح تلقائي')];
    $probeStates = [
        'WAITING' => [__('بانتظار اختيار الرقم في التطبيق'), 'badge-warn'], 'COMPLETED' => [__('وافق صاحب الهوية'), 'badge-good'],
        'REJECTED' => [__('رفضه صاحب الهوية'), 'badge-bad'], 'EXPIRED' => [__('انتهت المهلة'), 'badge-bad'], 'UNKNOWN' => [__('تعذّر سؤال نفاذ عن الحالة'), 'badge-warn'],
    ];
    $callActions = ['request' => __('طلب تحقق'), 'status' => __('سؤال عن الحالة'), 'jwk' => __('مفاتيح التوقيع'), 'token' => __('توكن الدخول'), 'client' => __('فحص الاتصال'), 'cancel' => __('إلغاء طلب'), 'webhook' => __('رابط الإشعارات'), 'other' => __('أخرى')];
    $reqStates = ['pending' => [__('بانتظار نفاذ'), 'badge-warn'], 'completed' => [__('نجح'), 'badge-good'], 'rejected' => [__('رُفض'), 'badge-bad'], 'expired' => [__('انتهت المهلة'), 'badge'], 'failed' => [__('فشل'), 'badge-bad']];
@endphp
<x-layouts.admin title="نفاذ" subtitle="عند طلب توثيق المتجر يؤكد صاحب الهوية طلبه في تطبيق نفاذ، ويُثبَّت اسمه الرسمي على المنشأة. دون نفاذ يُكتب الاسم يدويًا وتراجعه المنصة.">
    <div class="grid gap-5 lg:grid-cols-3" data-nafath-mode="{{ $state['mode'] }}">
        <div class="space-y-5 lg:col-span-2">
            @include('admin.partials.integration-settings', [
                'action' => route('admin.nafath.update'), 'prefix' => 'nf', 'config' => 'nafath', 'modes' => $modes,
                'fields' => [
                    'base_url' => [__('رابط نفاذ'), false, 'https://nafath.api.elm.sa'], 'service' => [__('الخدمة'), false, 'RequestDigitalServicesEnrollment'],
                    'app_id' => ['App ID', false, ''], 'app_key' => ['App Key', true, ''],
                    'platform_ip' => [__('عنوان IP الخادم المسجّل لدى نفاذ'), false, '203.0.113.10'],
                    'proxy' => [__('خادم الخروج (وسيط لفين)'), true, ''],
                    'identity_url' => [__('رابط Lfeen Identity'), false, 'https://api.lfeen.com/api/lfeen-identity/v1'],
                    'identity_client_id' => ['Lfeen Identity Client ID', false, 'idc_live_…'], 'identity_client_secret' => ['Lfeen Identity Client Secret', true, ''],
                ],
                'notes' => [
                    __('الطريقة المعتمدة: موديول Lfeen Identity. متى أُدخل معرّف العميل وسره تمرّ كل طلبات نفاذ عبر لفين، فلا حاجة إلى مفاتيح نفاذ ولا إلى الوسيط. المعرّف والسر منفصلان عن بوابة الدفع، ولا يعيد الموديول الاسم بعد، فيكتبه التاجر وتطابقه المنصة مع الوثيقة.'),
                    __('نفاذ لا يقبل إلا عنوان خادم لفين المسجَّل في قائمته البيضاء، فتخرج كل الطلبات عبر وسيط على ذلك الخادم بصيغة http://user:pass@host:port. يمرّ الاتصال المشفّر إلى نفاذ كما هو، فلا يطّلع الوسيط على المفاتيح ولا على بيانات صاحب الهوية.'),
                    __('المفاتيح وعنوان IP الخادم من عِلم عند الاشتراك في نفاذ، ويُرسل العنوان في X-Forwarded-For بعد عنوان المستخدم.'),
                    __('لكل منشأة :n طلبات نفاذ في الساعة، لأن كل طلب يصل جوال صاحب الهوية.', ['n' => config('nafath.per_hour')]),
                ],
            ])

            <div class="card space-y-3" data-nafath-ping>
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-bold">{{ __('فحص الاتصال') }}</h2>
                    <form method="POST" action="{{ route('admin.nafath.ping') }}">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700" @disabled(! $state['enabled'])>{{ __('فحص الاتصال') }}</button></form>
                </div>
                <p class="text-xs leading-5 text-slate-500">{{ $state['via'] === 'lfeen' ? __('يطلب توكنًا جديدًا من موديول Lfeen Identity ثم بيانات العميل، دون إرسال إشعار إلى أي جوال.') : __('يطلب مفاتيح التوقيع من نفاذ عبر مسار الخروج نفسه، فيتأكد أن الطلبات تصل من العنوان المسجَّل دون إرسال إشعار إلى أي جوال.') }}</p>
            </div>

            @if ($state['via'] === 'lfeen')
                <div class="card space-y-3" data-nafath-webhook>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 class="font-bold">{{ __('رابط الإشعارات لدى لفين') }}</h2>
                        <form method="POST" action="{{ route('admin.nafath.webhook') }}">@csrf<button class="btn btn-ghost border border-slate-300 dark:border-slate-700">{{ ($state['saved']['identity_webhook_secret'] ?? false) ? __('إعادة التسجيل وإشعار تجريبي') : __('تسجيل الرابط') }}</button></form>
                    </div>
                    <p class="text-xs leading-5 text-slate-500">{{ __('يُسجَّل هذا الرابط لدى لفين، فتصل نتيجة كل تحقق فور انتهائه دون انتظار السؤال عن الحالة. يُحفظ السر مشفّرًا، وكل إشعار بلا توقيع صحيح يُرفض.') }}</p>
                    <p class="break-all font-mono text-xs" dir="ltr">{{ $lfeen_webhook }}</p>
                    <span class="badge {{ ($state['saved']['identity_webhook_secret'] ?? false) ? 'badge-good' : 'badge-warn' }}">{{ ($state['saved']['identity_webhook_secret'] ?? false) ? __('السر محفوظ') : __('لم يُسجَّل بعد') }}</span>
                </div>
            @endif

            <div class="card space-y-4" data-nafath-test>
                <h2 class="font-bold">{{ __('اختبار برقم هوية') }}</h2>
                <form method="POST" action="{{ route('admin.nafath.test') }}" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]">@csrf
                    <div class="min-w-0">
                        <label class="label" for="nf-t-id">{{ __('رقم الهوية') }}</label>
                        <input id="nf-t-id" name="id_number" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="12" value="{{ old('id_number') }}" placeholder="1000000000">
                        @error('id_number')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-ghost border border-slate-300 dark:border-slate-700" @disabled(! $state['enabled'])>{{ __('إرسال طلب') }}</button>
                </form>
                <p class="text-xs leading-5 text-slate-500">{{ __('استخدم رقم هويتك: يصل الطلب إلى تطبيق نفاذ على جوالك، ولا يُسجَّل على أي منشأة.') }}</p>
                @if ($probe)
                    @php [$label, $badge] = $probeStates[$probe['status']] ?? $probeStates['UNKNOWN']; @endphp
                    <div class="flex flex-wrap items-center gap-4 rounded-xl border border-slate-200 p-3 dark:border-slate-800" data-nafath-probe="{{ $probe['status'] }}">
                        <div class="flex size-16 shrink-0 items-center justify-center rounded-xl bg-slate-900 text-3xl font-bold tabular-nums text-white dark:bg-white dark:text-slate-900" aria-label="{{ __('الرقم في تطبيق نفاذ') }}">{{ $probe['random'] }}</div>
                        <div class="min-w-0 flex-1 basis-48 space-y-1 text-sm">
                            <p>{{ __('اختر هذا الرقم في تطبيق نفاذ.') }}@if ($probe['mock']) <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif</p>
                            <p><span class="badge {{ $badge }}">{{ $label }}</span></p>
                            <p class="truncate text-xs text-slate-500"><bdi dir="ltr">transId: <span class="select-all font-mono">{{ $probe['trans_id'] }}</span></bdi></p>
                        </div>
                        <form method="POST" action="{{ route('admin.nafath.test.status') }}" class="w-full sm:w-auto">@csrf<button class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('تحديث الحالة') }}</button></form>
                    </div>
                @elseif (! $state['enabled'])
                    <p class="text-xs text-slate-500">{{ __('يعمل الاختبار بعد اختيار الوضع وحفظ المفاتيح.') }}</p>
                @endif
            </div>
        </div>

        <div class="space-y-5 lg:col-start-3 lg:row-start-1">
            <div class="card" data-nafath-status>
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('نفاذ عند التوثيق') }}</dt><dd><span class="badge {{ $state['enabled'] ? 'badge-good' : 'badge-warn' }}" data-nafath-enabled="{{ $state['enabled'] ? 1 : 0 }}">{{ $state['enabled'] ? __('يعمل') : __('موقوف') }}</span>@if ($state['mode'] === 'mock') <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3" data-nafath-via="{{ $state['via'] }}"><dt class="text-slate-500">{{ __('مسار الخروج') }}</dt><dd class="text-end">
                        @if ($state['via'] === 'lfeen')
                            <span class="badge badge-good">{{ __('موديول Lfeen Identity') }}</span>
                        @elseif ($state['via'] === 'proxy')
                            <span class="badge badge-good">{{ __('عبر خادم لفين') }}</span> <bdi dir="ltr" class="block font-mono text-xs text-slate-500">{{ $state['proxy_host'] }}</bdi>
                        @else
                            <span class="badge {{ $state['mode'] === 'live' ? 'badge-bad' : 'badge-warn' }}">{{ __('مباشر من هذا الخادم') }}</span>
                            @if ($state['mode'] === 'live' && $state['require_proxy'])<span class="block text-xs text-slate-500">{{ __('الوضع الحقيقي موقوف حتى يُضبط خادم الخروج.') }}</span>@endif
                        @endif
                    </dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('طلبات التوثيق بنفاذ') }}</dt><dd class="font-bold tabular-nums">{{ $stats['total'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('الناجحة') }}</dt><dd class="font-bold tabular-nums">{{ $stats['completed'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المرفوضة والمنتهية') }}</dt><dd class="font-bold tabular-nums">{{ $stats['failed'] }}</dd></div>
                    @if ($stats['last'])<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر طلب') }}</dt><dd><bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($stats['last'])->timezone($tz)->format('Y-m-d H:i') }}</bdi></dd></div>@endif
                    @include('admin.partials.integration-check', ['check' => $state['check']])
                </dl>
            </div>
            <div class="card">
                <h2 class="font-bold">{{ __('رابط الاستدعاء (Callback)') }}</h2>
                <input class="input mt-2 font-mono text-xs" dir="ltr" readonly value="{{ $callback }}" onclick="this.select()">
                <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('يُسجَّل لدى نفاذ ليصل الرمز الموقّع ببيانات صاحب الهوية. يُقبل الرمز فقط إذا صحّ توقيعه وطابق الطلب ورقم الهوية.') }}</p>
            </div>
        </div>
    </div>

    <section class="card mt-5" data-nafath-recent>
        <h2 class="mb-3 font-bold">{{ __('آخر طلبات التوثيق بنفاذ') }}</h2>
        @if ($recent->isEmpty())
            <p class="text-sm text-slate-500">{{ __('لا توجد طلبات بعد. تظهر هنا عند طلب المتاجر التوثيق ونفاذ مفعّل.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-slate-500"><tr class="border-b border-slate-200 dark:border-slate-800"><th class="px-3 py-2 text-start font-medium">{{ __('المتجر') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الحالة') }}</th><th class="hidden px-3 py-2 text-start font-medium sm:table-cell">{{ __('الاسم من نفاذ') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الوقت') }}</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $r)
                            @php [$label, $badge] = $reqStates[$r->status] ?? [$r->status, 'badge']; @endphp
                            <tr class="border-b border-slate-100 last:border-0 dark:border-slate-800/60">
                                <td class="px-3 py-2">@if ($r->establishment)<a href="{{ route('admin.stores.show', $r->establishment) }}" class="font-medium hover:underline">{{ $r->establishment->name }}</a>@else — @endif</td>
                                <td class="whitespace-nowrap px-3 py-2"><span class="badge {{ $badge }}">{{ $label }}</span></td>
                                <td class="hidden px-3 py-2 sm:table-cell">{{ $r->name_ar ?: '—' }}</td>
                                <td class="whitespace-nowrap px-3 py-2"><bdi dir="ltr" class="text-xs">{{ $r->created_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="card mt-5" data-nafath-calls>
        <h2 class="mb-3 font-bold">{{ __('سجل الاتصال بنفاذ') }}</h2>
        @if ($calls->isEmpty())
            <p class="text-sm text-slate-500">{{ __('لا يوجد اتصال بنفاذ بعد. يُسجَّل هنا كل طلب ونتيجته ومساره، بلا أرقام هوية ولا مفاتيح.') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="text-xs text-slate-500"><tr class="border-b border-slate-200 dark:border-slate-800"><th class="px-3 py-2 text-start font-medium">{{ __('النوع') }}</th><th class="hidden px-3 py-2 text-start font-medium sm:table-cell">{{ __('المسار') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('النتيجة') }}</th><th class="hidden px-3 py-2 text-start font-medium sm:table-cell">{{ __('زمن الرد') }}</th><th class="px-3 py-2 text-start font-medium">{{ __('الوقت') }}</th></tr></thead>
                    <tbody>
                        @foreach ($calls as $c)
                            <tr class="border-b border-slate-100 last:border-0 dark:border-slate-800/60">
                                <td class="whitespace-nowrap px-3 py-2">{{ $callActions[$c->action] ?? $c->action }}</td>
                                <td class="hidden whitespace-nowrap px-3 py-2 sm:table-cell">{{ ['proxy' => __('خادم لفين'), 'lfeen' => 'Lfeen Identity'][$c->via] ?? __('مباشر') }}</td>
                                <td class="px-3 py-2">
                                    <span class="badge whitespace-nowrap {{ $c->ok() ? 'badge-good' : 'badge-bad' }}"><bdi dir="ltr">{{ $c->status ?? __('فشل الاتصال') }}</bdi></span>
                                    @if ($c->error)<span class="mt-1 block w-0 min-w-full truncate text-xs text-slate-500 rtl:text-right" dir="ltr" title="{{ $c->error }}">{{ $c->error }}</span>@endif
                                </td>
                                <td class="hidden whitespace-nowrap px-3 py-2 tabular-nums sm:table-cell"><bdi dir="ltr" class="text-xs">{{ $c->duration_ms }} ms</bdi></td>
                                <td class="whitespace-nowrap px-3 py-2"><bdi dir="ltr" class="text-xs" title="{{ $c->created_at->timezone($tz)->format('Y-m-d H:i:s') }}"><span class="hidden sm:inline">{{ $c->created_at->timezone($tz)->format('Y-m-d') }} </span>{{ $c->created_at->timezone($tz)->format('H:i:s') }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</x-layouts.admin>
