{{-- زر «إرسال بالبريد» ونافذته لمستند ($doc: فاتورة، عرض سعر، أمر شراء، أو طرف لكشف الحساب) و$action رابط الإرسال.
     المسودة من قالب المنشأة وتُعدَّل قبل الإرسال، والمرفق PDF يُولَّد وقت الإرسال، وتحتها آخر الرسائل المرسلة للمستند. --}}
@php
    $draft = \App\Mailbox\Documents::draft($doc);
    $account = \App\Models\MailAccount::for($doc->establishment_id, $draft['branch_id']);
    $dlg = 'dlg-mail-'.$draft['kind'];
    $sentQ = \App\Models\MailMessage::where('establishment_id', $doc->establishment_id)->where('direction', 'out');
    $sent = ($draft['document'] ? $sentQ->where('document_type', $doc->getMorphClass())->where('document_id', $doc->getKey()) : $sentQ->where('kind', 'statement')->where('party_id', $doc->getKey()))
        ->latest('id')->limit(3)->get(['id', 'public_id', 'recipients', 'status', 'created_at', 'automatic']);
    $btnClass = $btnClass ?? 'btn btn-ghost text-sm';
@endphp
@if ($account)
    <button type="button" class="{{ $btnClass }}" onclick="document.getElementById('{{ $dlg }}').showModal()">{{ __('إرسال بالبريد') }}</button>
    @if ($sent->isNotEmpty())
        <ul class="w-full space-y-0.5 text-xs text-slate-500">
            @foreach ($sent as $s)
                <li><a href="{{ route('mail.show', $s) }}" class="hover:underline"><span dir="ltr">{{ implode(', ', $s->recipients) }}</span> · {{ match ($s->status) { 'sent' => __('أُرسل'), 'failed' => __('تعذّر الإرسال'), default => __('في الطابور') } }}@if ($s->automatic) ({{ __('تلقائي') }})@endif · <span class="tabular-nums">{{ $s->created_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i') }}</span></a></li>
            @endforeach
        </ul>
    @endif
    <dialog id="{{ $dlg }}" class="fd m-auto w-full max-w-xl overflow-clip rounded-2xl border border-slate-200 bg-white p-0 text-start text-slate-800 shadow-2xl backdrop:bg-black/50 backdrop:backdrop-blur-sm dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ $action }}" class="flex max-h-[90vh] flex-col">
            @csrf
            <div class="flex items-start justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                <div class="min-w-0">
                    <h3 class="text-lg font-bold">{{ __('إرسال بالبريد') }}</h3>
                    <p class="mt-0.5 truncate text-xs text-slate-500">{{ __('من') }}: {{ $account->from_name }} · <span dir="ltr">{{ $account->from_address }}</span></p>
                </div>
                <button type="button" class="grid size-8 shrink-0 place-items-center rounded-full text-slate-400 hover:bg-slate-100 hover:text-slate-900 dark:hover:bg-slate-800 dark:hover:text-white" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="grid flex-1 content-start gap-3 overflow-y-auto px-6 py-5">
                <div><label class="label" for="{{ $dlg }}-to">{{ __('إلى') }}</label><input id="{{ $dlg }}-to" name="to" class="input" dir="ltr" required maxlength="1000" value="{{ implode(', ', $draft['to']) }}" placeholder="name@example.com">
                    @if (! $draft['to'])<p class="mt-1 text-xs text-amber-700 dark:text-amber-400">{{ __('لا يوجد بريد في ملف :name. اكتبه هنا، وأضفه إلى ملفه ليُملأ تلقائيًا لاحقًا.', ['name' => $draft['party']?->name ?? __('الطرف')]) }}</p>@endif</div>
                <div><label class="label" for="{{ $dlg }}-cc">{{ __('نسخة إلى (اختياري)') }}</label><input id="{{ $dlg }}-cc" name="cc" class="input" dir="ltr" maxlength="1000"></div>
                <div><label class="label" for="{{ $dlg }}-s">{{ __('العنوان') }}</label><input id="{{ $dlg }}-s" name="subject" class="input" required maxlength="255" value="{{ $draft['subject'] }}"></div>
                <div><label class="label" for="{{ $dlg }}-b">{{ __('نص الرسالة') }}</label><textarea id="{{ $dlg }}-b" name="body" class="input min-h-48" required maxlength="20000">{{ $draft['body'] }}</textarea></div>
                <label class="flex cursor-pointer items-center gap-2 text-sm"><input type="hidden" name="attach" value="0"><input type="checkbox" name="attach" value="1" class="rounded" checked><span>{{ __('إرفاق ملف PDF') }} <span class="text-slate-500" dir="ltr">({{ $draft['attachment']['name'] }})</span></span></label>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-6 py-3 dark:border-slate-800 dark:bg-slate-900/60">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary min-w-24">{{ __('إرسال') }}</button>
            </div>
        </form>
    </dialog>
    @if ($errors->has('to'))
        <script>addEventListener('DOMContentLoaded', () => document.getElementById(@js($dlg)).showModal());</script>
    @endif
@elseif (auth()->user()->can('mail-accounts.view'))
    <a href="{{ route('mail-accounts.index') }}" class="{{ $btnClass }}" title="{{ __('اربط بريد المنشأة لترسل المستندات منه') }}">{{ __('ربط البريد للإرسال') }}</a>
@endif
