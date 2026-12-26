{{-- حقل الاسم الظاهر داخل نموذج الكتابة لمن يكتب أول مرة (TAS-3768) --}}
@if (! $member)
    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-800 dark:bg-slate-900" data-community-name-first>
        <label class="label" for="{{ $id ?? 'first-name' }}">{{ __('اختر اسمك في المجتمع') }}</label>
        <input id="{{ $id ?? 'first-name' }}" name="display_name" value="{{ old('display_name') }}" class="input" required minlength="3" maxlength="30" autocomplete="nickname">
        <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('يظهر هذا الاسم بجانب مواضيعك وردودك بدلًا من اسم منشأتك. من 3 إلى 30 حرفًا.') }}</p>
        @error('display_name')<p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
    </div>
@endif
