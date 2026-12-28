@php
    use App\Support\AiModels;
    $providers = AiModels::PROVIDERS;
    $prov = $settings['providers'] ?? [];
    $num = fn ($n) => number_format((float) $n);
    $usd = fn ($v) => $v === null ? '—' : '$'.number_format((float) $v, 2);
@endphp
<x-layouts.admin title="نماذج الذكاء للدعم" subtitle="مساعد لفين في صندوق دعم التاجر يحاوره بالذكاء الاصطناعي باشتراك المنصة، ويجيب من مركز المساعدة وشرح الشاشات، ويحوّله إلى فريق الدعم عند الحاجة.">
    <div class="grid gap-5 lg:grid-cols-3" data-ai-models="{{ $enabled ? 'on' : 'off' }}">
        <form method="POST" action="{{ route('admin.ai-models.update') }}" class="space-y-5 lg:col-span-2" data-ai-models-form>
            @csrf @method('PUT')
            <div class="card space-y-4">
                <h2 class="font-bold">{{ __('التشغيل') }}</h2>
                <label class="fd-check"><input type="hidden" name="on" value="0"><input type="checkbox" name="on" value="1" @checked(old('on', $settings['on'] ?? false))><span class="font-medium">{{ __('مساعد لفين يجيب بالذكاء الاصطناعي') }}</span></label>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (['primary' => __('المزود الأساسي'), 'fallback' => __('المزود الاحتياطي')] as $f => $label)
                        <div>
                            <label class="label" for="ai-{{ $f }}">{{ $label }}</label>
                            <select id="ai-{{ $f }}" name="{{ $f }}" class="input">
                                <option value="">{{ $f === 'fallback' ? __('بلا احتياطي') : __('اختر') }}</option>
                                @foreach ($providers as $p => [$name])<option value="{{ $p }}" @selected(old($f, $settings[$f] ?? null) === $p)>{{ $name }}</option>@endforeach
                            </select>
                            @error($f)<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                    <div>
                        <label class="label" for="ai-limit">{{ __('الحد اليومي لكل منشأة') }}</label>
                        <input id="ai-limit" name="daily_limit" type="number" min="1" max="5000" required class="input tabular-nums" value="{{ old('daily_limit', $settings['daily_limit'] ?? AiModels::DAILY_LIMIT) }}">
                        @error('daily_limit')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                    </div>
                </div>
                <ul class="list-disc space-y-1 ps-5 text-xs leading-5 text-slate-500">
                    <li>{{ __('إذا تعطل الأساسي يجيب الاحتياطي، وإذا تعطلا معًا أو انتهى حد المنشأة لليوم يرجع المساعد إلى البحث في مركز المساعدة.') }}</li>
                    <li>{{ __('المساعد لا ينفّذ شيئًا ولا يرى بيانات المنشأة الحساسة. يعرف اسمها وأنشطتها وإضافاتها فقط.') }}</li>
                </ul>
            </div>

            @foreach ($providers as $p => [$name, $defaultModel, $keysUrl])
                <div class="card space-y-4" data-ai-provider="{{ $p }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="font-bold">{{ $name }}</h2>
                        <span class="badge {{ $hasKey[$p] ? 'badge-good' : 'badge-warn' }}">{{ $hasKey[$p] ? __('المفتاح محفوظ') : __('بلا مفتاح') }}</span>
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="label" for="ai-{{ $p }}-key">{{ $p === 'anthropic' ? __('مفتاح API أو توكن الاشتراك') : __('مفتاح API') }}</label>
                            <input id="ai-{{ $p }}-key" name="providers[{{ $p }}][key]" type="password" autocomplete="new-password" class="input" dir="ltr"
                                placeholder="{{ $hasKey[$p] ? __('محفوظ، اتركه فارغًا لإبقائه') : '' }}">
                            @if ($p === 'anthropic')<p class="mt-1 text-xs text-slate-500">{{ __('يقبل مفتاح API (sk-ant-api…) أو توكن اشتراك Claude من الأمر claude setup-token (sk-ant-oat…).') }} {{ \App\Support\AiModels::runner() ? __('التوكن يعمل عبر برنامج Claude Code في مشغّل الخادم، والتكلفة على الاشتراك.') : __('مشغّل Claude Code غير مضبوط على هذا الخادم، فلا يعمل إلا مفتاح API.') }}</p>@endif
                            @error("providers.$p.key")<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                            <a href="{{ $keysUrl }}" target="_blank" rel="noopener" class="mt-1 inline-block text-xs text-slate-500 underline underline-offset-4">{{ __('إنشاء مفتاح من لوحة :name', ['name' => $name]) }}</a>
                        </div>
                        <div>
                            <label class="label" for="ai-{{ $p }}-model">{{ __('النموذج') }}</label>
                            <input id="ai-{{ $p }}-model" name="providers[{{ $p }}][model]" class="input font-mono" dir="ltr" value="{{ old("providers.$p.model", $prov[$p]['model'] ?? '') }}" placeholder="{{ $defaultModel }}">
                            @error("providers.$p.model")<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="label" for="ai-{{ $p }}-pin">{{ __('سعر الإدخال') }}</label>
                                <input id="ai-{{ $p }}-pin" name="providers[{{ $p }}][price_in]" type="number" step="0.001" min="0" class="input tabular-nums" dir="ltr" value="{{ old("providers.$p.price_in", $prov[$p]['price_in'] ?? '') }}" placeholder="$ / 1M">
                            </div>
                            <div>
                                <label class="label" for="ai-{{ $p }}-pout">{{ __('سعر الإخراج') }}</label>
                                <input id="ai-{{ $p }}-pout" name="providers[{{ $p }}][price_out]" type="number" step="0.001" min="0" class="input tabular-nums" dir="ltr" value="{{ old("providers.$p.price_out", $prov[$p]['price_out'] ?? '') }}" placeholder="$ / 1M">
                            </div>
                        </div>
                    </div>
                    <p class="text-xs text-slate-500">{{ __('السعر بالدولار لكل مليون رمز كما في صفحة أسعار المزود، ليُحسب تقدير التكلفة في الاستخدام.') }}</p>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 dark:border-slate-800">
                        <dl class="min-w-[13rem] flex-1 text-sm">@include('admin.partials.integration-check', ['check' => $settings['check'][$p] ?? null])</dl>
                        <div class="flex gap-2">
                            @if ($hasKey[$p])
                                <label class="fd-check text-xs"><input type="checkbox" name="remove[]" value="{{ $p }}"><span>{{ __('حذف المفتاح') }}</span></label>
                            @endif
                            <button type="submit" form="ai-test-{{ $p }}" class="btn btn-ghost border border-slate-300 text-xs dark:border-slate-700" @disabled(! $hasKey[$p]) data-ai-test="{{ $p }}">{{ __('اختبار الاتصال') }}</button>
                        </div>
                    </div>
                </div>
            @endforeach

            <div class="flex justify-end">
                <button class="btn btn-primary">{{ __('حفظ') }}</button>
            </div>
        </form>
        @foreach ($providers as $p => $_)
            <form id="ai-test-{{ $p }}" method="POST" action="{{ route('admin.ai-models.test') }}" class="hidden">@csrf<input type="hidden" name="provider" value="{{ $p }}"></form>
        @endforeach

        <div class="space-y-5 lg:col-start-3 lg:row-start-1">
            <div class="card" data-ai-status>
                <h2 class="font-bold">{{ __('الحالة') }}</h2>
                <dl class="mt-3 space-y-2 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('المساعد الذكي') }}</dt><dd><span class="badge {{ $enabled ? 'badge-good' : 'badge-warn' }}">{{ $enabled ? __('يعمل') : __('موقوف') }}</span></dd></div>
                    @if ($enabled)
                        <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('يجيب بـ') }}</dt><dd class="text-end">{{ collect(AiModels::order())->map(fn ($p) => AiModels::name($p))->implode(app()->getLocale() === 'ar' ? ' ← ' : ' → ') }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">{{ __('أسئلة اليوم') }}</dt><dd class="font-bold tabular-nums">{{ $num($today) }}</dd></div>
                </dl>
            </div>
            <div class="card" data-ai-usage>
                <h2 class="font-bold">{{ __('الاستخدام آخر 30 يومًا') }}</h2>
                @if ($usage->isEmpty())
                    <p class="mt-3 text-sm text-slate-500">{{ __('لا أسئلة بعد.') }}</p>
                @else
                    <div class="mt-3 space-y-3 text-sm">
                        @foreach ($usage as $p => $u)
                            <div class="rounded-lg border border-slate-200 p-2.5 dark:border-slate-800">
                                <p class="font-medium">{{ AiModels::name($p) }}</p>
                                <dl class="mt-1 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                                    <dt class="text-slate-500">{{ __('الأسئلة') }}</dt><dd class="text-end tabular-nums">{{ $num($u->n) }}</dd>
                                    <dt class="text-slate-500">{{ __('رموز الإدخال') }}</dt><dd class="text-end tabular-nums">{{ $num($u->tin) }}</dd>
                                    <dt class="text-slate-500">{{ __('رموز الإخراج') }}</dt><dd class="text-end tabular-nums">{{ $num($u->tout) }}</dd>
                                    <dt class="text-slate-500">{{ __('التكلفة التقديرية') }}</dt><dd class="text-end tabular-nums" dir="ltr">{{ $usd($u->cost) }}</dd>
                                </dl>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
            @if ($top->isNotEmpty())
                <div class="card" data-ai-top>
                    <h2 class="font-bold">{{ __('أكثر المنشآت استخدامًا') }}</h2>
                    <dl class="mt-3 space-y-2 text-sm">
                        @foreach ($top as $t)
                            <div class="flex justify-between gap-3"><dt class="min-w-0 truncate">{{ $t->establishment?->name ?? '—' }}</dt><dd class="shrink-0 tabular-nums">{{ $num($t->n) }} <span class="text-xs text-slate-500" dir="ltr">{{ $usd($t->cost) }}</span></dd></div>
                        @endforeach
                    </dl>
                </div>
            @endif
        </div>
    </div>
</x-layouts.admin>
