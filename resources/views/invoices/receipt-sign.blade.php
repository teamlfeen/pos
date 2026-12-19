@php $tz = config('app.display_timezone'); $q = fn ($v) => \App\Support\InvoiceView::qty((float) $v); $items = $invoice->items->filter(fn ($i) => (float) $i->quantity > 0); @endphp
<x-layouts.app :title="__('توقيع استلام العميل')">
    <x-slot:actions>
        <a href="{{ route('invoices.show', $invoice) }}#receipt" class="btn btn-ghost">→ {{ __('الفاتورة') }}</a>
        <a href="{{ route('invoices.receipt', [$invoice, 'format' => 'a4']) }}" target="_blank" class="btn btn-ghost">{{ __('طباعة السند للتوقيع الورقي') }}</a>
    </x-slot:actions>
    <div class="mx-auto max-w-3xl space-y-4">
        <div class="card space-y-3">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div class="text-sm text-slate-500">{{ __('سند استلام بضاعة') }} · <bdi dir="ltr">{{ $receipt->number }}</bdi></div>
                    <div class="text-xl font-bold">{{ $invoice->buyer_name ?: __('عميل نقدي') }}</div>
                    <div class="text-sm text-slate-500">{{ __('الفاتورة') }} <bdi dir="ltr">{{ $invoice->number }}</bdi> · <bdi dir="ltr">{{ $invoice->issued_at->timezone($tz)->format('Y-m-d H:i') }}</bdi></div>
                </div>
                @php [$tone, $label] = $receipt->badge(); @endphp
                <span class="badge badge-{{ $tone }}">{{ $label }}</span>
            </div>
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($items as $it)
                    <li class="flex items-start justify-between gap-3 py-2">
                        <div class="min-w-0">
                            <div class="font-bold">{{ $it->name }}</div>
                            @if ($it->serials)<div class="text-xs text-slate-500" dir="ltr" style="text-align:start">SN: {{ implode(' · ', $it->serials) }}</div>@endif
                            @if ($it->hasWarranty())<div class="text-xs text-slate-500">{{ $it->warrantyText() }}</div>@endif
                        </div>
                        <div class="shrink-0 text-lg font-bold tabular-nums"><bdi dir="ltr">{{ $q($it->quantity) }}</bdi> <span class="text-sm font-normal text-slate-500">{{ $it->unit_name }}</span></div>
                    </li>
                @endforeach
            </ul>
            <p class="rounded-xl border border-slate-300 bg-slate-50 p-3 text-sm leading-7 dark:border-slate-700 dark:bg-slate-800/50">{{ $ack }}</p>
        </div>

        <form method="POST" action="{{ route('invoices.receipt.save', $invoice) }}" enctype="multipart/form-data" class="card space-y-4" id="receiptForm">
            @csrf
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="sm:col-span-3 md:col-span-1"><label class="label" for="rName">{{ __('اسم المستلم') }}</label><input id="rName" name="recipient_name" class="input" required maxlength="120" value="{{ old('recipient_name', $receipt->recipient_name ?? $invoice->party?->name) }}" autocomplete="off"></div>
                <div><label class="label" for="rId">{{ __('رقم الهوية') }}</label><input id="rId" name="recipient_id_number" class="input" maxlength="30" inputmode="numeric" dir="ltr" value="{{ old('recipient_id_number', $receipt->recipient_id_number) }}" autocomplete="off"></div>
                <div><label class="label" for="rPhone">{{ __('الجوال') }}</label><input id="rPhone" name="recipient_phone" class="input" maxlength="20" inputmode="tel" dir="ltr" value="{{ old('recipient_phone', $receipt->recipient_phone ?? $invoice->party?->phone) }}" autocomplete="off"></div>
            </div>
            <div>
                <div class="mb-2 flex items-center justify-between gap-2">
                    <span class="label !mb-0">{{ __('توقيع المستلم') }}</span>
                    <button type="button" class="btn btn-ghost !px-3 !py-1 text-xs" id="sigClear">{{ __('مسح التوقيع') }}</button>
                </div>
                <canvas id="sigPad" class="block h-56 w-full touch-none rounded-xl border-2 border-dashed border-slate-300 bg-white dark:border-slate-600" aria-label="{{ __('وقّع هنا بإصبعك أو بالقلم') }}"></canvas>
                <p class="mt-1 text-xs text-slate-500">{{ __('وقّع هنا بإصبعك أو بالقلم') }}</p>
                <input type="hidden" name="signature" id="sigData">
            </div>
            <div class="rounded-xl border border-slate-200 p-3 dark:border-slate-800">
                <label class="label" for="rPhoto">{{ __('أو ارفع صورة السند الورقي الموقّع') }}</label>
                <input id="rPhoto" type="file" name="photo" accept="image/*,application/pdf" capture="environment" class="input">
                <p class="mt-1 text-xs text-slate-500">{{ __('صورة أو PDF حتى 8 ميغابايت.') }}</p>
            </div>
            <div class="flex justify-end"><button class="btn btn-primary">{{ __('تأكيد الاستلام') }}</button></div>
        </form>
    </div>
    <script>
        (() => {
            const c = document.getElementById('sigPad'), ctx = c.getContext('2d');
            let drawn = false, last = null;
            const fit = () => {
                const r = c.getBoundingClientRect(), d = window.devicePixelRatio || 1, keep = drawn ? c.toDataURL() : null;
                c.width = r.width * d; c.height = r.height * d;
                ctx.setTransform(d, 0, 0, d, 0, 0);
                ctx.lineWidth = 2.4; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#000';
                if (keep) { const img = new Image(); img.onload = () => ctx.drawImage(img, 0, 0, r.width, r.height); img.src = keep; }
            };
            const at = e => { const r = c.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
            c.addEventListener('pointerdown', e => { c.setPointerCapture(e.pointerId); last = at(e); ctx.beginPath(); ctx.arc(last[0], last[1], 1.1, 0, 7); ctx.fill(); drawn = true; });
            c.addEventListener('pointermove', e => { if (!last) return; const p = at(e); ctx.beginPath(); ctx.moveTo(...last); ctx.lineTo(...p); ctx.stroke(); last = p; });
            ['pointerup', 'pointercancel', 'pointerleave'].forEach(t => c.addEventListener(t, () => { last = null; }));
            document.getElementById('sigClear').onclick = () => { ctx.clearRect(0, 0, c.width, c.height); drawn = false; };
            document.getElementById('receiptForm').addEventListener('submit', e => {
                document.getElementById('sigData').value = drawn ? c.toDataURL('image/png') : '';
                if (!drawn && !document.getElementById('rPhoto').files.length) { e.preventDefault(); window.toast(__('وقّع على الشاشة أو ارفع صورة السند الموقّع.'), 'warning'); }
            });
            fit(); addEventListener('resize', fit);
        })();
    </script>
</x-layouts.app>
