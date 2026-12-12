{{-- خيارات المنتج وخدماته الإضافية في صفحته (TAS-2786): مجموعات «إضافات الأصناف» باختيار واحد أو متعدد وأسعارها (0 = مجانًا) --}}
<fieldset class="sm:col-span-2 min-w-0" data-mod-groups>
    <legend class="label">{{ __('الخيارات والخدمات الإضافية') }}</legend>
    @if ($modifierGroups->isNotEmpty())
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($modifierGroups as $g)
                <label class="fd-check"><input type="checkbox" name="modifier_groups[]" value="{{ $g->id }}"><span><span class="block font-medium">{{ $g->name }}@unless ($g->is_active) <span class="text-xs font-normal text-slate-400">({{ __('موقوفة') }})</span>@endunless</span><span class="text-xs text-slate-500">{{ $g->ruleLabel() }} · {{ $g->options->map(fn ($o) => $o->name.((float) $o->price > 0 ? ' +'.number_format((float) $o->price, 2) : ' ('.__('مجانًا').')'))->join(__('، ')) }}</span></span></label>
            @endforeach
        </div>
    @else
        <p class="text-xs text-slate-500">{{ __('لا توجد مجموعات خيارات بعد.') }}</p>
    @endif
    <p class="mt-1 text-xs text-slate-500">{{ __('يختار منها العميل في صفحة المنتج، والسعر الإضافي يُضاف إلى سعر المنتج.') }} <a href="{{ route('restaurant.modifiers.index') }}" class="underline" target="_blank">{{ __('إدارة مجموعات الخيارات') }}</a></p>
</fieldset>
