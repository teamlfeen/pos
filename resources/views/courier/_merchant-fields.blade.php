<div class="sm:col-span-2"><label class="label" for="{{ $p }}-type">{{ __('نوع الشحن الافتراضي') }}</label>
    <select id="{{ $p }}-type" name="shipment_type_id" class="input"><option value="">{{ __('أول نوع مناسب') }}</option>@foreach ($types as $t)<option value="{{ $t->id }}">{{ $t->displayName() }}</option>@endforeach</select></div>
<label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('فعّال') }}</label>
