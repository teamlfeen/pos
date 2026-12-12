{{-- أزرار الإضافة إلى محفظة الجوال: تظهر المنصة المضبوطة مفاتيحها فقط، وزر محفظة الجهاز وحدها من الخادم (BUG-3859، ‏App\Wallet\Device):
     Apple على iPhone وiPad، وGoogle على أندرويد (ومنه بوضع سطح المكتب)، والاثنان على الحاسب، و«جهاز آخر؟» يُظهر الزر المخفي --}}
@php($apple = \App\Wallet\ApplePass::enabled())
@php($google = \App\Wallet\GoogleWallet::enabled())
@if ($apple || $google)
    @php($os = \App\Wallet\Device::wallet())
    @php($only = $apple && $google && in_array($os, ['apple', 'google'], true) ? $os : null)
    <div class="grid gap-2" data-wallet-buttons @if ($only) data-wallet-os="{{ $only }}" @endif>
        @if ($apple)
            <a href="{{ \App\Support\StoreDomain::route('wallet.apple', $pass->serial) }}" data-wallet="apple" @class(['items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-black px-3 py-3 text-sm font-semibold text-white ring-1 ring-white/20', $only === 'google' ? 'hidden' : 'flex'])>
                <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16.37 12.6c-.02-2.2 1.8-3.26 1.88-3.31-1.03-1.5-2.62-1.7-3.18-1.73-1.35-.14-2.64.8-3.33.8-.69 0-1.74-.78-2.87-.76-1.47.02-2.83.86-3.6 2.18-1.53 2.66-.39 6.6 1.1 8.75.73 1.05 1.6 2.24 2.73 2.2 1.1-.05 1.51-.71 2.84-.71 1.32 0 1.7.71 2.86.69 1.18-.02 1.93-1.07 2.65-2.13.84-1.22 1.18-2.4 1.2-2.46-.03-.01-2.3-.88-2.33-3.5zM14.2 6.13c.6-.73 1.01-1.75.9-2.76-.87.04-1.92.58-2.54 1.31-.56.64-1.05 1.68-.92 2.67.97.08 1.96-.49 2.56-1.22z"/></svg>
                <span>{{ __('أضف إلى Apple Wallet') }}</span>
            </a>
        @endif
        @if ($google)
            <a href="{{ \App\Support\StoreDomain::route('wallet.google', $pass->serial) }}" data-wallet="google" @class(['items-center justify-center gap-2 whitespace-nowrap rounded-xl bg-black px-3 py-3 text-sm font-semibold text-white ring-1 ring-white/20', $only === 'apple' ? 'hidden' : 'flex'])>
                <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M21.35 11.1H12v2.98h5.38c-.24 1.38-1.65 4.04-5.38 4.04-3.24 0-5.88-2.68-5.88-5.98S8.76 6.16 12 6.16c1.84 0 3.08.79 3.78 1.46l2.58-2.48C16.7 3.6 14.56 2.67 12 2.67 6.84 2.67 2.67 6.84 2.67 12S6.84 21.33 12 21.33c5.39 0 8.96-3.79 8.96-9.12 0-.61-.07-1.08-.15-1.55z"/></svg>
                <span>{{ __('أضف إلى Google Wallet') }}</span>
            </a>
        @endif
        @if ($apple && $google)
            <button type="button" data-wallet-more @class(['text-xs text-slate-500 underline-offset-2 hover:underline', 'hidden' => ! $only])>{{ __('جهاز آخر؟ اعرض المحفظتين') }}</button>
        @endif
    </div>
    <script>
        (() => {
            // iPad بوضع سطح المكتب يرسل وكيل الماك فلا يميّزه الخادم: الماك مع اللمس iPad
            const box = document.currentScript.previousElementSibling;
            if (!box.dataset.walletOs && /Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 0 && box.querySelector('[data-wallet-more]')) {
                box.querySelector('[data-wallet="google"]').classList.replace('flex', 'hidden');
                box.querySelector('[data-wallet-more]').classList.remove('hidden');
            }
            box.querySelector('[data-wallet-more]')?.addEventListener('click', (e) => {
                box.querySelectorAll('[data-wallet].hidden').forEach((a) => a.classList.replace('hidden', 'flex'));
                e.currentTarget.remove();
            });
        })();
    </script>
@endif
