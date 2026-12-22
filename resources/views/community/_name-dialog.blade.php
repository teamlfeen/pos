{{-- الاسم الظاهر في المجتمع: يختاره التاجر أول مرة ويغيّره متى شاء، ولا يظهر اسم منشأته (TAS-3768) --}}
@auth
    <x-form-dialog id="dlg-community-name" :label="__('الاسم الظاهر')" :title="__('اسمك في المجتمع')" :action="route('community.profile')" size="max-w-md">
        <input type="hidden" name="locale" value="{{ app()->getLocale() }}">
        <div class="sm:col-span-2">
            <label class="label" for="cn-name">{{ __('الاسم الظاهر') }}</label>
            <input id="cn-name" name="display_name" class="input" required minlength="3" maxlength="30" value="{{ $member?->display_name }}" autocomplete="nickname">
            <p class="mt-1 text-xs leading-5 text-slate-500">{{ __('يظهر هذا الاسم بجانب مواضيعك وردودك بدلًا من اسم منشأتك. من 3 إلى 30 حرفًا.') }}</p>
        </div>
    </x-form-dialog>
@endauth
