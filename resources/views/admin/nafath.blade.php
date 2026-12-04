@php
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $modes = ['off' => __('موقوف: الاسم الرسمي يُكتب يدويًا'), 'live' => __('حقيقي (نفاذ)'), 'mock' => __('تجربة: نجاح تلقائي')];
    $probeStates = [
        'WAITING' => [__('بانتظار اختيار الرقم في التطبيق'), 'badge-warn'], 'COMPLETED' => [__('وافق صاحب الهوية'), 'badge-good'],
        'REJECTED' => [__('رفضه صاحب الهوية'), 'badge-bad'], 'EXPIRED' => [__('انتهت المهلة'), 'badge-bad'], 'UNKNOWN' => [__('تعذّر سؤال نفاذ عن الحالة'), 'badge-warn'],
    ];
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
                ],
                'notes' => [
                    __('المفاتيح وعنوان IP الخادم من عِلم عند الاشتراك في نفاذ، ويُرسل العنوان في X-Forwarded-For بعد عنوان المستخدم.'),
                    __('لكل منشأة :n طلبات نفاذ في الساعة، لأن كل طلب يصل جوال صاحب الهوية.', ['n' => config('nafath.per_hour')]),
                ],
            ])

            <div class="card space-y-4" data-nafath-test>
                <h2 class="font-bold">{{ __('اختبار برقم هوية') }}</h2>
                <form method="POST" action="{{ route('admin.nafath.test') }}" class="grid items-end gap-3 sm:grid-cols-[1fr_auto]">@csrf
                    <div class="min-w-0">
                        <label class="label" for="nf-t-id">{{ __('رقم الهوية') }}</label>
                        <input id="nf-t-id" name="id_number" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="12" value="{{ old('id_number') }}" placeholder="1000000000">
                        @error('id_number')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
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
</x-layouts.admin>
