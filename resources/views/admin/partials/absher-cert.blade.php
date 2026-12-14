{{-- شهادة عميل أبشر (mTLS) تُرفع إلى التخزين الخاص، ويُحفظ مسارها في الإعداد (TAS-3220) --}}
<div class="min-w-0 sm:col-span-2" data-absher-cert>
    <div class="flex items-center justify-between gap-2">
        <label class="label" for="ab-cert">{{ __('شهادة العميل (mTLS)') }}</label>
        <span class="text-xs {{ $certSaved ? 'text-slate-700 dark:text-slate-300' : 'text-slate-500' }}">{{ $certSaved ? '✓ '.__('محفوظة على الخادم') : __('لم تُرفع') }}</span>
    </div>
    <input id="ab-cert" type="file" name="cert" class="input" accept=".p12,.pfx,.pem">
    <p class="mt-1 text-xs text-slate-500">{{ __('ملف ‎.p12 أو ‎.pfx أو PEM من أبشر، وكلمة مروره في الحقل أعلاه. يُحفظ في التخزين الخاص على الخادم، والرفع الجديد يستبدله.') }}</p>
    @error('cert')<p class="mt-1 text-xs text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
</div>
