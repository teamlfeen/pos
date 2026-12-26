{{-- بطاقات التسليم الرقمي (TAS-2775): الرمز أو الترخيص خلف زر «إظهار»، والملف برابط موقّع لعشر دقائق --}}
{{-- $inline = false (صفحات المتجر بنطاقه): زر يفتح صفحة التسليم بدل الإظهار والتحميل هنا --}}
@php $tz = config('app.display_timezone'); $inline ??= true; @endphp
<div class="space-y-3" data-digital-items>
    @foreach ($rows as $d)
        @php $link = $d->canDownload() ? \Illuminate\Support\Facades\URL::temporarySignedRoute('digital.download', now()->addMinutes(10), ['token' => $d->token]) : null; @endphp
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900" data-delivery="{{ $d->token }}">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div class="min-w-0">
                    <div class="font-bold">{{ $d->product->label() }}</div>
                    <div class="mt-0.5 text-xs text-slate-500">{{ __(\App\Services\DigitalGoods::KINDS[$d->kind] ?? $d->kind) }}@if ($d->kind === 'file' && ($d->product->digital['file_name'] ?? null)) · <bdi dir="ltr">{{ $d->product->digital['file_name'] }}</bdi>@endif</div>
                </div>
                <span class="badge shrink-0">{{ $d->statusLabel() }}</span>
            </div>
            @if (! $inline)
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                    <span>{{ $d->created_at->timezone($tz)->format('Y-m-d') }}@if ($d->order) · {{ __('طلب :n', ['n' => $d->order->number]) }}@elseif ($d->invoice) · {{ __('فاتورة :n', ['n' => $d->invoice->number]) }}@endif</span>
                    {{-- BUG-5113: الملف يُحمَّل مباشرة (صفحة التسليم تحوّل إلى الرابط الموقّع على نطاقها)، والرمز يُعرض في صفحته --}}
                    {{-- TAS-3960: المنتج الذي تسمح سياسته بالاسترجاع يُطلب استرجاعه من صفحة طلبه --}}
                    @if ($d->order && ! $d->isRevoked() && \App\Services\DigitalRefunds::policy($d->product)['mode'] !== 'none' && ! \App\Models\DigitalRefundRequest::where('online_order_id', $d->online_order_id)->exists())<a href="{{ \App\Support\StoreDomain::route('store.track', $d->order->public_token) }}#refund" class="underline" data-refund-link>{{ __('طلب استرجاع') }}</a>@endif
                    @unless ($d->isRevoked())<a href="{{ $d->url() }}{{ $d->kind === 'file' && $d->canDownload() ? '?download=1' : '' }}" class="btn btn-primary !py-1.5 text-sm" data-open>{{ $d->kind === 'file' ? __('تحميل') : __('عرض الرمز') }}</a>@endunless
                </div>
            @elseif ($d->isRevoked())
                <p class="mt-3 text-sm text-slate-500">{{ __('أُلغي هذا التسليم') }}@if ($d->revoke_reason) — {{ $d->revoke_reason }}@endif</p>
            @elseif ($d->kind === 'file')
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    @if ($link)<a href="{{ $link }}" class="btn btn-primary" data-download>{{ __('تحميل') }}@if ($d->product->digital['file_size'] ?? null) <span class="text-xs opacity-75">({{ \App\Services\DigitalGoods::size($d->product->digital['file_size']) }})</span>@endif</a>@endif
                    <span class="text-xs text-slate-500">
                        @if ($d->max_downloads){{ __('المتبقي :n من :max تحميلات', ['n' => $d->downloadsLeft(), 'max' => $d->max_downloads]) }}@endif
                        @if ($d->expires_at) · {{ __('الرابط صالح حتى :date', ['date' => $d->expires_at->timezone($tz)->format('Y-m-d')]) }}@endif
                    </span>
                </div>
            @else
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    <code class="min-w-0 flex-1 rounded-xl bg-slate-100 px-3 py-2 text-center font-mono text-lg tracking-wider dark:bg-slate-800" dir="ltr" data-secret>•••• •••• ••••</code>
                    <button type="button" class="btn btn-primary" data-reveal="{{ route('digital.open', $d->token, false) }}">{{ __('إظهار الرمز') }}</button>
                    <button type="button" class="btn btn-ghost hidden" data-copy>{{ __('نسخ') }}</button>
                </div>
            @endif
            @if ($inline && ($d->product->digital['instructions'] ?? null))<p class="mt-3 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $d->product->digital['instructions'] }}</p>@endif
        </div>
    @endforeach
</div>
<script>
(() => {
    document.querySelectorAll('[data-reveal]').forEach(b => b.addEventListener('click', async () => {
        b.disabled = true;
        const res = await fetch(b.dataset.reveal, {method: 'POST', headers: {'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '', Accept: 'application/json'}}).catch(() => null);
        const data = res?.ok ? await res.json() : null;
        b.disabled = false;
        if (!data?.secret) { (window.toast || alert)(__('تعذّر إظهار الرمز، أعد المحاولة.'), 'error'); return; }
        const box = b.closest('[data-delivery]');
        box.querySelector('[data-secret]').textContent = data.secret;
        b.classList.add('hidden');
        const copy = box.querySelector('[data-copy]');
        copy.classList.remove('hidden');
        copy.onclick = () => navigator.clipboard?.writeText(data.secret).then(() => { copy.textContent = __('نُسخ'); });
    }));
})();
</script>
