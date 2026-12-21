@extends('store.layout')
@section('title', __('رسائلي').' — '.$store->title())
@section('og')<meta name="robots" content="noindex">@endsection
@php $tz = config('app.display_timezone'); @endphp

@section('content')
    <x-store.account :store="$store" :customer="$customer" active="messages" :title="__('رسائلي')" :subtitle="__('محادثاتك مع :store. نرد عليك هنا، ونبلغك برسالة عند الرد.', ['store' => $store->title()])" :has-digital="$hasDigital">
        <div class="mb-3 flex justify-end">
            <button type="button" class="btn btn-primary text-sm" onclick="document.getElementById('dlg-new-msg').showModal()">+ {{ __('رسالة جديدة') }}</button>
        </div>
        @if ($conversations->isEmpty())
            <div class="card py-14 text-center" data-messages-empty>
                <span class="mx-auto grid h-24 w-24 place-items-center rounded-full bg-slate-100 text-slate-400 dark:bg-slate-800"><svg class="h-11 w-11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/><path d="M8 10h8M8 14h5"/></svg></span>
                <div class="mt-4 text-lg font-bold">{{ __('لا توجد رسائل') }}</div>
                <p class="mx-auto mt-1 max-w-sm text-sm text-slate-500">{{ __('اسألنا عن منتج أو طلب، وأرفق صورة إن احتجت.') }}</p>
            </div>
        @else
            <div class="card divide-y divide-slate-100 !p-0 dark:divide-slate-800" data-messages>
                @foreach ($conversations as $c)
                    <a href="{{ \App\Support\StoreDomain::route('store.conversation', $c->access_token) }}" class="flex items-start gap-3 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center gap-2">
                                <span @class(['truncate', 'font-bold' => $c->other_unread > 0, 'font-semibold' => ! $c->other_unread])>{{ $c->subject }}</span>
                                @if ($c->order)<span class="badge shrink-0" dir="ltr">#{{ $c->order->number }}</span>@endif
                                <span class="ms-auto shrink-0 text-xs tabular-nums text-slate-500">{{ $c->last_message_at?->timezone($tz)->format('Y-m-d') }}</span>
                            </span>
                            <span class="mt-0.5 flex items-center gap-2 text-sm text-slate-500">
                                <span class="min-w-0 flex-1 truncate">@if ($c->latestMessage?->sender === 'customer'){{ __('أنت:') }} @endif{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', (string) $c->latestMessage?->body), 100) ?: __('مرفق') }}</span>
                                @if ($c->other_unread > 0)<span class="grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-brand-600 px-1.5 text-[11px] font-bold tabular-nums text-on-brand">{{ $c->other_unread }}</span>@elseif ($c->status === 'closed')<span class="shrink-0 text-xs">{{ __('مغلقة') }}</span>@endif
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>
            <div class="mt-3">{{ $conversations->links('pagination::tailwind') }}</div>
        @endif
    </x-store.account>

    <dialog id="dlg-new-msg" class="m-auto w-full max-w-lg rounded-2xl border border-slate-200 bg-white p-0 text-slate-800 shadow-2xl backdrop:bg-black/50 dark:border-slate-800 dark:bg-slate-900 dark:text-slate-100">
        <form method="POST" action="{{ \App\Support\StoreDomain::route('store.messages.store', $store->slug) }}" enctype="multipart/form-data" class="flex max-h-[90vh] flex-col">
            @csrf
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-5 py-4 dark:border-slate-800">
                <h2 class="text-lg font-bold">{{ __('رسالة جديدة إلى :store', ['store' => $store->title()]) }}</h2>
                <button type="button" class="grid size-8 place-items-center rounded-full text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800" onclick="this.closest('dialog').close()" aria-label="{{ __('إغلاق') }}">✕</button>
            </div>
            <div class="space-y-3 overflow-y-auto px-5 py-4">
                @if ($orders->isNotEmpty())
                    <div><label class="label" for="nm-order">{{ __('بخصوص طلب (اختياري)') }}</label>
                        <select id="nm-order" name="order" class="input"><option value="">{{ __('استفسار عام') }}</option>@foreach ($orders as $o)<option value="{{ $o->public_token }}">#{{ $o->number }} · {{ $o->created_at->timezone($tz)->format('Y-m-d') }}</option>@endforeach</select></div>
                @endif
                <div><label class="label" for="nm-subject">{{ __('الموضوع') }}</label><input id="nm-subject" name="subject" class="input" maxlength="160" placeholder="{{ __('مثل: استفسار عن المقاسات') }}"></div>
                <div><label class="label" for="nm-body">{{ __('رسالتك') }}</label><textarea id="nm-body" name="body" class="input min-h-28" maxlength="5000" required></textarea></div>
                <div><label class="label" for="nm-files">{{ __('مرفقات (اختياري)') }}</label><input id="nm-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
                    <p class="mt-1 text-xs text-slate-500">{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => \App\Services\Messaging::MAX_FILES, 'mb' => 5]) }}</p></div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 px-5 py-3 dark:border-slate-800">
                <button type="button" class="btn btn-ghost" onclick="this.closest('dialog').close()">{{ __('إلغاء') }}</button>
                <button class="btn btn-primary">{{ __('إرسال') }}</button>
            </div>
        </form>
    </dialog>
    @if ($errors->any())<script>addEventListener('DOMContentLoaded', () => document.getElementById('dlg-new-msg').showModal());</script>@endif
@endsection
