{{-- نافذة الشاشة (TAS-3379): الإضافة من صفحة الشاشات، والتعديل من صفحة الشاشة (مع «مفعّلة») --}}
<x-form-dialog id="dlg-ds" :label="__('شاشة عرض')" :action="$action" :hint="__('بعد الحفظ تُفتح صفحة الشاشة لتضيف شرائحها وتنسخ رابطها.')">
    <div class="sm:col-span-2"><label class="label" for="ds-name">{{ __('اسم الشاشة') }}</label><input id="ds-name" name="name" class="input" required maxlength="80" placeholder="{{ __('مثل: شاشة الواجهة') }}"></div>
    <div class="sm:col-span-2"><label class="label" for="ds-branch">{{ __('الفرع') }}</label><select id="ds-branch" name="branch_id" class="input" required>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></div>
    <div><label class="label" for="ds-orientation">{{ __('الاتجاه') }}</label><select id="ds-orientation" name="orientation" class="input" required>@foreach (\App\Models\DisplayScreen::ORIENTATIONS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
    <div><label class="label" for="ds-theme">{{ __('المظهر') }}</label><select id="ds-theme" name="theme" class="input" required>@foreach (\App\Models\DisplayScreen::THEMES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
    <div class="sm:col-span-2"><label class="label" for="ds-lang">{{ __('اللغة') }}</label><select id="ds-lang" name="lang" class="input" required>@foreach (\App\Models\DisplayScreen::LANGS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></div>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="hide_out_of_stock" value="0"><input type="checkbox" name="hide_out_of_stock" value="1"><span>{{ __('إخفاء الصنف النافد من قوائم الأسعار') }}<span class="block text-xs text-slate-500">{{ __('وإلا يظهر بعلامة «نفد».') }}</span></span></label>
    <label class="fd-check sm:col-span-2"><input type="hidden" name="show_header" value="0"><input type="checkbox" name="show_header" value="1"><span>{{ __('شريط الشعار والساعة أعلى الشاشة') }}</span></label>
    @if ($editing ?? false)
        <label class="fd-check sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"><span>{{ __('الشاشة مفعّلة') }}<span class="block text-xs text-slate-500">{{ __('الموقوفة يتوقف رابطها حتى تُفعَّل من جديد.') }}</span></span></label>
    @endif
    <p class="text-xs text-slate-500 sm:col-span-2">{{ __('العمودي لشاشة مثبتة طوليًا: إن كان التلفزيون لا يدوّر الصورة تدور الصفحة وحدها.') }}</p>
</x-form-dialog>
