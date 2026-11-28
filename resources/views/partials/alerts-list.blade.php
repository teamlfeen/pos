{{-- قائمة التنبيهات (الجرس واللوحة) --}}
@php $tones = ['bad' => 'bg-rose-500', 'warn' => 'bg-amber-500', 'info' => 'bg-slate-400']; @endphp
@forelse ($alerts as $a)
    <a href="{{ $a['url'] }}" class="flex items-start gap-3 rounded-xl px-3 py-2.5 hover:bg-slate-100 dark:hover:bg-slate-800">
        <span class="mt-1.5 size-2 shrink-0 rounded-full {{ $tones[$a['level']] }}"></span>
        <span class="min-w-0 flex-1"><span class="block text-sm font-medium">{{ __($a['title']) }}</span><span class="block truncate text-xs text-slate-500">{{ __($a['detail']) }}</span></span>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums dark:bg-slate-800">{{ $a['count'] }}</span>
    </a>
@empty
    <div class="px-3 py-6 text-center text-sm text-slate-500">{{ __('لا يوجد ما يحتاج انتباهك ✓') }}</div>
@endforelse
