{{-- سطر مكتبة في خطوة «أول المنتجات» (TAS-3697): «اختيار» يحل محل المكتبة الحالية، والمختارة تُوقف فقط --}}
<form method="POST" action="{{ route('products.library.toggle', $lib) }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg bg-slate-50 px-3 py-2 dark:bg-slate-800/60" data-library-row>
    @csrf <input type="hidden" name="on" value="{{ $lib->enabled ? 0 : 1 }}">
    <div class="min-w-0 flex-1 basis-48">
        <div class="text-sm font-medium">{{ $lib->label() }} @if ($lib->enabled)<span class="badge">{{ __('المختارة') }}</span>@elseif ($lib->suggested)<span class="badge">{{ __('لنشاطك') }}</span>@endif</div>
        <div class="text-xs text-slate-500">{{ trans_choice('{1} صنف واحد|{2} صنفان|[3,10] :count أصناف|[11,*] :count صنفًا', $lib->items_count, ['count' => $lib->items_count]) }}@if ($lib->description && app()->getLocale() !== 'en') · {{ $lib->description }}@endif</div>
    </div>
    <button @class(['btn !py-1.5 text-sm', 'btn-primary' => ! $lib->enabled, 'btn-ghost' => $lib->enabled])>{{ $lib->enabled ? __('إيقاف') : __('اختيار هذه المكتبة') }}</button>
</form>
