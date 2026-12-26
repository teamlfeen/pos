<x-signup-shell step="password" :req="$req" :heading="__('عيّن كلمة المرور')" :subheading="__('تدخل بها إلى :store بالبريد :email.', ['store' => $req->store_name, 'email' => $req->email])">
    <form method="POST" action="{{ route('signup.password.save') }}" class="grid gap-5" novalidate>
        @csrf
        <input type="email" name="email" value="{{ $req->email }}" autocomplete="username" class="hidden" readonly tabindex="-1" aria-hidden="true">
        @foreach (['password' => 'كلمة المرور', 'password_confirmation' => 'تأكيد كلمة المرور'] as $name => $label)
            <div>
                <label class="label" for="{{ $name }}">{{ __($label) }}</label>
                <input id="{{ $name }}" name="{{ $name }}" type="password" autocomplete="new-password" dir="ltr" required @if ($loop->first) autofocus @endif
                    @class(['input py-2.5', 'border-red-500' => $errors->has('password')])>
                @if ($loop->first)
                    @error('password')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    <p class="mt-1 text-xs text-slate-500">{{ __('8 أحرف على الأقل، فيها حروف وأرقام.') }}</p>
                @endif
            </div>
        @endforeach
        <button class="btn btn-primary w-full py-3">{{ __('حفظ ومتابعة') }}</button>
    </form>
</x-signup-shell>
