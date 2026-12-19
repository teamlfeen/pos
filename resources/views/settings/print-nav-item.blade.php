<li><a href="{{ $url }}" @if ($active) aria-current="page" @endif
    class="flex items-center justify-between gap-2 rounded-lg px-2 py-1.5 text-sm {{ $active ? 'bg-slate-900 font-bold text-white dark:bg-white dark:text-slate-900' : 'hover:bg-slate-100 dark:hover:bg-slate-800' }}">
    <span class="truncate">{{ __($name) }}</span>@if ($count)<span class="text-xs tabular-nums opacity-70">{{ $count }}</span>@endif</a></li>
