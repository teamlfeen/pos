@php
    $tz = config('app.display_timezone', 'Asia/Riyadh');
    $modes = ['off' => __('موقوف'), 'live' => __('حقيقي (أبشر)'), 'mock' => __('تجربة: الرمز يظهر في الصفحة')];
@endphp
<x-layouts.admin title="أبشر" subtitle="يتحقق التاجر من هويته برمز يصل إلى جواله المسجّل في أبشر، قبل إرسال طلب التوثيق وإضافة حساب التسوية.">
    <div class="grid gap-5 lg:grid-cols-3" data-absher-settings="{{ $state['mode'] }}">
        <div class="min-w-0 space-y-5 lg:col-span-2">
            @include('admin.partials.integration-settings', [
                'action' => route('admin.absher.update'), 'prefix' => 'ab', 'config' => 'absher', 'modes' => $modes, 'multipart' => true, 'extraView' => 'admin.partials.absher-cert',
                'fields' => [
                    'base_url' => [__('رابط الخدمة'), false, 'https://otp.absher.sa/'], 'endpoint' => [__('المسار'), false, 'AbsherOTPService'],
                    'client_id' => ['Client ID', false, ''], 'client_authorization' => ['Client Authorization', true, ''],
                    'template_id' => [__('قالب الرسالة'), false, ''], 'reason' => [__('سبب الرمز'), false, 'IDENTITY_VERIFICATION'],
                    'soap_action' => ['SOAPAction', false, ''], 'cert_password' => [__('كلمة مرور الشهادة'), true, ''],
                    'proxy' => [__('خادم الخروج (اختياري)'), true, ''],
                ],
                'notes' => [
                    __('مفاتيح أبشر وقالب الرسالة والشهادة تصدر باسم الجهة المتعاقدة مع أبشر. اطلبها من لفين، ولا يعمل الوضع الحقيقي بدونها.'),
                    __('إن كان أبشر يقبل عنوانًا مسجّلًا فقط، فأدخل خادم الخروج بصيغة http://user:pass@host:port، كما في نفاذ.'),
                    __('لكل منشأة :n رسائل في الساعة، والرمز صالح :ttl دقائق، ويُقفل التحقق للهوية :lock دقيقة بعد :max محاولات خاطئة.', ['n' => config('absher.per_hour'), 'ttl' => config('absher.ttl'), 'lock' => config('absher.lock_minutes'), 'max' => config('absher.max_attempts')]),
                ],
            ])

            <form method="POST" action="{{ route('admin.absher.test') }}" class="card space-y-4" data-absher-test>@csrf
                <h2 class="font-bold">{{ __('إرسال تجريبي') }}</h2>
                <p class="text-sm text-slate-500">{{ __('يصل رمز حقيقي إلى الجوال المسجّل في أبشر لصاحب الهوية. جرّبه برقم هويتك أنت، فنجاح الإرسال يثبت أن الاتصال والمفاتيح تعمل.') }}</p>
                <div class="grid items-end gap-3 sm:grid-cols-[1fr_auto]">
                    <div class="min-w-0">
                        <label class="label" for="ab-t-id">{{ __('رقم الهوية') }}</label>
                        <input id="ab-t-id" name="id_number" class="input font-mono" dir="ltr" required inputmode="numeric" maxlength="10" value="{{ old('id_number') }}" placeholder="1XXXXXXXXX">
                        @error('id_number')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                    <button class="btn btn-ghost border border-slate-300 dark:border-slate-700" @disabled(! $state['enabled'])>{{ __('أرسل رمزًا') }}</button>
                </div>
                @unless ($state['enabled'])<p class="text-xs text-slate-500">{{ __('يعمل الإرسال التجريبي بعد اختيار الوضع وحفظ المفاتيح.') }}</p>@endunless
            </form>

            <div class="card min-w-0" data-absher-log>
                <h2 class="font-bold">{{ __('سجل العمليات') }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ __('كل رسالة رمز ونتيجتها. لا يُحفظ الرمز نفسه، ويُحذف السجل بعد 180 يومًا.') }}</p>
                @if ($log->isEmpty())
                    <p class="mt-3 text-sm text-slate-500">{{ __('لا عمليات بعد.') }}</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full min-w-[34rem] text-sm">
                            <thead class="text-xs text-slate-500"><tr class="border-b border-slate-200 dark:border-slate-800">
                                <th class="py-2 text-start font-medium">{{ __('الوقت') }}</th><th class="py-2 text-start font-medium">{{ __('المتجر') }}</th>
                                <th class="py-2 text-start font-medium">{{ __('الهوية') }}</th><th class="py-2 text-start font-medium">{{ __('النتيجة') }}</th></tr></thead>
                            <tbody>
                                @foreach ($log as $row)
                                    @php [$label, $badge] = \App\Models\AbsherOtp::STATUSES[$row->status] ?? [$row->status, 'badge-warn']; @endphp
                                    <tr class="border-b border-slate-100 align-top last:border-0 dark:border-slate-800/60" data-absher-row="{{ $row->status }}">
                                        <td class="py-2 whitespace-nowrap"><bdi dir="ltr" class="tabular-nums">{{ $row->created_at->timezone($tz)->format('m-d H:i') }}</bdi></td>
                                        <td class="py-2">{{ $row->establishment?->name ?? __('إرسال تجريبي من اللوحة') }}@if ($row->user)<span class="block text-xs text-slate-500">{{ $row->user->name }}</span>@endif</td>
                                        <td class="py-2"><bdi dir="ltr" class="font-mono">{{ $row->maskedId() }}</bdi></td>
                                        <td class="py-2">
                                            <span class="badge {{ $badge }}">{{ $row->establishment_id ? __($label) : ($row->status === 'error' ? __('تعذّر الإرسال') : __('أُرسل')) }}</span>@if ($row->mode === 'mock') <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif
                                            @if ($row->attempts)<span class="text-xs text-slate-500">{{ __('المحاولات: :n', ['n' => $row->attempts]) }}</span>@endif
                                            @if ($row->status === 'error' && $row->error)<span class="block text-xs text-slate-500"><bdi dir="ltr">{{ $row->error }}</bdi></span>@endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <div class="space-y-5 lg:col-start-3 lg:row-start-1">
            <div class="card" data-absher-status>
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('التحقق برمز أبشر') }}</dt><dd><span class="badge {{ $state['enabled'] ? 'badge-good' : 'badge-warn' }}" data-absher-enabled="{{ $state['enabled'] ? 1 : 0 }}">{{ $state['enabled'] ? __('يعمل') : __('موقوف') }}</span>@if ($state['mode'] === 'mock') <span class="badge badge-warn">{{ __('تجربة') }}</span>@endif</dd></div>
                    @if ($state['enabled'] && \App\Services\Nafath::enabled())
                        <p class="rounded-lg bg-slate-100 p-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('نفاذ يعمل أيضًا، فيُطلب نفاذ في التوثيق لأنه يعيد الاسم الرسمي، ويبقى أبشر بديلًا حين يتوقف نفاذ.') }}</p>
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('رسائل الرمز') }}</dt><dd class="font-bold tabular-nums">{{ $stats['sent'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تحقق صاحبها') }}</dt><dd class="font-bold tabular-nums">{{ $stats['verified'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أُقفلت بعد محاولات خاطئة') }}</dt><dd class="font-bold tabular-nums">{{ $stats['failed'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('تعذّر إرسالها') }}</dt><dd class="font-bold tabular-nums">{{ $stats['error'] }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('متاجر متحققة برمز أبشر') }}</dt><dd class="font-bold tabular-nums">{{ $stats['stores'] }}</dd></div>
                    @if ($stats['last'])<div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('آخر رسالة') }}</dt><dd><bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($stats['last'])->timezone($tz)->format('Y-m-d H:i') }}</bdi></dd></div>@endif
                    @include('admin.partials.integration-check', ['check' => $state['check']])
                </dl>
            </div>
            <div class="card space-y-2 text-sm leading-6">
                <h2 class="font-bold">{{ __('كيف يعمل') }}</h2>
                <ol class="list-decimal space-y-1 ps-5 text-slate-600 dark:text-slate-400">
                    <li>{{ __('يكتب التاجر رقم هوية المالك أو المفوض في طلب التوثيق.') }}</li>
                    <li>{{ __('نرسل رمزًا عبر أبشر، فيصل إلى الجوال المسجّل في أبشر لصاحب الهوية، لا إلى جوال يكتبه التاجر.') }}</li>
                    <li>{{ __('إدخال الرمز يثبت أن صاحب الهوية هو من يوثّق المتجر، ويُحفظ معه الوقت والمستخدم.') }}</li>
                    <li>{{ __('بعدها يُطابق البنك الآيبان برقم المنشأة الموحد أو برقم هوية صاحب العمل الحر، قبل اعتماد حساب التسوية.') }}</li>
                </ol>
                <a href="{{ route('admin.iban-verification.edit') }}" class="btn btn-ghost w-full border border-slate-300 dark:border-slate-700">{{ __('التحقق من الآيبان') }}</a>
            </div>
        </div>
    </div>
</x-layouts.admin>
