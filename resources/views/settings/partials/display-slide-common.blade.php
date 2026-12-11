{{-- حقول مشتركة لكل نوافذ الشرائح (TAS-3379): المدة والإظهار --}}
<div><label class="label">{{ __('مدة الشريحة (ثوانٍ)') }}<input name="seconds" type="number" class="input mt-1" min="{{ \App\Models\DisplaySlide::MIN_SECONDS }}" max="{{ \App\Models\DisplaySlide::MAX_SECONDS }}" required inputmode="numeric"></label>@if (! empty($hint))<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif</div>
<label class="fd-check self-start"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"><span>{{ __('تظهر على الشاشة') }}</span></label>
