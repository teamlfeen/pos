@php
    use App\Services\Messaging;
    $tz = config('app.display_timezone');
    $doc = $c->documentLink();
    $party = $c->party;
    $wa = $party?->phone ? 'https://wa.me/'.\App\Support\Countries::intl($party->phone).'?text='.rawurlencode(__('مرحبًا :name، لديك رد جديد على محادثتك معنا: :url', ['name' => $party->name, 'url' => Messaging::customerUrl($c)])) : null;
@endphp
<x-layouts.app :title="$c->subject">
    <x-slot:subtitle>{{ $c->counterpart() }}@if ($doc) · {{ __('الطلب') }} <span dir="ltr">{{ $doc[1] }}</span>@endif</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('inbox.index') }}" class="btn btn-ghost">{{ __('صندوق الرسائل') }}</a>
        @can('inbox.edit')
            @if ($c->isOpen())
                <form method="POST" action="{{ route('inbox.close', $c) }}">@csrf<button class="btn btn-ghost">{{ __('إغلاق المحادثة') }}</button></form>
            @else
                <form method="POST" action="{{ route('inbox.reopen', $c) }}">@csrf<button class="btn btn-ghost">{{ __('إعادة الفتح') }}</button></form>
            @endif
        @endcan
    </x-slot:actions>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_19rem]">
        <div class="min-w-0 space-y-3">
            <div class="card !p-4 sm:!p-5">
                @include('partials.chat-thread', [
                    'messages' => $c->messages, 'me' => 'merchant',
                    'file' => fn ($m, $n) => route('inbox.file', [$c, $m->id, $n]),
                    'names' => fn ($m) => $m->sender === 'merchant' ? ($m->user?->name ?? __('المتجر')) : $c->counterpart(),
                ])
            </div>
            @if (! $c->isOpen())
                <p class="text-center text-xs text-slate-500">{{ __('المحادثة مغلقة منذ :at. ردك يعيد فتحها.', ['at' => $c->closed_at?->timezone($tz)->format('Y-m-d H:i')]) }}</p>
            @endif
            @can('inbox.edit')
                @include('partials.chat-composer', [
                    'action' => route('inbox.reply', $c), 'closable' => $c->isOpen(),
                    'templates' => $templates->map(fn ($t) => ['title' => $t->title, 'body' => Messaging::fill($t->body, $c)]),
                    'placeholder' => __('اكتب ردك إلى :name…', ['name' => $c->counterpart()]),
                ])
            @endcan
        </div>

        <aside class="space-y-3 lg:sticky lg:top-20">
            <div class="card space-y-2.5 !p-4 text-sm">
                <div class="flex items-center gap-3">
                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-slate-900 font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr(trim($c->counterpart()), 0, 1) }}</span>
                    <div class="min-w-0">
                        @if ($party)<a href="{{ route('parties.show', $party) }}" class="block truncate font-bold hover:underline">{{ $party->name }}</a>@else<div class="font-bold">{{ $c->counterpart() }}</div>@endif
                        @if ($party?->phone)<div class="text-xs text-slate-500" dir="ltr">{{ $party->phone }}</div>@endif
                    </div>
                </div>
                <div class="flex gap-2 border-t border-slate-100 pt-2.5 dark:border-slate-800"><span class="w-20 shrink-0 text-slate-500">{{ __('الحالة') }}</span><span>{{ __(\App\Models\Conversation::STATUSES[$c->status]) }}</span></div>
                @if ($doc)<div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الطلب') }}</span><a href="{{ $doc[0] }}" class="font-semibold hover:underline" dir="ltr">{{ $doc[1] }}</a></div>@endif
                <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('بدأت') }}</span><span class="tabular-nums">{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></div>
                <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الرسائل') }}</span><span class="tabular-nums">{{ $c->messages->count() }}</span></div>
            </div>

            @can('inbox.edit')
                <form method="POST" action="{{ route('inbox.assign', $c) }}" class="card space-y-2 !p-4">
                    @csrf
                    <label class="label" for="as-user">{{ __('المسؤول عن المحادثة') }}</label>
                    <select id="as-user" name="user" class="input" onchange="this.form.requestSubmit()">
                        <option value="">{{ __('بلا مسؤول (يُبلَّغ كل الفريق)') }}</option>
                        @foreach ($staff as $s)<option value="{{ $s->id }}" @selected($c->assigned_user_id === $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                    <noscript><button class="btn btn-ghost w-full">{{ __('حفظ') }}</button></noscript>
                </form>
            @endcan

            <div class="card space-y-2 !p-4 text-sm">
                <div class="font-semibold">{{ __('رابط العميل') }}</div>
                <p class="text-xs text-slate-500">{{ __('يفتح العميل المحادثة ويرد منها دون دخول. يصله تلقائيًا مع أول رد لم يقرأه.') }}</p>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-ghost flex-1 justify-center text-xs" data-copy="{{ Messaging::customerUrl($c) }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(() => window.toast?.(__('نُسخ الرابط.'), 'success'))">{{ __('نسخ الرابط') }}</button>
                    @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-ghost flex-1 justify-center text-xs">{{ __('إرسال بواتساب') }}</a>@endif
                </div>
            </div>

            @if ($history->isNotEmpty())
                <div class="card !p-4 text-sm">
                    <div class="mb-2 font-semibold">{{ __('محادثات سابقة مع العميل') }}</div>
                    <ul class="space-y-1.5">
                        @foreach ($history as $h)
                            <li><a href="{{ route('inbox.show', $h) }}" class="flex items-center gap-2 hover:underline"><span class="min-w-0 flex-1 truncate">{{ $h->subject }}</span><span class="shrink-0 text-xs tabular-nums text-slate-500">{{ $h->last_message_at?->timezone($tz)->format('Y-m-d') }}</span></a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </aside>
    </div>
    <script>addEventListener('DOMContentLoaded', () => document.getElementById('end')?.scrollIntoView({ block: 'end' }));</script>
</x-layouts.app>
