{{-- قوالب القطع لمحل الخياطة: لكل قطعة اسم، ومقاساتها سطرًا لكل مقاس، وتفصيلاتها سطرًا لكل خيار «الياقة: سعودي، قلابة» --}}
@php $rows = \App\Support\Tailoring::toForm($templates); @endphp
<x-form-dialog id="dlg-tpl" :label="__('قوالب القطع')" :action="route('work-orders.tailoring.templates')" :hint="__('تظهر في أمر التفصيل وملف العميل. المقاسات المحفوظة لا تتأثر بتغيير القوالب.')" wide>
    <div class="sm:col-span-2 space-y-3" id="tpl-rows">
        @error('templates')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
        @foreach ([...$rows, ['key' => '', 'label' => '', 'fields' => '', 'styles' => '']] as $i => $r)
            <fieldset class="grid gap-2 rounded-xl border border-slate-200 p-3 sm:grid-cols-2 dark:border-slate-700" data-tpl-row>
                <input type="hidden" name="templates[{{ $i }}][key]" value="{{ $r['key'] }}">
                <div class="sm:col-span-2 flex items-end gap-2"><div class="min-w-0 flex-1"><label class="label" for="tpl-{{ $i }}-l">{{ __('القطعة') }}</label><input id="tpl-{{ $i }}-l" name="templates[{{ $i }}][label]" class="input" maxlength="60" value="{{ $r['label'] }}" placeholder="{{ __('مثال: ثوب أطفال') }}"></div>
                    <button type="button" class="btn btn-ghost !px-2 text-rose-600" onclick="this.closest('[data-tpl-row]').remove()" aria-label="{{ __('حذف القطعة') }}">✕</button></div>
                <div><label class="label" for="tpl-{{ $i }}-f">{{ __('المقاسات (سطر لكل مقاس)') }}</label><textarea id="tpl-{{ $i }}-f" name="templates[{{ $i }}][fields]" rows="6" class="input" maxlength="2000" placeholder="{{ __('الطول') }}&#10;{{ __('الكتف') }}">{{ $r['fields'] }}</textarea></div>
                <div><label class="label" for="tpl-{{ $i }}-s">{{ __('التفصيلات (سطر لكل خيار)') }}</label><textarea id="tpl-{{ $i }}-s" name="templates[{{ $i }}][styles]" rows="6" class="input" maxlength="3000" placeholder="{{ __('الياقة: سعودي، قلابة') }}">{{ $r['styles'] }}</textarea></div>
            </fieldset>
        @endforeach
    </div>
    <label class="sm:col-span-2 flex items-center gap-2 text-sm text-slate-600 dark:text-slate-300"><input type="checkbox" name="restore" value="1"> {{ __('العودة إلى القوالب الافتراضية') }}</label>
</x-form-dialog>
