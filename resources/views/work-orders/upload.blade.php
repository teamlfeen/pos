{{-- رفع صور أمر الشغل من الهاتف بلا دخول (رمز QR مؤقت) --}}
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('صور أمر الشغل :number', ['number' => $order->number]) }}</title>
    <script>if ((localStorage.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '')) === 'dark') document.documentElement.classList.add('dark');</script>
    <link rel="preload" href="/fonts/cairo/arabic.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-50 font-sans text-slate-900 dark:bg-slate-950 dark:text-slate-100">
    <main class="mx-auto max-w-md space-y-4 p-4">
        <div class="text-center">
            <div class="text-sm text-slate-500">{{ $order->establishment->name }}</div>
            <h1 class="text-xl font-bold">{{ __('صور أمر الشغل') }} <bdi dir="ltr">{{ $order->number }}</bdi></h1>
            <div class="text-sm text-slate-500">{{ $order->item }}</div>
        </div>
        @if (session('status'))<div class="rounded-xl border border-emerald-300 bg-emerald-50 p-3 text-center text-sm text-emerald-800 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300">{{ session('status') }}</div>@endif
        @if ($errors->any())<div class="rounded-xl border border-rose-300 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300">{{ $errors->first() }}</div>@endif
        @if ($order->photos->count() < \App\Services\WorkOrderService::MAX_PHOTOS)
            <form method="POST" action="{{ route('work-orders.upload.store', $token) }}" enctype="multipart/form-data" class="card space-y-3">
                @csrf
                <label class="flex cursor-pointer flex-col items-center gap-2 rounded-xl border-2 border-dashed border-slate-300 p-6 text-center dark:border-slate-600">
                    <span class="text-3xl" aria-hidden="true">📷</span>
                    <span class="font-semibold">{{ __('صوّر أو اختر صورًا') }}</span>
                    <span class="text-xs text-slate-500" data-count>{{ __('حتى :n صورة للأمر', ['n' => \App\Services\WorkOrderService::MAX_PHOTOS]) }}</span>
                    <input name="photos[]" type="file" accept="image/*" capture="environment" multiple required class="sr-only" onchange="this.form.querySelector('[data-count]').textContent = this.files.length + ' {{ __('صورة مختارة') }}'">
                </label>
                <div><label class="label" for="stg">{{ __('المرحلة') }}</label><select id="stg" name="stage" class="input">@foreach (\App\Models\WorkOrder::PHOTO_STAGES as $k => $l)<option value="{{ $k }}" @selected($k === match ($order->status) { 'new' => 'intake', 'ready' => 'delivery', default => 'work' })>{{ __($l) }}</option>@endforeach</select></div>
                <div><label class="label" for="cap">{{ __('وصف (اختياري)') }}</label><input id="cap" name="caption" class="input" maxlength="120" placeholder="{{ __('قبل الإصلاح، القطعة التالفة…') }}"></div>
                <button class="btn btn-primary w-full">{{ __('رفع الصور') }}</button>
            </form>
        @else
            <p class="card text-center text-sm">{{ __('اكتمل عدد الصور لهذا الأمر.') }}</p>
        @endif
        <p class="text-center text-xs text-slate-500">{{ __('رُفع :n من :max · الرابط صالح حتى :time', ['n' => $order->photos->count(), 'max' => \App\Services\WorkOrderService::MAX_PHOTOS, 'time' => $order->upload_expires_at->timezone(config('app.display_timezone'))->format('H:i')]) }}</p>
    </main>
    <x-made-with-lfeen :est="$order->establishment" class="text-slate-500" />
</body>
</html>
