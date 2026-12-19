{{-- معيار واحد في صفحة المعايير: الاسم والوحدة والنوع، وصفوف القيم المرجعية --}}
<section class="card space-y-3" data-param="{{ $i }}">
    @if ($p)<input type="hidden" name="params[{{ $i }}][id]" value="{{ $p->id }}">@endif
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-[minmax(0,1fr)_9rem_9rem_auto]">
        <div class="col-span-2 sm:col-span-1"><label class="label" for="pn{{ $i }}">{{ __('المعيار') }}</label><input id="pn{{ $i }}" name="params[{{ $i }}][name]" value="{{ $p?->name }}" class="input" maxlength="120" placeholder="{{ __('مثل: الهيموغلوبين') }}"></div>
        <div><label class="label" for="pu{{ $i }}">{{ __('الوحدة') }}</label><input id="pu{{ $i }}" name="params[{{ $i }}][unit]" value="{{ $p?->unit }}" class="input" dir="ltr" maxlength="30" placeholder="g/dL"></div>
        <div><label class="label" for="pt{{ $i }}">{{ __('النتيجة') }}</label><select id="pt{{ $i }}" name="params[{{ $i }}][type]" class="input"><option value="number">{{ __('رقم') }}</option><option value="text" @selected($p?->type === 'text')>{{ __('نص') }}</option></select></div>
        <div class="col-span-2 flex items-end sm:col-span-1"><button type="button" class="btn btn-ghost !text-rose-600" onclick="this.closest('[data-param]').remove()">{{ __('حذف') }}</button></div>
    </div>
    <div>
        <div class="mb-1 grid grid-cols-[7rem_4.5rem_4.5rem_5.5rem_5.5rem_minmax(0,1fr)_1.5rem] gap-2 text-xs text-slate-500 max-md:hidden">
            <span>{{ __('الجنس') }}</span><span>{{ __('من عمر') }}</span><span>{{ __('إلى عمر') }}</span><span>{{ __('الحد الأدنى') }}</span><span>{{ __('الحد الأعلى') }}</span><span>{{ __('أو نص مرجعي') }}</span><span></span>
        </div>
        <div class="space-y-2" data-ranges>
            @foreach ($p?->ranges ?: [null] as $j => $r)
                @include('lab._range', ['i' => $i, 'j' => $j, 'r' => $r])
            @endforeach
        </div>
        <button type="button" class="btn btn-ghost mt-2 !py-1" onclick="labAddRange(this)">+ {{ __('مدى مرجعي') }}</button>
    </div>
</section>
