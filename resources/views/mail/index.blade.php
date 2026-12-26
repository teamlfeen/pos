@php
    use App\Http\Controllers\MailController;
    use App\Models\MailMessage;
    $tz = config('app.display_timezone');
    $when = fn ($d) => $d ? ($d->isToday() ? $d->timezone($tz)->format('H:i') : $d->timezone($tz)->format('Y-m-d')) : '';
@endphp
<x-layouts.app :title="__('البريد الإلكتروني')">
    <x-slot:subtitle>{{ __('رسائل العملاء والموردين الواردة والمرسلة من بريد المنشأة، مربوطة بالمستند والطرف.') }}</x-slot:subtitle>
    <x-slot:actions>
        @can('mail-accounts.view')<a href="{{ route('mail-accounts.index') }}" class="btn btn-ghost">{{ __('إعدادات البريد') }}</a>@endcan
    </x-slot:actions>

    @if ($accounts->isEmpty())
        <div class="card mb-4 text-sm">
            {{ __('لم يُربط بريد للمنشأة بعد.') }}
            @can('mail-accounts.view')<a href="{{ route('mail-accounts.index') }}" class="font-semibold underline-offset-4 hover:underline">{{ __('اربط البريد من الإعدادات') }}</a>@else{{ __('اطلب من مدير المنشأة ربطه من الإعدادات.') }}@endcan
        </div>
    @elseif ($bad = $accounts->firstWhere('status', 'error'))
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950 dark:text-rose-300">{{ __('مشكلة في البريد :address: :error', ['address' => $bad->from_address, 'error' => $bad->last_error]) }}</div>
    @endif

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (MailController::TABS as $k => $l)
                <a href="{{ route('mail.index', array_filter(['tab' => $k, 'q' => request('q'), 'party' => request('party')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ __($l) }}@if (($counts[$k] ?? 0) > 0) <span class="text-xs tabular-nums text-slate-400">{{ $counts[$k] }}</span>@endif</a>
            @endforeach
        </div>
        <form class="flex gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">@if (request('party'))<input type="hidden" name="party" value="{{ request('party') }}">@endif
            <input name="q" value="{{ request('q') }}" class="input !w-56 !py-1.5 text-sm" placeholder="{{ __('العنوان أو البريد') }}">
        </form>
    </div>

    <div class="card overflow-x-auto !p-0">
        <table class="table">
            <thead><tr><th>{{ match ($tab) { 'inbox' => __('من'), 'all' => __('من / إلى'), default => __('إلى') } }}</th><th>{{ __('العنوان') }}</th><th>{{ __('المستند') }}</th><th>{{ __('الحالة') }}</th><th class="text-end">{{ __('الوقت') }}</th></tr></thead>
            <tbody>
                @forelse ($messages as $m)
                    @php $unread = ! $m->isOut() && ! $m->read_at; $doc = $m->documentLink(); @endphp
                    <tr @class(['font-semibold' => $unread])>
                        <td class="max-w-56">
                            <div class="truncate">{{ $m->party?->name ?? ($m->isOut() ? implode('، ', $m->recipients) : ($m->from_name ?: $m->from_address)) }}</div>
                            <div class="truncate text-xs font-normal text-slate-400" dir="ltr">{{ $m->isOut() ? implode(', ', $m->recipients) : $m->from_address }}</div>
                        </td>
                        <td class="max-w-md"><a href="{{ route('mail.show', $m) }}" class="block truncate hover:underline">{{ $m->subject }}</a>
                            <div class="truncate text-xs font-normal text-slate-500">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $m->body), 90) }}</div></td>
                        <td class="whitespace-nowrap text-sm font-normal">@if ($doc)<a href="{{ $doc[0] }}" class="hover:underline" dir="ltr">{{ $doc[1] }}</a>@else<span class="text-slate-400">{{ __(MailMessage::KINDS[$m->kind] ?? 'رسالة') }}</span>@endif</td>
                        <td class="whitespace-nowrap font-normal">
                            @if ($m->status === 'failed')<span class="badge border-rose-300 text-rose-700 dark:border-rose-800 dark:text-rose-400">{{ __('تعذّر الإرسال') }}</span>
                            @elseif ($m->status === 'queued')<span class="badge">{{ __('في الطابور') }}</span>
                            @elseif ($m->status === 'sent')<span class="badge">{{ __('أُرسلت') }}</span>
                            @else<span class="badge">{{ $m->kind === 'reply' ? __('رد') : __('واردة') }}</span>@endif
                            @if ($m->automatic)<span class="badge">{{ __('تلقائي') }}</span>@endif
                            @if ($m->attachments)<span class="text-slate-400" title="{{ __('مرفقات') }}">📎</span>@endif
                        </td>
                        <td class="whitespace-nowrap text-end text-sm font-normal tabular-nums text-slate-500">{{ $when($m->sent_at ?? $m->created_at) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10 text-center text-slate-500">{{ match ($tab) { 'failed' => __('لا توجد رسائل متعثرة.'), 'sent' => __('لم تُرسل رسائل بعد. أرسل الفاتورة أو عرض السعر أو أمر الشراء أو كشف الحساب من صفحته بزر «إرسال بالبريد».'), default => __('لا توجد رسائل واردة. تظهر هنا ردود العملاء والموردين على رسائلك ورسائلهم الجديدة.') } }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $messages->links() }}</div>
</x-layouts.app>
