@php
    $name = $est?->displayBrand() ?? $account->from_name;
    $digital ??= [];
    $logo ??= null;
    // العربية إذا غلبت حروفها على اللاتينية (الشرطة أو اسم المتجر لا يقلبان رسالة إنجليزية)
    $head = mb_substr($message->body, 0, 200);
    $rtl = preg_match_all('/\p{Arabic}/u', $head) > preg_match_all('/[A-Za-z]/', $head);
    // الاتجاه على كل عنصر (Gmail يحذف dir من html وbody)
    $dir = $rtl ? 'rtl' : 'ltr';
    $align = $rtl ? 'right' : 'left';
    $files = collect($message->attachments)->reject(fn ($f) => ($f['type'] ?? null) === 'digital')->pluck('name')
        ->merge(collect($digital)->pluck('file.name')->filter());
@endphp
<!DOCTYPE html>
<html lang="{{ $rtl ? 'ar' : 'en' }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $message->subject }}</title>
</head>
<body dir="{{ $dir }}" style="margin:0;padding:0;background:#f4f4f5;font-family:Tahoma,Arial,sans-serif;color:#18181b;direction:{{ $dir }};">
    <table role="presentation" dir="{{ $dir }}" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;direction:{{ $dir }};">
        <tr><td align="center">
            <table role="presentation" dir="{{ $dir }}" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;direction:{{ $dir }};">
                <tr><td dir="{{ $dir }}" align="center" style="padding:22px 24px 18px;border-bottom:1px solid #e4e4e7;text-align:center;direction:{{ $dir }};">
                    @if ($logo)
                        <img src="{{ $logo }}" alt="{{ $name }}" height="56" style="display:block;margin:0 auto;height:56px;max-width:220px;border:0;">
                        <div style="margin-top:8px;font-size:14px;font-weight:bold;color:#52525b;">{{ $name }}</div>
                    @else
                        <div style="font-size:18px;font-weight:bold;">{{ $name }}</div>
                    @endif
                </td></tr>
                <tr><td dir="{{ $dir }}" style="padding:24px;font-size:15px;line-height:1.8;text-align:{{ $align }};direction:{{ $dir }};">
                    @if ($digital)
                        <div style="font-size:18px;font-weight:bold;margin-bottom:6px;">{{ $message->subject }}</div>
                    @endif
                    <div dir="{{ $dir }}">{!! nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#18181b;word-break:break-all;">$1</a>', e($message->body))) !!}</div>
                    @foreach ($digital as $item)
                        <table role="presentation" dir="{{ $dir }}" width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;border:1px solid #e4e4e7;border-radius:10px;direction:{{ $dir }};">
                            <tr><td dir="{{ $dir }}" style="padding:14px 16px;text-align:{{ $align }};">
                                <div style="font-weight:bold;font-size:15px;">{{ $item['name'] }}</div>
                                @if ($item['secret'] !== null)
                                    <div style="margin-top:4px;font-size:13px;color:#52525b;">{{ __('الرمز') }}</div>
                                    <div dir="ltr" style="margin-top:4px;padding:10px 12px;background:#f4f4f5;border-radius:8px;font-family:Consolas,Menlo,monospace;font-size:18px;font-weight:bold;letter-spacing:1px;text-align:center;direction:ltr;word-break:break-all;">{{ $item['secret'] }}</div>
                                @elseif ($item['file'])
                                    <div style="margin-top:4px;font-size:13px;color:#52525b;">📎 {{ __('الملف مرفق بهذه الرسالة') }}</div>
                                @elseif ($item['url'])
                                    <a href="{{ $item['url'] }}" style="display:inline-block;margin-top:8px;padding:9px 18px;background:#18181b;color:#ffffff;border-radius:8px;text-decoration:none;font-size:14px;font-weight:bold;">{{ __('تحميل الملف') }}</a>
                                @endif
                            </td></tr>
                        </table>
                    @endforeach
                    @if ($digital)
                        <div style="margin-top:16px;font-size:13px;color:#52525b;">{{ __('احتفظ بهذه الرسالة، ولا تشارك الرمز مع أحد.') }}</div>
                    @endif
                    @if ($account->signature)
                        <div style="margin-top:20px;padding-top:12px;border-top:1px solid #e4e4e7;color:#52525b;font-size:13px;">{!! nl2br(e($account->signature)) !!}</div>
                    @endif
                </td></tr>
                @if ($files->isNotEmpty() && ! $digital)
                    <tr><td dir="{{ $dir }}" style="padding:0 24px 20px;font-size:13px;color:#52525b;text-align:{{ $align }};">📎 {{ $files->implode('، ') }}</td></tr>
                @endif
            </table>
            <div dir="{{ $dir }}" style="max-width:600px;padding:12px;font-size:12px;color:#71717a;text-align:center;">{{ $name }}@if ($est?->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif</div>
        </td></tr>
    </table>
</body>
</html>
