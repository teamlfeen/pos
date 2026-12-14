{{-- جهاز تطبيق الموظف من بيانات جلسته (TAS-3482): الطراز والأندرويد ونسخة التطبيق. ومحرك الويب للدعم في لوحة المنصة فقط
     (engine=false في «حسابي»): لا نطلب من التاجر تحديثه، والصفحات تتكيف معه --}}
@if ($s->device)
    <div class="text-xs text-slate-500" data-app-device>
        @if ($s->deviceLabel() || ($s->device['app_version'] ?? null))
            <div>@if ($s->deviceLabel())<bdi dir="ltr">{{ $s->deviceLabel() }}</bdi>@endif @if ($s->device['app_version'] ?? null)· {{ __('التطبيق') }} <bdi dir="ltr">{{ $s->device['app_version'] }}</bdi>@endif</div>
        @endif
        @if (($engine ?? true) && $s->webviewMajor())
            <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                <span class="whitespace-nowrap">{{ __('محرك الويب') }} <bdi dir="ltr">Chrome {{ $s->webviewMajor() }}</bdi></span>
                @if ($s->webviewOld())
                    <span class="badge" title="{{ __('أقدم من Chrome :min: تعمل الصفحات عليه بالنسخة المتوافقة.', ['min' => \App\Models\ApiSession::MIN_WEBVIEW]) }}" data-webview-old>{{ __('محرك قديم: النسخة المتوافقة') }}</span>
                @endif
            </div>
        @endif
    </div>
@endif
