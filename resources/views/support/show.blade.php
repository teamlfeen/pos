@php
    use App\Models\Conversation;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="$c->subject">
    <x-slot:subtitle>{{ __('تذكرة دعم') }} · {{ __(Conversation::CATEGORIES[$c->category] ?? 'أخرى') }}</x-slot:subtitle>
    <x-slot:actions>
        <a href="{{ route('support.index') }}" class="btn btn-ghost">{{ __('تذاكر الدعم') }}</a>
        @if ($c->isOpen())
            @can('support.edit')<form method="POST" action="{{ route('support.close', $c) }}">@csrf<button class="btn btn-ghost">{{ __('حُلّت، أغلق التذكرة') }}</button></form>@endcan
        @endif
    </x-slot:actions>

    <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <div class="min-w-0 space-y-3">
            <div class="card !p-4 sm:!p-5">
                @include('partials.chat-thread', [
                    'messages' => $c->messages, 'me' => 'merchant',
                    'file' => fn ($m, $n) => route('support.file', [$c, $m->id, $n]),
                    'names' => fn ($m) => $m->sender === 'platform' ? __('فريق المنصة').($m->admin ? ' · '.$m->admin->name : '') : ($m->user?->name ?? __('أنت')),
                ])
            </div>
            @if (! $c->isOpen())
                <p class="text-center text-xs text-slate-500">{{ __('التذكرة مغلقة منذ :at. ردك يعيد فتحها.', ['at' => $c->closed_at?->timezone($tz)->format('Y-m-d H:i')]) }}</p>
            @endif
            @can('support.edit')
                @include('partials.chat-composer', ['action' => route('support.reply', $c), 'placeholder' => __('اكتب ردك إلى فريق المنصة…')])
            @endcan
        </div>
        <aside class="card space-y-2.5 !p-4 text-sm lg:sticky lg:top-20">
            <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الحالة') }}</span><span>{{ $c->isOpen() ? ($c->last_sender === 'platform' ? __('رد فريق المنصة') : __('بانتظار فريق المنصة')) : __('مغلقة') }}</span></div>
            <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('التصنيف') }}</span><span>{{ __(Conversation::CATEGORIES[$c->category] ?? 'أخرى') }}</span></div>
            <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('الأولوية') }}</span><span>{{ __(Conversation::PRIORITIES[$c->priority] ?? 'عادية') }}</span></div>
            <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('فتحها') }}</span><span>{{ $c->creator?->name ?? '—' }}</span></div>
            <div class="flex gap-2"><span class="w-20 shrink-0 text-slate-500">{{ __('التاريخ') }}</span><span class="tabular-nums">{{ $c->created_at->timezone($tz)->format('Y-m-d H:i') }}</span></div>
        </aside>
    </div>
    <script>addEventListener('DOMContentLoaded', () => document.getElementById('end')?.scrollIntoView({ block: 'end' }));</script>
</x-layouts.app>
