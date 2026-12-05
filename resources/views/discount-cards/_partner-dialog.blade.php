{{-- نافذة الشريك (إضافة وتعديل): البيانات والفئة، والوصف، والتواصل والعقد، والشعار. $id و$action و$categories و$edit --}}
<x-form-dialog :id="$id" :label="__('شريك')" :action="$action" wide tabs multipart>
    <div class="fd-sec">{{ __('البيانات') }}</div>
    <div><label class="label" for="{{ $id }}-name">{{ __('الاسم') }}</label><input id="{{ $id }}-name" name="name" class="input" required maxlength="120"></div>
    <div><label class="label" for="{{ $id }}-en">{{ __('الاسم بالإنجليزية') }}</label><input id="{{ $id }}-en" name="name_en" class="input" dir="ltr" maxlength="120"></div>
    <div><label class="label" for="{{ $id }}-cat">{{ __('الفئة') }}</label>
        <select id="{{ $id }}-cat" name="category" class="input"><option value="">{{ __('بلا فئة') }}</option>
            @foreach ($categories as $c)<option value="{{ $c->public_id }}">{{ $c->name }}</option>@foreach ($c->children as $ch)<option value="{{ $ch->public_id }}">— {{ $ch->name }}</option>@endforeach @endforeach
        </select></div>
    <div><label class="label" for="{{ $id }}-head">{{ __('شارة الدليل') }}</label><input id="{{ $id }}-head" name="headline" class="input" maxlength="60" placeholder="{{ __('مثل: حتى 30%') }}"></div>
    @if ($edit ?? false)<div><label class="label" for="{{ $id }}-slug">{{ __('رابط الصفحة') }}</label><input id="{{ $id }}-slug" name="slug" class="input" dir="ltr" maxlength="60" pattern="[a-z0-9]+(-[a-z0-9]+)*"></div>@endif
    <div><label class="label" for="{{ $id }}-sort">{{ __('الترتيب') }}</label><input id="{{ $id }}-sort" name="sort" type="number" min="0" class="input tabular-nums"></div>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"> {{ __('ظاهر في الدليل') }}</label>
    <label class="flex items-center gap-2 text-sm"><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1"> {{ __('مميز (أول الدليل)') }}</label>

    <div class="fd-sec">{{ __('الوصف') }}</div>
    <div class="sm:col-span-2"><label class="label" for="{{ $id }}-desc">{{ __('الوصف') }}</label><textarea id="{{ $id }}-desc" name="description" rows="4" class="input" maxlength="3000"></textarea></div>
    <div class="sm:col-span-2"><label class="label" for="{{ $id }}-desc-en">{{ __('الوصف بالإنجليزية') }}</label><textarea id="{{ $id }}-desc-en" name="description_en" rows="4" class="input" dir="ltr" maxlength="3000"></textarea></div>
    <div class="sm:col-span-2"><label class="label" for="{{ $id }}-logo">{{ __('الشعار') }}</label><input id="{{ $id }}-logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp" class="input">
        @if ($edit ?? false)<label class="mt-1 flex items-center gap-2 text-xs"><input type="checkbox" name="remove_logo" value="1"> {{ __('إزالة الشعار الحالي') }}</label>@endif</div>

    <div class="fd-sec">{{ __('التواصل والعقد') }}</div>
    <div><label class="label" for="{{ $id }}-phone">{{ __('الهاتف') }}</label><input id="{{ $id }}-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
    <div><label class="label" for="{{ $id }}-wa">{{ __('واتساب') }}</label><input id="{{ $id }}-wa" name="whatsapp" class="input" dir="ltr" inputmode="tel" maxlength="20"></div>
    <div><label class="label" for="{{ $id }}-web">{{ __('الموقع الإلكتروني') }}</label><input id="{{ $id }}-web" name="website" type="url" class="input" dir="ltr" maxlength="200" placeholder="https://"></div>
    <div><label class="label" for="{{ $id }}-ig">{{ __('إنستغرام') }}</label><input id="{{ $id }}-ig" name="instagram" class="input" dir="ltr" maxlength="60" placeholder="@"></div>
    <div><label class="label" for="{{ $id }}-mail">{{ __('البريد الإلكتروني') }}</label><input id="{{ $id }}-mail" name="email" type="email" class="input" dir="ltr" maxlength="120"></div>
    <div><label class="label" for="{{ $id }}-contact">{{ __('مسؤول الشراكة') }}</label><input id="{{ $id }}-contact" name="contact_name" class="input" maxlength="120"></div>
    <div><label class="label" for="{{ $id }}-ends">{{ __('ينتهي العقد في') }}</label><input id="{{ $id }}-ends" name="contract_ends_on" type="date" class="input"></div>
</x-form-dialog>
