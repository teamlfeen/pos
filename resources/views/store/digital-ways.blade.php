{{-- كيف يصل المنتج الرقمي للعميل (TAS-3561): الطرق التي تعمل فعلًا فقط. $mark = ✓ لقائمة المزايا --}}
@php $mark = $mark ?? ''; @endphp
<li data-digital-way="page">{{ $mark }}{{ $digital['kind'] === 'file' ? __('ملف يصلك فور تأكيد الدفع في صفحة الطلب وفي «مشترياتي الرقمية»') : ($digital['kind'] === 'license' ? __('مفتاح الترخيص يصلك فور تأكيد الدفع في صفحة الطلب وفي «مشترياتي الرقمية»') : __('الرمز يصلك فور تأكيد الدفع في صفحة الطلب وفي «مشترياتي الرقمية»')) }}</li>
@if (in_array('email', $digital['ways'], true))<li data-digital-way="email">{{ $mark }}{{ __('يصل كذلك إلى بريدك الإلكتروني المسجل في حسابك') }}</li>@endif
@if (in_array('whatsapp', $digital['ways'], true))<li data-digital-way="whatsapp">{{ $mark }}{{ __('يرسله المتجر كذلك إلى واتساب على رقم جوالك') }}</li>@endif
@if ($digital['kind'] === 'file' && ($full ?? false))<li>{{ $mark }}{{ __('رابط التحميل صالح :d أيام، ويُحمَّل :n مرات.', ['d' => $digital['days'], 'n' => $digital['downloads']]) }}</li>@endif
