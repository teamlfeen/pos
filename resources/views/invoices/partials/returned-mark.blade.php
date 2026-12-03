{{-- ختم «مرتجعة» على الفاتورة المطبوعة (طلب حسن 03/12): نص مائل شفاف فوق تعتيم خفيف، يتكرر في كل صفحة مطبوعة، وبلا تعتيم في الحراري لأن طابعته تطبع الرمادي نقاطًا. وفي PDF علامة mPDF المائية (InvoicePdf) --}}
@php $rs = $invoice->returnState(); @endphp
@if ($rs && ! $forPdf)
    <style>
        .returned-mark { position: absolute; inset: 0; z-index: 5; pointer-events: none; background: {{ $thermal ? 'none' : 'rgba(0, 0, 0, .045)' }}; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .returned-mark span { transform: rotate(-32deg); border: {{ $thermal ? 3 : 6 }}px solid rgba(0, 0, 0, .16); border-radius: {{ $thermal ? 8 : 16 }}px; padding: {{ $thermal ? '2px 12px' : '6px 34px' }}; color: rgba(0, 0, 0, .16); font-weight: 800; line-height: 1.15; text-align: center; white-space: nowrap; font-size: {{ $thermal ? 46 : 96 }}px; }
        .returned-mark small { display: block; font-size: .32em; letter-spacing: .25em; direction: ltr; }
        @media print { .returned-mark { position: fixed; -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
    <div class="returned-mark" data-returned-mark="{{ $rs }}" aria-hidden="true"><span>{{ $rs === 'full' ? 'مرتجعة' : 'مرتجعة جزئيًا' }}<small>{{ $rs === 'full' ? 'RETURNED' : 'PARTIALLY RETURNED' }}</small></span></div>
@endif
