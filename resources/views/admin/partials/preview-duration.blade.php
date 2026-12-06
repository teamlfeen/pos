<div>
    <label class="label" for="{{ $prefix }}-duration">{{ __('المدة') }}</label>
    <select id="{{ $prefix }}-duration" name="duration" class="input" required>
        @foreach (\App\Models\PreviewLink::DURATIONS as $k => [$l])<option value="{{ $k }}">{{ __($l) }}</option>@endforeach
        <option value="date">{{ __('حتى تاريخ') }}</option>
    </select>
</div>
<div data-when="duration=date"><label class="label" for="{{ $prefix }}-until">{{ __('آخر يوم') }}</label><input id="{{ $prefix }}-until" name="until" type="date" class="input" min="{{ now(config('app.display_timezone'))->addDay()->toDateString() }}" required disabled></div>
