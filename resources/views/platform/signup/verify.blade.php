{{-- صفحة «التحقق» (#130): رمز الجوال ورمز البريد في بطاقتين، وتعديل أي منهما في مكانه فيُرسل إليه رمز جديد --}}
@php
    $cards = [
        'phone' => [
            'title' => __('رقم الجوال'), 'value' => $req->phone, 'done' => $req->phone_verified_at !== null,
            'field' => 'code', 'action' => route('signup.phone.verify'), 'resend' => route('signup.phone.resend'), 'wait' => $phoneWait,
            'debug' => $debugCode, 'type' => 'tel', 'hint' => __('أرسلنا إليه رمزًا من 6 أرقام في رسالة نصية.'),
            'icon' => 'M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zM11 18h2',
        ],
        'email' => [
            'title' => __('البريد الإلكتروني'), 'value' => $req->email, 'done' => $req->email_verified_at !== null,
            'field' => 'email_code', 'action' => route('signup.email.verify'), 'resend' => route('signup.email.resend'), 'wait' => $emailWait,
            'debug' => $debugEmailCode, 'type' => 'email', 'hint' => __('أرسلنا إليه رمزًا من 6 أرقام، ومعه رابط يوثّقه من أي جهاز. إن لم تجد الرسالة فابحث في البريد غير المرغوب فيه.'),
            'icon' => 'M3 7l9 6 9-6M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z',
        ],
    ];
    $editing = old('field', $editing);
    $first = collect($cards)->search(fn ($c) => ! $c['done']);
@endphp
<x-signup-shell step="verify" :req="$req" :heading="__('التحقق')" :subheading="__('اكتب الرمزين اللذين أرسلناهما إلى جوالك وبريدك. يمكنك تعديل أي منهما من هنا.')">
    <div class="grid gap-4">
        @foreach ($cards as $key => $c)
            <section @class(['rounded-2xl border p-4 sm:p-5', 'border-slate-200 dark:border-slate-700' => ! $c['done'], 'border-emerald-300 bg-emerald-50/60 dark:border-emerald-900 dark:bg-emerald-950/30' => $c['done']]) data-verify="{{ $key }}">
                <div class="flex items-start gap-3">
                    <span @class(['grid size-10 shrink-0 place-items-center rounded-xl', 'bg-slate-100 dark:bg-slate-800' => ! $c['done'], 'bg-emerald-600 text-white' => $c['done']])>
                        @if ($c['done'])
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
                        @else
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $c['icon'] }}"/></svg>
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-slate-500">{{ $c['title'] }}</p>
                        <p class="truncate font-bold"><bdi dir="ltr">{{ $c['value'] }}</bdi></p>
                    </div>
                    @if ($c['done'])
                        <span class="shrink-0 text-sm font-semibold text-emerald-700 dark:text-emerald-400">{{ __('تم التحقق') }}</span>
                    @else
                        <button type="button" class="shrink-0 text-sm font-semibold underline underline-offset-4" data-edit-toggle="{{ $key }}" aria-expanded="{{ $editing === $key ? 'true' : 'false' }}">{{ $editing === $key ? __('إلغاء') : __('تعديل') }}</button>
                    @endif
                </div>

                @unless ($c['done'])
                    {{-- التعديل في مكانه --}}
                    <form method="POST" action="{{ route('signup.contact') }}" class="mt-4 grid gap-2" data-edit="{{ $key }}" @if ($editing !== $key) hidden @endif novalidate>
                        @csrf
                        <input type="hidden" name="field" value="{{ $key }}">
                        <label class="label" for="edit-{{ $key }}">{{ $key === 'phone' ? __('رقم الجوال الجديد') : __('البريد الجديد') }}</label>
                        <div class="flex gap-2">
                            <input id="edit-{{ $key }}" name="value" type="{{ $c['type'] }}" dir="ltr" value="{{ old('field') === $key ? old('value') : $c['value'] }}" required
                                @if ($key === 'phone') inputmode="numeric" maxlength="10" placeholder="05XXXXXXXX" autocomplete="tel" @else autocomplete="email" @endif
                                @class(['input flex-1 py-2.5', 'border-red-500' => old('field') === $key && $errors->has('value')])>
                            <button class="btn btn-primary shrink-0 px-5">{{ __('حفظ وإرسال رمز') }}</button>
                        </div>
                        @if (old('field') === $key)@error('value')<p class="text-sm text-red-600">{{ $message }}</p>@enderror @endif
                    </form>

                    <form method="POST" action="{{ $c['action'] }}" class="mt-4 grid gap-2" data-code-form="{{ $key }}" @if ($editing === $key) hidden @endif novalidate>
                        @csrf
                        <label class="label" for="{{ $c['field'] }}">{{ __('رمز التحقق') }}</label>
                        <div class="flex gap-2">
                            <input id="{{ $c['field'] }}" name="{{ $c['field'] }}" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required
                                @if ($key === $first && ! $editing) autofocus @endif
                                @class(['input min-w-0 flex-1 py-2.5 text-center text-xl font-bold tracking-[.4em]', 'border-red-500' => $errors->has($c['field'])])>
                            <button class="btn btn-primary shrink-0 px-5">{{ __('تحقق') }}</button>
                        </div>
                        @error($c['field'])<p class="text-sm text-red-600" role="alert">{{ $message }}</p>@enderror
                        <p class="text-xs leading-5 text-slate-500">{{ $c['hint'] }}</p>
                        @if ($c['debug'])<p class="text-xs text-slate-500" data-debug-{{ $key }}>{{ __('بيئة التجربة: الرمز :code', ['code' => $c['debug']]) }}</p>@endif
                        @if ($key === 'email' && $debugLink)<a href="{{ $debugLink }}" class="text-xs text-slate-500 underline" data-debug-link>{{ __('بيئة التجربة: فتح رابط التوثيق') }}</a>@endif
                    </form>
                    <form method="POST" action="{{ $c['resend'] }}" class="mt-2" data-code-form="{{ $key }}" @if ($editing === $key) hidden @endif>
                        @csrf
                        <button class="text-sm font-semibold underline underline-offset-4 disabled:cursor-not-allowed disabled:text-slate-400 disabled:no-underline" data-resend="{{ $c['wait'] }}" data-label="{{ __('إعادة إرسال الرمز') }}" data-wait-label="{{ __('إعادة الإرسال بعد :s ث') }}">{{ __('إعادة إرسال الرمز') }}</button>
                    </form>
                @endunless
            </section>
        @endforeach
        <p class="text-center text-sm text-slate-500">{{ __('بعد التحقق من الاثنين ننتقل بك إلى تعيين كلمة المرور.') }}</p>
        <a href="{{ route('signup', ['edit' => 1]) }}" class="text-center text-sm text-slate-500 underline underline-offset-4">{{ __('تعديل بيانات المتجر') }}</a>
    </div>
    @include('platform.signup._resend')
    <script>
        // «تعديل»: يبدّل بين نموذج الرمز ونموذج الرقم أو البريد الجديد في البطاقة نفسها
        document.querySelectorAll('[data-edit-toggle]').forEach((btn) => btn.addEventListener('click', () => {
            const key = btn.dataset.editToggle, edit = document.querySelector(`[data-edit="${key}"]`), open = edit.hidden;
            edit.hidden = !open;
            document.querySelectorAll(`[data-code-form="${key}"]`).forEach((f) => { f.hidden = open; });
            btn.setAttribute('aria-expanded', String(open));
            btn.textContent = open ? {{ \Illuminate\Support\Js::from(__('إلغاء')) }} : {{ \Illuminate\Support\Js::from(__('تعديل')) }};
            if (open) edit.querySelector('input[name="value"]').focus();
        }));
    </script>
</x-signup-shell>
