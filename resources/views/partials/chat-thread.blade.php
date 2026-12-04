{{-- سلسلة المحادثة (TAS-2916): رسائلي في جهة، والطرف الآخر في الجهة المقابلة، ورسائل النظام في الوسط.
     $messages، و$me = merchant | platform | customer، و$file = fn ($message, $n) => رابط المرفق، و$names = fn ($message) => اسم المرسل --}}
@php
    $tz = config('app.display_timezone');
    $day = null;
@endphp
<ol class="space-y-3" data-thread>
    @foreach ($messages as $m)
        @php
            $mine = $m->sender === $me;
            $d = $m->created_at->timezone($tz);
            $label = $d->isToday() ? __('اليوم') : ($d->isYesterday() ? __('أمس') : $d->format('Y-m-d'));
        @endphp
        @if ($label !== $day)
            @php $day = $label; @endphp
            <li class="flex justify-center"><span class="rounded-full bg-slate-100 px-3 py-0.5 text-xs text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ $label }}</span></li>
        @endif
        @if ($m->sender === 'system')
            <li class="mx-auto max-w-md rounded-xl border border-dashed border-slate-300 px-4 py-2 text-center text-xs leading-6 text-slate-500 dark:border-slate-700" data-msg="system">
                <span class="font-semibold">{{ __('رد آلي') }}</span> · {{ $m->body }}
            </li>
            @continue
        @endif
        <li @class(['flex', 'justify-end' => $mine]) data-msg="{{ $m->sender }}">
            <div @class(['max-w-[85%] sm:max-w-[70%] rounded-2xl px-4 py-2.5 shadow-sm',
                'rounded-ee-md bg-slate-900 text-white dark:bg-white dark:text-slate-900' => $mine,
                'rounded-es-md border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800' => ! $mine])>
                <div @class(['mb-0.5 flex items-center gap-2 text-xs', 'text-white/70 dark:text-slate-500' => $mine, 'text-slate-500 dark:text-slate-400' => ! $mine])>
                    <span class="font-semibold">{{ $names($m) }}</span>
                    <span class="tabular-nums" dir="ltr">{{ $d->format('H:i') }}</span>
                </div>
                @if ($m->body)<div class="whitespace-pre-line break-words text-sm leading-7">{{ $m->body }}</div>@endif
                @if ($m->attachments)
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($m->attachments as $n => $f)
                            @if ($m->isImage($n))
                                <a href="{{ $file($m, $n) }}" target="_blank" rel="noopener" data-preview data-preview-group="chat" class="block overflow-hidden rounded-xl border border-black/10 dark:border-white/10">
                                    <img src="{{ $file($m, $n) }}" alt="{{ $f['name'] }}" class="h-28 w-28 object-cover" loading="lazy">
                                </a>
                            @else
                                <a href="{{ $file($m, $n) }}" target="_blank" rel="noopener" @class(['flex items-center gap-2 rounded-xl border px-3 py-2 text-xs',
                                    'border-white/20 hover:bg-white/10 dark:border-slate-300 dark:hover:bg-slate-100' => $mine, 'border-slate-200 hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-700' => ! $mine])>
                                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h4"/></svg>
                                    <span class="max-w-40 truncate">{{ $f['name'] }}</span><span class="opacity-60 tabular-nums">{{ max(1, (int) ceil(($f['size'] ?? 0) / 1024)) }} KB</span>
                                </a>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        </li>
    @endforeach
</ol>
<div id="end"></div>
