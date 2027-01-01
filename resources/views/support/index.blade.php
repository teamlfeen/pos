@php
    use App\Models\Conversation;
    use App\Services\Messaging;
    $tz = config('app.display_timezone');
@endphp
<x-layouts.app :title="__('دعم المنصة')">
    <x-slot:subtitle>{{ __('تذاكرك إلى فريق المنصة: مشكلة تقنية أو استفسار عن الاشتراك أو المدفوعات أو اقتراح، وتصلك الردود هنا وفي الإشعارات.') }}</x-slot:subtitle>
    <x-slot:actions>
        @can('support.create')<button type="button" class="btn btn-primary" onclick="openForm('dlg-ticket')">+ {{ __('تذكرة جديدة') }}</button>@endcan
    </x-slot:actions>

    <div class="mb-3 flex w-fit gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
        @foreach (['open' => 'المفتوحة', 'closed' => 'المغلقة'] as $k => $l)
            <a href="{{ route('support.index', ['status' => $k]) }}" @class(['whitespace-nowrap rounded-lg px-3 py-1', 'bg-white font-semibold shadow-sm dark:bg-slate-950' => $status === $k, 'text-slate-500' => $status !== $k])>{{ __($l) }} <span class="text-xs tabular-nums text-slate-400">{{ $counts[$k] ?? 0 }}</span></a>
        @endforeach
    </div>

    <div class="card divide-y divide-slate-100 !p-0 dark:divide-slate-800">
        @forelse ($tickets as $t)
            <a href="{{ route('support.show', $t) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/60" data-ticket="{{ $t->public_id }}">
                <span class="min-w-0 flex-1">
                    <span @class(['block truncate', 'font-bold' => $t->merchant_unread > 0, 'font-semibold' => ! $t->merchant_unread])>{{ $t->subject }}</span>
                    <span class="block truncate text-xs text-slate-500">{{ __(Conversation::CATEGORIES[$t->category] ?? 'أخرى') }} · {{ $t->creator?->name }} · <span dir="ltr">{{ $t->created_at->timezone($tz)->format('Y-m-d') }}</span></span>
                </span>
                @if ($t->isChat())<span class="badge">{{ __('محادثة') }}</span>@endif
                @if ($t->priority === 'urgent' || $t->priority === 'high')<span class="badge">{{ __(Conversation::PRIORITIES[$t->priority]) }}</span>@endif
                @if ($t->isOpen())
                    <span class="badge @if ($t->last_sender === 'platform') border-slate-900 dark:border-white @endif">{{ $t->last_sender === 'platform' ? __('رد فريق المنصة') : __('بانتظار فريق المنصة') }}</span>
                @endif
                @if ($t->merchant_unread > 0)<span class="grid h-5 min-w-5 place-items-center rounded-full bg-slate-900 px-1.5 text-[11px] font-bold tabular-nums text-white dark:bg-white dark:text-slate-900">{{ $t->merchant_unread }}</span>@endif
                <span class="w-20 shrink-0 text-end text-xs tabular-nums text-slate-500">{{ $t->last_message_at?->timezone($tz)->format('m-d H:i') }}</span>
            </a>
        @empty
            <div class="px-6 py-14 text-center">
                <svg class="mx-auto h-12 w-12 text-slate-300 dark:text-slate-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="M5.6 5.6l3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6"/></svg>
                <div class="mt-3 font-semibold">{{ $status === 'open' ? __('لا توجد تذاكر مفتوحة') : __('لا توجد تذاكر مغلقة') }}</div>
                <p class="mx-auto mt-1 max-w-md text-sm text-slate-500">{{ __('افتح تذكرة لفريق المنصة، وأرفق صورة الشاشة أو المستند لنفهم المشكلة أسرع.') }}</p>
            </div>
        @endforelse
    </div>
    <div class="mt-3">{{ $tickets->links() }}</div>

    <x-form-dialog id="dlg-ticket" :label="__('تذكرة')" :title="__('تذكرة جديدة لفريق المنصة')" :action="route('support.store')" :submit="__('إرسال التذكرة')" multipart wide>
        <div class="sm:col-span-2"><label class="label" for="tk-subject">{{ __('الموضوع') }}</label><input id="tk-subject" name="subject" class="input" maxlength="160" required placeholder="{{ __('مثل: لا تظهر فاتورة الشبكة في التقرير') }}"></div>
        <div><label class="label" for="tk-category">{{ __('التصنيف') }}</label><select id="tk-category" name="category" class="input" required>@foreach (Conversation::CATEGORIES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></div>
        <div><label class="label" for="tk-priority">{{ __('الأولوية') }}</label><select id="tk-priority" name="priority" class="input" required>@foreach (Conversation::PRIORITIES as $k => $l)<option value="{{ $k }}" @selected($k === 'normal')>{{ __($l) }}</option>@endforeach</select></div>
        <div class="sm:col-span-2"><label class="label" for="tk-body">{{ __('التفاصيل') }}</label><textarea id="tk-body" name="body" class="input min-h-32" maxlength="5000" required placeholder="{{ __('ماذا حدث، وأين، وما الذي توقعته؟') }}"></textarea></div>
        <div class="sm:col-span-2"><label class="label" for="tk-files">{{ __('مرفقات (اختياري)') }}</label><input id="tk-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
            <p class="mt-1 text-xs text-slate-500">{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => Messaging::MAX_FILES, 'mb' => 5]) }}</p></div>
    </x-form-dialog>
    @can('support.create')
        {{-- من زر المساعدة العائم (TAS-3634): ‎/support#new يفتح نافذة التذكرة مباشرة --}}
        <script>if (location.hash === '#new') addEventListener('DOMContentLoaded', () => { history.replaceState(null, '', location.pathname + location.search); openForm('dlg-ticket'); });</script>
    @endcan
</x-layouts.app>
