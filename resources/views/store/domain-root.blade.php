{{-- جذر النطاق الخاص حين تُطلب وسوم التحقق (TAS-3281): المنصات تقرأ الوسم من الصفحة الرئيسية نفسها، والزائر يُنقل فورًا إلى صفحته --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.domain-verify-meta', ['est' => $est])
    <link rel="canonical" href="{{ $to }}">
    <meta http-equiv="refresh" content="0;url={{ $to }}">
    <title>{{ request()->getHost() }}</title>
</head>
<body><a href="{{ $to }}">{{ request()->getHost() }}</a></body>
</html>
