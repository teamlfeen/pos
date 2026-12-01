{{-- فلاتر الحقول الإضافية (قائمة اختيار، نعم/لا) — كل خيار معه عدده، فتصير تقرير سريع. $fields من CustomField::filters، $selected = cf المختارة --}}
@foreach ($fields as $f)
    @php $v = $selected[$f->id] ?? ''; @endphp
    <select name="cf[{{ $f->id }}]" @class(['input w-auto max-w-64', '!border-slate-900 dark:!border-white font-medium' => $v !== ''])@unless ($live ?? false) onchange="this.form.submit()"@endunless aria-label="{{ $f->label }}">
        <option value="">{{ $f->label }}: {{ __('الكل') }}</option>
        @if ($f->type === 'checkbox')
            <option value="1" @selected($v === '1')>{{ $f->label }}: {{ __('نعم') }} ({{ $f->counts['1'] }})</option>
            <option value="0" @selected($v === '0')>{{ $f->label }}: {{ __('لا') }} ({{ $f->counts['0'] }})</option>
        @else
            @foreach ($f->counts as $opt => $n)
                @continue($opt === '')
                <option value="{{ $opt }}" @selected($v === (string) $opt)>{{ $f->label }}: {{ $opt }} ({{ $n }})</option>
            @endforeach
            @if ($f->counts[''] ?? 0)<option value="_none" @selected($v === '_none')>{{ __('بدون :field', ['field' => $f->label]) }} ({{ $f->counts[''] }})</option>@endif
        @endif
    </select>
@endforeach
