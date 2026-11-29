{{-- فترات اليوم: كل فترة في سطر «09:02 – 13:00»، والمفتوحة «حاضر الآن» --}}
@php $tz = config('app.display_timezone'); @endphp
@forelse ($row?->punches ?? [] as $p)
    <div>@if ($p->out_at)<bdi dir="ltr">{{ $p->in_at->timezone($tz)->format('H:i') }} – {{ $p->out_at->timezone($tz)->format('H:i') }}</bdi>@else<bdi dir="ltr">{{ $p->in_at->timezone($tz)->format('H:i') }}</bdi> <span class="text-xs text-emerald-600 dark:text-emerald-400">{{ __('حاضر الآن') }}</span>@endif</div>
@empty
    —
@endforelse
