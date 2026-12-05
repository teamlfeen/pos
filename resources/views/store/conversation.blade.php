{{-- محادثة العميل مع المتجر (TAS-2916): برابطها السري دون دخول، أو بدء رسالة جديدة عن طلب ($c = null) --}}
@extends('store.layout')
@section('title', ($c ? $c->subject : __('تواصل مع المتجر')).' — '.$store->title())
@section('og')<meta name="robots" content="noindex">@endsection
@php $tz = config('app.display_timezone'); @endphp

@section('content')
    <div class="mx-auto max-w-3xl">
        <nav class="mb-4 flex flex-wrap items-center gap-1.5 text-sm text-slate-600 dark:text-slate-300" aria-label="{{ __('مسار التنقل') }}">
            <a href="{{ $store->url() }}" class="hover:underline">{{ __('الرئيسية') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>
            @if ($customer)<a href="{{ \App\Support\StoreDomain::route('store.messages', $store->slug) }}" class="hover:underline">{{ __('رسائلي') }}</a><span aria-hidden="true" class="rtl:rotate-180">›</span>@endif
            <span class="font-semibold text-slate-900 dark:text-white">{{ $c ? $c->subject : __('تواصل مع المتجر') }}</span>
        </nav>

        <div class="card mb-3 flex flex-wrap items-center gap-3 !px-5 !py-4">
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-xl font-bold">{{ $c ? $c->subject : __('تواصل مع :store', ['store' => $store->title()]) }}</h1>
                <p class="mt-0.5 text-sm text-slate-500">
                    @if ($order)<a href="{{ \App\Support\StoreDomain::route('store.track', $order->public_token) }}" class="underline-offset-4 hover:underline">{{ __('الطلب #:n', ['n' => $order->number]) }}</a> · @endif
                    @if ($c){{ $c->isOpen() ? __('مفتوحة') : __('مغلقة، ورسالتك تعيد فتحها') }}@else{{ __('اكتب سؤالك عن الطلب، ونرد عليك هنا.') }}@endif
                </p>
            </div>
        </div>

        @if ($c)
            <div class="card mb-3 !p-4 sm:!p-5">
                @include('partials.chat-thread', [
                    'messages' => $c->messages, 'me' => 'customer',
                    'file' => fn ($m, $n) => \App\Support\StoreDomain::route('store.conversation.file', [$c->access_token, $m->id, $n]),
                    'names' => fn ($m) => $m->sender === 'customer' ? __('أنت') : $store->title(),
                ])
            </div>
            @include('partials.chat-composer', ['action' => route('store.conversation.reply', $c->access_token, false)]) {{-- نسبي: يُرسل إلى نطاق الصفحة نفسه فلا تنتهي الجلسة (419) --}}
            <p class="mt-2 text-center text-xs text-slate-500">{{ __('احفظ رابط هذه الصفحة لتعود إلى المحادثة. ويصلك رابطها مع كل رد جديد.') }}</p>
            <script>addEventListener('DOMContentLoaded', () => document.getElementById('end')?.scrollIntoView({ block: 'end' }));</script>
        @else
            <form method="POST" action="{{ \App\Support\StoreDomain::route('store.order-contact.store', $order->public_token) }}" enctype="multipart/form-data" class="card space-y-3 !p-5">
                @csrf
                <div><label class="label" for="oc-subject">{{ __('الموضوع') }}</label><input id="oc-subject" name="subject" class="input" maxlength="160" value="{{ old('subject', __('بخصوص طلبي #:n', ['n' => $order->number])) }}"></div>
                <div><label class="label" for="oc-body">{{ __('رسالتك') }}</label><textarea id="oc-body" name="body" class="input min-h-32" maxlength="5000" required placeholder="{{ __('مثل: أريد تغيير موعد التوصيل') }}">{{ old('body') }}</textarea>
                    @error('body')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="oc-files">{{ __('مرفقات (اختياري)') }}</label><input id="oc-files" type="file" name="files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf" class="input">
                    @error('files.*')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500">{{ __('صور أو PDF، حتى :n ملفات و:mb ميجابايت لكل ملف', ['n' => \App\Services\Messaging::MAX_FILES, 'mb' => 5]) }}</p></div>
                <div class="flex justify-end"><button class="btn btn-primary">{{ __('إرسال') }}</button></div>
            </form>
        @endif
    </div>
@endsection
