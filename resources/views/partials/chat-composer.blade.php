{{-- مربع كتابة الرسالة (TAS-2916): النص، والمرفقات (صور وPDF) بمعاينة أسمائها، والردود الجاهزة اختياريًا،
     و«إرسال وإغلاق» للتاجر والمنصة. Ctrl/⌘ + Enter يرسل. $action، و$templates (اختياري)، و$closable، و$placeholder --}}
@php
    $templates ??= collect();
    $closable ??= false;
    $uid = 'cc'.substr(md5($action), 0, 6);
@endphp
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="card !p-3" data-composer id="{{ $uid }}">
    @csrf
    @if ($templates->isNotEmpty())
        <div class="mb-2 flex gap-1.5 overflow-x-auto pb-1 [scrollbar-width:thin]" aria-label="{{ __('الردود الجاهزة') }}">
            @foreach ($templates as $t)
                <button type="button" class="shrink-0 rounded-full border border-slate-200 px-3 py-1 text-xs hover:border-slate-400 dark:border-slate-700" data-template="{{ $t['body'] }}" title="{{ \Illuminate\Support\Str::limit($t['body'], 140) }}">{{ $t['title'] }}</button>
            @endforeach
        </div>
    @endif
    <label class="sr-only" for="{{ $uid }}-body">{{ __('نص الرسالة') }}</label>
    <textarea id="{{ $uid }}-body" name="body" rows="3" maxlength="5000" class="input min-h-20 resize-y" placeholder="{{ $placeholder ?? __('اكتب رسالتك…') }}">{{ old('body') }}</textarea>
    @error('body')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    @error('files')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    @error('files.*')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
    <div class="mt-2 flex flex-wrap items-center gap-2">
        <label class="btn btn-ghost cursor-pointer !px-3 text-sm" title="{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => \App\Services\Messaging::MAX_FILES, 'mb' => 5]) }}">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12.5l-8.6 8.6a5.5 5.5 0 01-7.8-7.8l8.6-8.6a3.7 3.7 0 015.2 5.2l-8.6 8.6a1.8 1.8 0 01-2.6-2.6l7.9-7.9"/></svg>
            {{ __('إرفاق') }}
            <input type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,image/*,application/pdf" class="sr-only" data-files>
        </label>
        <span class="min-w-0 flex-1 truncate text-xs text-slate-500" data-file-names></span>
        @if ($closable)
            <button name="close" value="1" class="btn btn-ghost text-sm">{{ __('إرسال وإغلاق') }}</button>
        @endif
        <button class="btn btn-primary text-sm">{{ __('إرسال') }}</button>
    </div>
</form>
<script>
    (() => {
        const f = document.getElementById(@json($uid)), body = f.querySelector('textarea'), files = f.querySelector('[data-files]'), names = f.querySelector('[data-file-names]');
        f.querySelectorAll('[data-template]').forEach((b) => b.addEventListener('click', () => {
            body.value = (body.value.trim() ? body.value.trimEnd() + '\n' : '') + b.dataset.template;
            body.focus();
        }));
        files.addEventListener('change', () => { names.textContent = [...files.files].map((x) => x.name).join('، '); });
        body.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); f.requestSubmit(); } });
        f.addEventListener('submit', (e) => {
            if (!body.value.trim() && !files.files.length) { e.preventDefault(); body.focus(); return; }
            f.querySelectorAll('button:not([type=button])').forEach((b) => setTimeout(() => { b.disabled = true; }, 0));
        });
    })();
</script>
