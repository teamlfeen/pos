{{-- طريقة الجلوس في «محلي» (TAS-3703): طاولات أو جلسات أو غرف، أو أكثر من طريقة. لكل طريقة قائمة منظمة (وحدات معرّفة في هذه الصفحة
     بسعتها ومكانها ورمز QR اختياري) أو إدخال حر (يكتب الكاشير الرقم أو الاسم)، واسم مخصص للوحدة --}}
@php $counts = $branch->diningTables->where('is_active', true)->countBy(fn ($t) => $t->unit_type ?: 'table'); @endphp
<form method="POST" action="{{ route('restaurant.tables.pos-seating') }}" class="card mt-4 !p-4" id="posSeating">
    @csrf
    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <div class="font-semibold">{{ __('طريقة الجلوس في «محلي»') }}</div>
            <p class="text-sm text-slate-500">{{ __('اختر ما في المحل: طاولات أو جلسات أو غرف، أو أكثر من طريقة. يظهر للكاشير في نقطة البيع والتطبيق ما فعّلته فقط وبالاسم الذي تكتبه، وفي تذكرة المطبخ والفاتورة.') }}</p>
        </div>
        <button class="btn btn-primary shrink-0">{{ __('حفظ') }}</button>
    </div>
    <div class="mt-3 divide-y divide-slate-200 rounded-xl border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
        @foreach (\App\Services\Seating::TYPES as $type => [$plural, $single])
            @php $c = $seating[$type] ?? null; @endphp
            <div class="grid gap-3 px-3 py-3 lg:grid-cols-[minmax(9rem,1fr)_minmax(12rem,1.2fr)_minmax(10rem,1fr)_minmax(10rem,1fr)_auto] lg:items-end" data-seating="{{ $type }}">
                <label class="flex min-w-0 cursor-pointer items-center gap-2 self-center text-sm font-semibold">
                    <input type="checkbox" name="types[]" value="{{ $type }}" class="rounded" @checked($c)> {{ __($plural) }}
                    @if ($counts[$type] ?? 0)<span class="badge font-normal tabular-nums">{{ $counts[$type] }}</span>@endif
                </label>
                <div>
                    <label class="label" for="st-mode-{{ $type }}">{{ __('طريقة الاختيار') }}</label>
                    <select id="st-mode-{{ $type }}" name="mode[{{ $type }}]" class="input">
                        <option value="list" @selected(($c['mode'] ?? 'list') === 'list')>{{ __('قائمة منظمة') }}</option>
                        <option value="free" @selected(($c['mode'] ?? null) === 'free')>{{ __('إدخال حر') }}</option>
                    </select>
                </div>
                <div>
                    <label class="label" for="st-name-{{ $type }}">{{ __('اسم الوحدة (اختياري)') }}</label>
                    <input id="st-name-{{ $type }}" name="name[{{ $type }}]" class="input" maxlength="30" value="{{ $c['name'] ?? '' }}" placeholder="{{ __($single) }}">
                </div>
                <div>
                    <label class="label" for="st-en-{{ $type }}">{{ __('الاسم بالإنجليزية') }}</label>
                    <input id="st-en-{{ $type }}" name="name_en[{{ $type }}]" class="input" maxlength="30" dir="ltr" value="{{ $c['name_en'] ?? '' }}" placeholder="{{ ['table' => 'Table', 'session' => 'Lounge', 'room' => 'Private room'][$type] }}">
                </div>
                <label class="flex cursor-pointer items-center gap-2 self-center whitespace-nowrap text-sm text-slate-600 dark:text-slate-300" title="{{ __('يمسح الضيف رمز وحدته فيفتح قائمتها، ويمسحه الكاشير فيختارها') }}">
                    <input type="checkbox" name="qr[{{ $type }}]" value="1" class="rounded" @checked($c ? $c['qr'] : true)> {{ __('رمز QR') }}
                </label>
            </div>
        @endforeach
    </div>
    <p class="mt-2 text-xs text-slate-500">{{ __('القائمة المنظمة: وحدات معرّفة أعلاه بسعتها ومكانها، يختار منها الكاشير. والإدخال الحر: يكتب الكاشير الرقم أو الاسم بلا قائمة.') }}</p>
    <p class="mt-1 text-xs text-slate-500">{{ __('المناطق (قسم العوائل، الطابق الثاني، السطح…) هي الطوابق والأقسام أعلاه، ولكل منطقة وحداتها من أي طريقة. ورمز QR للوحدات المنظمة فقط: يفتح قائمة الوحدة للضيف، ويختارها الكاشير بمسحه في نقطة البيع.') }}</p>
</form>
