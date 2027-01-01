@php
    use App\Http\Controllers\InboxController;
    use App\Services\Messaging;
    $tz = config('app.display_timezone');
    $when = fn ($d) => $d ? ($d->isToday() ? $d->timezone($tz)->format('H:i') : ($d->isYesterday() ? __('أمس') : $d->timezone($tz)->format('Y-m-d'))) : '';
@endphp
<x-layouts.app :title="__('رسائل العملاء')">
    <x-slot:subtitle>{{ __('محادثاتك مع العملاء من المتجر الإلكتروني وصفحات الطلبات، مرتبطة بالطلب عند وجوده.') }}</x-slot:subtitle>
    <x-slot:actions>
        <button type="button" class="btn btn-ghost" onclick="document.getElementById('dlg-templates').showModal()">{{ __('الردود الجاهزة') }}</button>
        @can('inbox.edit')<button type="button" class="btn btn-ghost" onclick="openForm('dlg-msg-settings', {{ json_encode(['notify' => $settings['notify'], 'store_button' => $settings['store_button'], 'auto_reply' => $settings['auto_reply']]) }}, '{{ route('inbox.settings') }}')">{{ __('الإعدادات') }}</button>@endcan
        @can('inbox.create')<button type="button" class="btn btn-primary" onclick="openForm('dlg-conv')">+ {{ __('محادثة جديدة') }}</button>@endcan
    </x-slot:actions>

    <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <x-stat :label="__('بانتظار الرد')" :value="$counts['waiting']" />
        <x-stat :label="__('المسندة إليّ')" :value="$counts['mine']" />
        <x-stat :label="__('المفتوحة')" :value="$counts['open']" />
        <x-stat :label="__('المغلقة')" :value="$counts['closed']" />
    </div>

    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex max-w-full gap-1 overflow-x-auto rounded-xl bg-slate-100 p-1 text-sm [scrollbar-width:none] dark:bg-slate-800">
            @foreach (InboxController::TABS as $k => $l)
                <a href="{{ route('inbox.index', array_filter(['tab' => $k, 'q' => request('q')])) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $tab === $k, 'text-slate-500' => $tab !== $k])>{{ __($l) }}@if (($counts[$k] ?? 0) > 0) <span class="text-xs tabular-nums text-slate-400">{{ $counts[$k] }}</span>@endif</a>
            @endforeach
        </div>
        <form class="flex w-full gap-2 sm:w-auto">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input name="q" value="{{ request('q') }}" class="input !py-1.5 text-sm sm:!w-64" placeholder="{{ __('اسم العميل أو جواله أو رقم الطلب') }}" aria-label="{{ __('بحث') }}">
        </form>
    </div>

    <div class="card divide-y divide-slate-100 !p-0 dark:divide-slate-800" data-conversations>
        @forelse ($conversations as $c)
            @php $last = $c->latestMessage; @endphp
            <a href="{{ route('inbox.show', $c) }}" class="flex items-start gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/60" data-conversation="{{ $c->public_id }}">
                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-slate-900 font-bold text-white dark:bg-white dark:text-slate-900">{{ mb_substr(trim($c->counterpart()), 0, 1) }}</span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-center gap-2">
                        <span @class(['truncate', 'font-bold' => $c->merchant_unread > 0, 'font-semibold' => ! $c->merchant_unread])>{{ $c->counterpart() }}</span>
                        @if ($c->order)<span class="badge shrink-0" dir="ltr">#{{ $c->order->number }}</span>@endif
                        @if ($c->status === 'closed')<span class="badge shrink-0">{{ __('مغلقة') }}</span>@elseif ($c->last_sender === 'customer')<span class="badge shrink-0 border-slate-900 dark:border-white">{{ __('بانتظار الرد') }}</span>@endif
                        <span class="ms-auto shrink-0 text-xs tabular-nums text-slate-500">{{ $when($c->last_message_at) }}</span>
                    </span>
                    <span class="mt-0.5 block truncate text-sm">{{ $c->subject }}</span>
                    <span class="mt-0.5 flex items-center gap-2 text-xs text-slate-500">
                        <span class="min-w-0 flex-1 truncate">@if ($last?->sender === 'merchant'){{ __('أنت:') }} @endif{{ $last?->body ? \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $last->body), 110) : ($last?->attachments ? __('مرفق') : '') }}</span>
                        @if ($c->assignee)<span class="shrink-0">{{ $c->assignee->name }}</span>@endif
                        @if ($c->merchant_unread > 0)<span class="grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-slate-900 px-1.5 text-[11px] font-bold tabular-nums text-white dark:bg-white dark:text-slate-900" aria-label="{{ __('غير مقروءة: :n', ['n' => $c->merchant_unread]) }}">{{ $c->merchant_unread }}</span>@endif
                    </span>
                </span>
            </a>
        @empty
            <div class="px-6 py-14 text-center">
                <svg class="mx-auto h-12 w-12 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/><path d="M8 10h8M8 14h5"/></svg>
                <div class="mt-3 font-semibold">{{ match ($tab) { 'waiting' => __('لا توجد رسائل بانتظار ردك'), 'mine' => __('لا توجد محادثات مسندة إليك'), 'closed' => __('لا توجد محادثات مغلقة'), default => __('لا توجد محادثات بعد') } }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ $settings['store_button'] ? __('تظهر هنا رسائل العملاء من زر «تواصل معنا» في المتجر ومن صفحة تتبع الطلب. ويمكنك بدء محادثة مع عميل من «محادثة جديدة».') : __('زر «تواصل معنا» مخفي في المتجر. أظهره من «الإعدادات» ليراسلك العملاء.') }}</p>
            </div>
        @endforelse
    </div>
    <div class="mt-3">{{ $conversations->links() }}</div>

    {{-- محادثة جديدة: العميل من الطلب أو ملفه، وإلا برقم جواله --}}
    <x-form-dialog id="dlg-conv" :label="__('محادثة')" :action="route('inbox.store')" :title="__('محادثة جديدة مع عميل')" :submit="__('إرسال')" multipart wide>
        @if ($prefill)
            <input type="hidden" name="order" value="{{ $prefill['order'] }}"><input type="hidden" name="party" value="{{ $prefill['party'] }}">
            <div class="sm:col-span-2"><div class="label">{{ __('العميل') }}</div><div class="rounded-xl border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">{{ $prefill['label'] }}</div></div>
        @else
            <div class="sm:col-span-2"><label class="label" for="cv-phone">{{ __('جوال العميل') }}</label><input id="cv-phone" name="phone" class="input" dir="ltr" inputmode="tel" maxlength="20" required placeholder="05xxxxxxxx">
                <p class="mt-1 text-xs text-slate-500">{{ __('العميل المسجل بهذا الجوال في عملائك. ومن صفحة الطلب أو العميل يُختار تلقائيًا.') }}</p></div>
        @endif
        <div class="sm:col-span-2"><label class="label" for="cv-subject">{{ __('الموضوع') }}</label><input id="cv-subject" name="subject" class="input" maxlength="160" required value="{{ $prefill['subject'] ?? '' }}"></div>
        <div class="sm:col-span-2"><label class="label" for="cv-body">{{ __('الرسالة') }}</label><textarea id="cv-body" name="body" class="input min-h-28" maxlength="5000" required></textarea></div>
        <div class="sm:col-span-2"><label class="label" for="cv-files">{{ __('مرفقات (اختياري)') }}</label><input id="cv-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
            <p class="mt-1 text-xs text-slate-500">{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => Messaging::MAX_FILES, 'mb' => 5]) }}</p></div>
    </x-form-dialog>

    {{-- الردود الجاهزة --}}
    <dialog id="dlg-templates" class="m-auto w-full max-w-xl rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
            <div><h3 class="text-lg font-bold">{{ __('الردود الجاهزة') }}</h3><p class="text-xs text-slate-500">{{ __('تظهر فوق مربع الرد. :name اسم العميل، و:order رقم الطلب، و:store اسم المتجر.', ['name' => '{name}', 'order' => '{order}', 'store' => '{store}']) }}</p></div>
            <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
        </div>
        <ul class="max-h-[60vh] divide-y divide-slate-100 overflow-y-auto px-6 dark:divide-slate-800">
            @forelse ($templates as $t)
                <li class="flex items-start gap-3 py-3">
                    <div class="min-w-0 flex-1"><div class="font-semibold">{{ $t->title }}</div><div class="line-clamp-2 text-sm text-slate-500">{{ $t->body }}</div></div>
                    @can('inbox.edit')<button type="button" class="act" onclick="openForm('dlg-tpl', {{ json_encode(['title' => $t->title, 'body' => $t->body]) }}, '{{ route('inbox.templates.update', $t) }}')">{{ __('تعديل') }}</button>@endcan
                    @can('inbox.delete')<form method="POST" action="{{ route('inbox.templates.destroy', $t) }}" onsubmit="return confirm(__('حذف الرد الجاهز؟'))">@csrf @method('DELETE')<button class="act text-rose-600">{{ __('حذف') }}</button></form>@endcan
                </li>
            @empty
                <li class="py-8 text-center text-sm text-slate-500">{{ __('لا توجد ردود جاهزة. أضف الردود التي تكررها كثيرًا، مثل «شكرًا لتواصلك» أو «طلبك في الطريق».') }}</li>
            @endforelse
        </ul>
        @can('inbox.create')<div class="border-t border-slate-200 px-6 py-3 dark:border-slate-800"><button type="button" class="btn btn-primary" onclick="openForm('dlg-tpl')">+ {{ __('رد جاهز') }}</button></div>@endcan
    </dialog>
    <x-form-dialog id="dlg-tpl" :label="__('رد جاهز')" :action="route('inbox.templates.store')">
        <div class="sm:col-span-2"><label class="label" for="tp-title">{{ __('العنوان') }}</label><input id="tp-title" name="title" class="input" maxlength="80" required placeholder="{{ __('مثل: الطلب في الطريق') }}"></div>
        <div class="sm:col-span-2"><label class="label" for="tp-body">{{ __('النص') }}</label><textarea id="tp-body" name="body" class="input min-h-28" maxlength="2000" required placeholder="{{ __('أهلًا {name}، طلبك {order} في الطريق إليك.') }}"></textarea></div>
    </x-form-dialog>

    {{-- الإعدادات --}}
    <x-form-dialog id="dlg-msg-settings" :label="__('إعدادات المراسلة')" :title="__('إعدادات المراسلة')" :action="route('inbox.settings')">
        <label class="flex items-start gap-3 sm:col-span-2"><input type="hidden" name="store_button" value="0"><input type="checkbox" name="store_button" value="1" class="mt-1">
            <span><span class="font-semibold">{{ __('زر «تواصل معنا» في المتجر') }}</span><span class="block text-xs text-slate-500">{{ __('في حساب العميل وصفحة تتبع الطلب. عند إخفائه لا يبدأ العميل محادثة جديدة.') }}</span></span></label>
        <div class="sm:col-span-2"><label class="label" for="ms-notify">{{ __('إبلاغ العميل بالرد') }}</label>
            <select id="ms-notify" name="notify" class="input" required>@foreach (Messaging::NOTIFY as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select>
            <p class="mt-1 text-xs text-slate-500">{{ __('يُرسل مع أول رد لم يقرأه العميل فقط، برابط المحادثة. والرسالة النصية تحتاج مزوّدًا مفعّلًا في المنصة.') }}</p></div>
        <div class="sm:col-span-2"><label class="label" for="ms-auto">{{ __('الرد الآلي (اختياري)') }}</label><textarea id="ms-auto" name="auto_reply" class="input min-h-20" maxlength="1000" placeholder="{{ __('شكرًا لتواصلك، نرد عادة خلال ساعة في أوقات العمل.') }}"></textarea>
            <p class="mt-1 text-xs text-slate-500">{{ __('يصل العميل فور بدئه محادثة جديدة.') }}</p></div>
    </x-form-dialog>

    @if ($prefill)
        <script>addEventListener('DOMContentLoaded', () => openForm('dlg-conv', {{ Js::from(['subject' => $prefill['subject'], 'order' => $prefill['order'], 'party' => $prefill['party']]) }}));</script>
    @endif
</x-layouts.app>
