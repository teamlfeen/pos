{{-- حقول الدفعة ومرفقاتها (طرق الدفع TAS-2696) تحت الدفعة في الفاتورة وسجل الحركات: $m = CashMovement أو null --}}
@if ($m && ($m->details || $m->attachments->isNotEmpty()))
    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-500">
        @foreach (\App\Services\PaymentMethods::detailRows($m) as [$label, $value])<span>{{ $label }}: <bdi class="font-medium text-slate-700 dark:text-slate-300">{{ $value }}</bdi></span>@endforeach
        @foreach ($m->attachments as $a)<a href="{{ $a->url() }}" target="_blank" rel="noopener" data-preview="{{ str_starts_with((string) $a->mime, 'image/') ? 'image' : ($a->mime === 'application/pdf' ? 'pdf' : 'file') }}" data-preview-group="pay-{{ $m->id }}" data-preview-title="{{ $a->label() }}" data-preview-name="{{ $a->name }}" class="inline-flex items-center gap-1 font-medium text-slate-700 underline-offset-2 hover:underline dark:text-slate-300"><svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 11.5l-8.5 8.5a5 5 0 01-7-7l9-9a3.5 3.5 0 015 5l-9 9a2 2 0 01-3-3l8-8"/></svg>{{ $a->label() }}</a>@endforeach
    </div>
@endif
