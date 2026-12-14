{{--
    نموذج إعداد تكامل محفوظ (SavedIntegration، TAS-3050): الوضع، والحقول، والسرّي منها لا يُعرض بعد الحفظ.
    $action، $prefix (اسم مصفوفة الحقول)، $state (mode, saved, values, env, production)، $modes [k => label]،
    $fields [k => [label, secret?, placeholder]]، $config (ملف الإعداد للرجوع)، $notes نصوص تحت الحقول،
    و$multipart و$extraView (قالب حقول إضافية داخل الشبكة) اختياريان.
--}}
<form method="POST" action="{{ $action }}" class="card space-y-4" data-integration-form="{{ $prefix }}" @if ($multipart ?? false) enctype="multipart/form-data" @endif>
    @csrf @method('PUT')
    <h2 class="font-bold">{{ __('الإعداد') }}</h2>
    <div class="grid gap-4 sm:grid-cols-2">
        <div class="sm:col-span-2">
            <label class="label" for="{{ $prefix }}-mode">{{ __('الوضع') }}</label>
            <select id="{{ $prefix }}-mode" name="mode" class="input">
                <option value="" @selected(! $state['mode_saved'])>{{ __('من إعداد الخادم (:mode)', ['mode' => $modes[config($config.'.mode')] ?? config($config.'.mode')]) }}</option>
                @foreach ($modes as $k => $label)
                    @continue($k === 'mock' && $state['production'])
                    <option value="{{ $k }}" @selected($state['mode_saved'] === $k)>{{ $label }}</option>
                @endforeach
            </select>
            @error('mode')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
        </div>
        @foreach ($fields as $k => [$label, $secret, $ph])
            @php $isSaved = $state['saved'][$k] ?? false; $fromEnv = $state['env'][$k] ?? false; @endphp
            <div class="min-w-0">
                <div class="flex items-center justify-between gap-2">
                    <label class="label" for="{{ $prefix }}-{{ $k }}">{{ $label }}</label>
                    @if (! $isSaved && $fromEnv)<span class="text-xs text-slate-500">{{ __('من إعداد الخادم') }}</span>@endif
                </div>
                <input id="{{ $prefix }}-{{ $k }}" name="{{ $prefix }}[{{ $k }}]" @if ($secret) type="password" autocomplete="new-password" @else autocomplete="off" @endif class="input font-mono" dir="ltr"
                    @if ($secret) placeholder="{{ $isSaved ? '•••••••• '.__('محفوظ') : ($fromEnv ? '•••••••• '.__('من إعداد الخادم') : '') }}" @else value="{{ old($prefix.'.'.$k, $state['values'][$k]) }}" @php $hint = $fromEnv ? config($config.'.'.$k) : $ph; @endphp placeholder="@if (filled($hint))&lrm;{{ $hint }}&lrm;@endif" @endif>
                @error($prefix.'.'.$k)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
            </div>
        @endforeach
        {{-- حقول خاصة بالتكامل (مثل رفع شهادة أبشر) --}}
        @isset($extraView)@include($extraView)@endisset
    </div>
    <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
        <li>{{ __('المفتاح يُحفظ مشفّرًا ولا يُعرض بعد الحفظ. الحقل الفارغ يبقي المحفوظ، وما لم يُحفظ هنا يُؤخذ من إعداد الخادم.') }}</li>
        @foreach ($notes ?? [] as $note)<li>{{ $note }}</li>@endforeach
    </ul>
    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-slate-200 pt-4 dark:border-slate-800">
        @if ($state['saved'])<label class="flex items-center gap-1 text-xs text-slate-500"><input type="checkbox" name="clear" value="1"> {{ __('حذف المحفوظ والعودة إلى إعداد الخادم') }}</label>@endif
        <button class="btn btn-primary">{{ __('حفظ') }}</button>
    </div>
</form>
