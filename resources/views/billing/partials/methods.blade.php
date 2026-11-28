{{-- اختيار وسيلة الدفع الإلكتروني وحفظ البطاقة للتجديد التلقائي (داخل نموذج يرسل إلى subscription.pay) --}}
@php
    $icons = [
        'mada' => '<span class="font-extrabold tracking-tight" dir="ltr">mada</span>',
        'card' => '<span class="font-extrabold italic" dir="ltr">VISA</span><span class="ms-1 inline-flex" aria-hidden="true"><span class="size-3 rounded-full bg-current opacity-80"></span><span class="-ms-1.5 size-3 rounded-full bg-current opacity-40"></span></span>',
        'applepay' => '<span class="font-bold" dir="ltr">Apple Pay</span>',
    ];
@endphp
<fieldset class="mt-4">
    <legend class="label">{{ __('وسيلة الدفع') }}</legend>
    <div class="mt-1 grid grid-cols-3 gap-2" data-methods>
        @foreach ($methods as $m)
            <label class="relative cursor-pointer">
                <input type="radio" name="method" value="{{ $m }}" class="peer sr-only" @checked($loop->first) data-can-save="{{ \App\Payments\HyperPay::canSave($m) ? 1 : 0 }}"
                       onchange="this.closest('form').querySelector('[data-save-card]')?.classList.toggle('opacity-50', this.dataset.canSave !== '1'); const c = this.closest('form').querySelector('[data-save-card] input'); if (c) c.disabled = this.dataset.canSave !== '1'">
                <span class="flex h-12 flex-col items-center justify-center rounded-xl border border-slate-300 text-sm peer-checked:border-slate-900 peer-checked:ring-1 peer-checked:ring-slate-900 peer-focus-visible:ring-2 dark:border-slate-700 dark:peer-checked:border-white dark:peer-checked:ring-white">
                    <span class="flex items-center">{!! $icons[$m] !!}</span>
                    <span class="sr-only">{{ __(\App\Models\OnlinePayment::METHODS[$m]) }}</span>
                </span>
            </label>
        @endforeach
    </div>
</fieldset>
<label class="mt-3 flex items-start gap-2 text-sm" data-save-card>
    <input type="checkbox" name="save_card" value="1" class="mt-1" checked>
    <span>{{ __('احفظ البطاقة للتجديد التلقائي') }}<span class="block text-xs text-slate-500">{{ __('يُخصم المبلغ نفسه عند نهاية كل مدة، وتوقفه متى شئت. Apple Pay يُدفع مرة واحدة.') }}</span></span>
</label>
