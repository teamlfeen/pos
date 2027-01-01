{{-- رابط تذكير السلة المتروكة (TAS-2754): يعيد الأصناف إلى السلة في الجهاز (ويدمجها مع ما فيها) وكود الخصم، ثم يفتح السلة --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $store->name }}</title>
</head>
<body style="font-family: system-ui, sans-serif; display: grid; place-items: center; min-height: 90vh; color: #475569">
    <p>{{ __('جارٍ فتح سلتك…') }}</p>
    <script>
        (() => {
            const KEY = 'store.cart.' + @json($store->slug), XKEY = KEY + '.x';
            const json = k => { try { return JSON.parse(localStorage.getItem(k) || 'null') || {}; } catch { return {}; } };
            const cart = json(KEY), x = json(XKEY), items = @json((object) $items), extras = @json((object) $extras);
            Object.entries(items).forEach(([k, q]) => { cart[k] = Math.max(+cart[k] || 0, +q); });
            localStorage.setItem(KEY, JSON.stringify(cart));
            localStorage.setItem(XKEY, JSON.stringify(Object.assign(x, extras)));
            @if ($code) sessionStorage.setItem('store.promo.' + @json($store->slug), @json($code)); @endif
            location.replace(@json($to));
        })();
    </script>
    <noscript><a href="{{ $to }}">{{ __('افتح السلة') }}</a></noscript>
</body>
</html>
