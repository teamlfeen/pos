{{-- الحقول الإضافية لكيان (product|customer|supplier) داخل نافذة form-dialog: قسم/تاب «حقول إضافية» لو فيه حقول مفعّلة --}}
@php $cfFields = \App\Models\CustomField::for(auth()->user()->establishment_id, $entity); @endphp
@if ($cfFields->isNotEmpty())
    <div class="fd-sec">{{ __('حقول إضافية') }}</div>
    <input type="hidden" name="custom[_]" value="">
    @foreach ($cfFields as $f)
        @php $cfId = 'cf-'.$entity.'-'.$f->id; $cfName = 'custom['.$f->id.']'; @endphp
        @if ($f->type === 'checkbox')
            <label class="fd-check"><input type="hidden" name="{{ $cfName }}" value="0"><input type="checkbox" name="{{ $cfName }}" value="1"><span class="font-medium">{{ $f->label }}</span></label>
        @else
            <div>
                <label class="label" for="{{ $cfId }}">{{ $f->label }}@if ($f->is_required) <span class="text-rose-500">*</span>@endif</label>
                @switch($f->type)
                    @case('select')
                        <select id="{{ $cfId }}" name="{{ $cfName }}" class="input" @required($f->is_required)><option value="">—</option>@foreach ($f->options ?? [] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach</select>
                        @break
                    @case('number')
                        <input id="{{ $cfId }}" name="{{ $cfName }}" type="number" step="any" class="input" dir="ltr" @required($f->is_required)>
                        @break
                    @case('date')
                        <input id="{{ $cfId }}" name="{{ $cfName }}" type="date" class="input" @required($f->is_required)>
                        @break
                    @default
                        <input id="{{ $cfId }}" name="{{ $cfName }}" class="input" maxlength="255" @required($f->is_required)>
                @endswitch
            </div>
        @endif
    @endforeach
@endif
