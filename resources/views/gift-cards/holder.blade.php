{{-- حامل البطاقة: عميل مسجل (اختياري) أو اسم وجوال المُهدى إليه، ورسالة الإهداء --}}
<div><label class="label" for="{{ $px }}-party">{{ __('العميل (اختياري)') }}</label>
    <select id="{{ $px }}-party" name="party_id" class="input" data-picker="customer"><option value="">{{ __('بدون') }}</option>@foreach ($parties as $p)<option value="{{ $p->id }}" data-phone="{{ $p->phone }}" @selected(old('party_id') == $p->id)>{{ $p->name }}{{ $p->phone ? ' · '.$p->phone : '' }}</option>@endforeach</select></div>
<div><label class="label" for="{{ $px }}-rname">{{ __('اسم المُهدى إليه') }}</label><input id="{{ $px }}-rname" name="recipient_name" class="input" maxlength="255" value="{{ old('recipient_name') }}"></div>
<div><label class="label" for="{{ $px }}-rphone">{{ __('جواله') }}</label><input id="{{ $px }}-rphone" name="recipient_phone" class="input" maxlength="30" dir="ltr" placeholder="05xxxxxxxx" value="{{ old('recipient_phone') }}"></div>
<div><label class="label" for="{{ $px }}-msg">{{ __('رسالة الإهداء') }}</label><input id="{{ $px }}-msg" name="message" class="input" maxlength="255" placeholder="{{ __('كل عام وأنت بخير') }}" value="{{ old('message') }}"></div>
