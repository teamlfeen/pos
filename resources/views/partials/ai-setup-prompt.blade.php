{{-- نص الإعداد لمساعدك الذكي (TAS-3049): مبني من بيانات المنشأة ونشاطها، بالعربية والإنجليزية، مع النسخ وفتح Claude أو ChatGPT --}}
@php
    $prompts = \App\Support\AiSetupPrompt::for(auth()->user()->establishment)->both();
    $lang = app()->getLocale() === 'en' ? 'en' : 'ar';
    $connect = $connect ?? false;
@endphp
<section class="{{ $class ?? 'rounded-xl border border-slate-200 p-4 dark:border-slate-800' }}" aria-labelledby="ai-prompt-title" data-ai-prompt>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex-1 basis-64">
            <h2 id="ai-prompt-title" class="text-lg font-bold">{{ __('أكمل الإعداد مع مساعدك الذكي') }}</h2>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('كتبنا هذا النص من بيانات منشأتك ونشاطها وما بقي من إعدادها، بخطوات مرتبة وأسماء الأدوات. بعد ربط المساعد انسخه وألصقه في محادثة جديدة، فيعرض عليك كل خطوة قبل الحفظ.') }}</p>
        </div>
        <div class="inline-flex shrink-0 rounded-lg border border-slate-200 p-0.5 text-sm dark:border-slate-700" role="group" aria-label="{{ __('لغة النص') }}">
            @foreach (['ar' => 'العربية', 'en' => 'English'] as $k => $label)
                <button type="button" class="rounded-md px-3 py-1 aria-pressed:bg-slate-900 aria-pressed:text-white dark:aria-pressed:bg-white dark:aria-pressed:text-slate-900" data-prompt-lang="{{ $k }}" aria-pressed="{{ $k === $lang ? 'true' : 'false' }}" lang="{{ $k }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>
    {{-- العرض: أسماء الأدوات `code` باتجاه LTR والعناوين بخط عريض، والنسخ من النص الخام --}}
    @foreach ($prompts as $k => $text)
        <div @class(['mt-3 max-h-80 overflow-auto whitespace-pre-wrap rounded-lg bg-slate-50 p-3 text-sm leading-6 dark:bg-slate-900', 'hidden' => $k !== $lang]) dir="{{ $k === 'en' ? 'ltr' : 'rtl' }}" lang="{{ $k }}" data-prompt-text="{{ $k }}">{!! preg_replace(['/^## (.+)$/m', '/`([^`]+)`/'], ['<b>$1</b>', '<code dir="ltr" class="rounded bg-slate-200/70 px-1 text-[0.8125rem] dark:bg-slate-800">$1</code>'], e($text)) !!}</div>
        <textarea hidden data-prompt-raw="{{ $k }}">{{ $text }}</textarea>
    @endforeach
    <div class="mt-3 flex flex-wrap items-center gap-2">
        <button type="button" class="btn btn-primary" data-prompt-copy>{{ __('نسخ النص') }}</button>
        <button type="button" class="btn btn-ghost" data-prompt-open="https://claude.ai/new">{{ __('نسخ وفتح Claude') }}</button>
        <button type="button" class="btn btn-ghost" data-prompt-open="https://chatgpt.com/">{{ __('نسخ وفتح ChatGPT') }}</button>
        @if ($connect)
            <a href="{{ route('ai-assistants.index') }}" class="text-sm underline">{{ __('لم تربط مساعدك بعد؟ اربطه أولًا') }}</a>
        @endif
    </div>
</section>
<script>
    (() => {
        const box = document.currentScript.previousElementSibling;
        const current = () => box.querySelector('[data-prompt-text]:not(.hidden)');
        const raw = () => box.querySelector(`[data-prompt-raw="${current().dataset.promptText}"]`).value;
        const copy = async () => {
            try { await navigator.clipboard.writeText(raw()); window.toast?.(@js(__('نُسخ النص. ألصقه في محادثة جديدة.')), 'success'); return true; }
            catch { window.getSelection().selectAllChildren(current()); window.toast?.(@js(__('حدّدنا النص، فانسخه يدويًا.')), 'warning'); return false; }
        };
        box.querySelectorAll('[data-prompt-lang]').forEach(b => b.addEventListener('click', () => {
            box.querySelectorAll('[data-prompt-lang]').forEach(x => x.setAttribute('aria-pressed', x === b ? 'true' : 'false'));
            box.querySelectorAll('[data-prompt-text]').forEach(p => p.classList.toggle('hidden', p.dataset.promptText !== b.dataset.promptLang));
        }));
        box.querySelector('[data-prompt-copy]').addEventListener('click', copy);
        box.querySelectorAll('[data-prompt-open]').forEach(b => b.addEventListener('click', async () => {
            const w = window.open(b.dataset.promptOpen, '_blank', 'noopener');
            await copy();
            w?.focus();
        }));
    })();
</script>
