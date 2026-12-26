@php use App\Mcp\Assistants; @endphp
<x-layouts.admin title="المساعدات الذكية" subtitle="رابط إضافة المنصة المنشورة في ChatGPT وClaude. يفتحه زر «الربط مع …» في لوحة التاجر مباشرة، ودون رابط يرجع الزر إلى الربط اليدوي برابط MCP.">
    <div class="grid gap-5 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.ai-assistants.update') }}" class="card space-y-4 lg:col-span-2" data-ai-links>
            @csrf @method('PUT')
            <h2 class="font-bold">{{ __('روابط الإضافات المباشرة') }}</h2>
            @foreach (Assistants::ALL as $key => [$name, $hosts])
                <div>
                    <label class="label" for="link-{{ $key }}">{{ __('رابط إضافة :name', ['name' => $name]) }}</label>
                    <input id="link-{{ $key }}" name="{{ $key }}" type="url" class="input font-mono" dir="ltr" value="{{ old($key, $saved[$key] ?? '') }}" placeholder="https://{{ $hosts[0] }}/…">
                    @error($key)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    @if (! ($saved[$key] ?? null) && config('services.ai_assistants.'.$key))<p class="mt-1 text-xs text-slate-500">{{ __('فارغ هنا، فيُستخدم رابط البيئة (.env).') }}</p>@endif
                </div>
            @endforeach
            <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                <li>{{ __('انسخ «الرابط المباشر» (Direct link) للإضافة بعد نشرها في متجر تطبيقات ChatGPT أو دليل موصلات Claude.') }}</li>
                <li>{{ __('تستخدم الإضافة رابط MCP هذا، وتسجّل نفسها وتطلب موافقة التاجر بـ OAuth:') }} <code dir="ltr" class="break-all">{{ $mcp }}</code></li>
                <li>{{ __('اترك الحقل فارغًا ليرجع الزر إلى الطريقة اليدوية: ينسخ رابط MCP ويفتح إعدادات الموصلات في المساعد.') }}</li>
            </ul>
            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800">
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>

        <div class="card lg:col-start-3 lg:row-start-1">
            <h2 class="font-bold">{{ __('الحالة') }}</h2>
            <dl class="mt-3 space-y-3 text-sm">
                @foreach (Assistants::ALL as $key => [$name])
                    <div class="flex items-center justify-between gap-3"><dt class="text-slate-500">{{ $name }}</dt>
                        <dd><span class="badge {{ Assistants::link($key) ? 'badge-good' : 'badge-warn' }}">{{ Assistants::link($key) ? __('رابط مباشر') : __('ربط يدوي') }}</span></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('متاجر مربوطة بـ :name', ['name' => $name]) }}</dt><dd class="font-bold tabular-nums">{{ $stats[$key] }}</dd></div>
                @endforeach
            </dl>
        </div>
    </div>
</x-layouts.admin>
