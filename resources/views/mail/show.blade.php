@php
    use App\Models\MailMessage;
    $tz = config('app.display_timezone');
    $doc = $message->documentLink();
    $last = $thread->last();
@endphp
<x-layouts.app :title="$message->subject">
    <x-slot:actions>
        <a href="{{ route('mail.index', ['tab' => $message->isOut() ? 'sent' : 'inbox']) }}" class="btn btn-ghost">{{ __('صندوق البريد') }}</a>
    </x-slot:actions>

    <div class="grid gap-4 lg:grid-cols-[1fr_18rem]">
        <div class="min-w-0 space-y-3">
            @foreach ($thread as $m)
                <article @class(['card !p-4', 'border-slate-900 dark:border-slate-100' => $m->is($message)])>
                    <header class="flex flex-wrap items-start justify-between gap-2 border-b border-slate-200 pb-2 dark:border-slate-800">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $m->isOut() ? ($m->user?->name ?? ($m->automatic ? __('إرسال تلقائي') : $m->from_name)) : ($m->from_name ?: $m->from_address) }}
                                <span class="text-xs font-normal text-slate-500" dir="ltr">&lt;{{ $m->from_address }}&gt;</span></div>
                            <div class="text-xs text-slate-500">{{ __('إلى') }}: <span dir="ltr">{{ implode(', ', $m->recipients) }}</span>@if ($m->cc) · {{ __('نسخة') }}: <span dir="ltr">{{ implode(', ', $m->cc) }}</span>@endif</div>
                        </div>
                        <div class="flex items-center gap-2 text-xs text-slate-500">
                            @if ($m->status === 'failed')<span class="badge border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-400">{{ __('تعذّر الإرسال') }}</span>
                            @elseif ($m->status === 'queued')<span class="badge">{{ __('في الطابور') }}</span>@endif
                            <span class="tabular-nums">{{ ($m->sent_at ?? $m->created_at)->timezone($tz)->format('Y-m-d H:i') }}</span>
                        </div>
                    </header>
                    @if ($m->is($message) || $thread->count() === 1)<div class="mt-1 text-sm font-semibold">{{ $m->subject }}</div>@endif
                    <div class="mt-2 whitespace-pre-line break-words text-sm leading-7">{{ $m->body }}</div>
                    @if ($m->attachments)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($m->attachments as $n => $f)
                                @if (isset($f['path']))
                                    <a data-preview data-preview-group="mail" href="{{ route('mail.file', [$m, $n]) }}" class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">📎 <bdi dir="ltr">{{ $f['name'] }}</bdi> <span class="text-slate-400">{{ max(1, (int) ceil(($f['size'] ?? 0) / 1024)) }} KB</span></a>
                                @else
                                    <span class="rounded-lg border border-slate-200 px-2.5 py-1 text-xs dark:border-slate-700">📎 <bdi dir="ltr">{{ $f['name'] }}</bdi></span>
                                @endif
                            @endforeach
                        </div>
                    @endif
                    @if ($m->status === 'failed')
                        <div class="mt-3 flex flex-wrap items-center gap-2 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300">
                            <span class="min-w-0 flex-1">{{ $m->error }}</span>
                            <form method="POST" action="{{ route('mail.retry', $m) }}">@csrf<button class="btn btn-ghost !px-3 !py-1 text-xs">{{ __('إعادة المحاولة') }}</button></form>
                        </div>
                    @endif
                </article>
            @endforeach

            <form method="POST" action="{{ route('mail.reply', $last) }}" class="card space-y-3 !p-4">
                @csrf
                <div class="font-semibold">{{ __('رد') }} <span class="text-xs font-normal text-slate-500">{{ __('إلى') }} <span dir="ltr">{{ $last->isOut() ? implode(', ', $last->recipients) : $last->from_address }}</span></span></div>
                <div><label class="label" for="r-body">{{ __('نص الرد') }}</label><textarea id="r-body" name="body" class="input min-h-32" required maxlength="20000">{{ old('body') }}</textarea></div>
                <div><label class="label" for="r-cc">{{ __('نسخة إلى (اختياري)') }}</label><input id="r-cc" name="cc" class="input" dir="ltr" maxlength="1000" value="{{ old('cc') }}" placeholder="a@example.com, b@example.com"></div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('إرسال الرد') }}</button></div>
            </form>
        </div>

        <aside class="space-y-3">
            <div class="card space-y-2 !p-4 text-sm">
                <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('النوع') }}</span><span>{{ __(MailMessage::KINDS[$message->kind] ?? 'رسالة') }}</span></div>
                @if ($message->party)
                    <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ $message->party->is_supplier && ! $message->party->is_customer ? __('المورد') : __('العميل') }}</span><a href="{{ route('parties.show', $message->party) }}" class="min-w-0 truncate font-semibold hover:underline">{{ $message->party->name }}</a></div>
                @endif
                @if ($doc)
                    <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('المستند') }}</span><a href="{{ $doc[0] }}" class="font-semibold hover:underline" dir="ltr">{{ $doc[1] }}</a></div>
                @endif
                <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الحساب') }}</span><span class="min-w-0 truncate" dir="ltr">{{ $message->account?->from_address ?? '—' }}</span></div>
                <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الرسائل') }}</span><span class="tabular-nums">{{ $thread->count() }}</span></div>
            </div>
            @if ($message->party)
                <a href="{{ route('mail.index', ['tab' => 'all', 'party' => $message->party->public_id]) }}" class="btn btn-ghost w-full justify-center text-sm">{{ __('كل رسائل :name', ['name' => $message->party->name]) }}</a>
            @endif
        </aside>
    </div>
</x-layouts.app>
