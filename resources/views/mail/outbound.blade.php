@php
    $name = $est?->brand_name ?: ($est?->name ?? $account->from_name);
    $logo = rescue(fn () => $est?->logoUrl(), null, false);
    $rtl = ! preg_match('/^[\x00-\x7F\s]*$/', mb_substr($message->body, 0, 200));
@endphp
<!DOCTYPE html>
<html lang="{{ $rtl ? 'ar' : 'en' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $message->subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Tahoma,Arial,sans-serif;color:#18181b;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #e4e4e7;border-radius:12px;">
                <tr><td style="padding:20px 24px;border-bottom:1px solid #e4e4e7;text-align:{{ $rtl ? 'right' : 'left' }};">
                    @if ($logo)<img src="{{ $logo }}" alt="{{ $name }}" height="40" style="height:40px;max-width:180px;vertical-align:middle;">@endif
                    <span style="font-size:16px;font-weight:bold;vertical-align:middle;{{ $logo ? ($rtl ? 'margin-right' : 'margin-left').':10px;' : '' }}">{{ $name }}</span>
                </td></tr>
                <tr><td style="padding:24px;font-size:15px;line-height:1.8;text-align:{{ $rtl ? 'right' : 'left' }};">
                    {!! nl2br(preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#18181b;word-break:break-all;">$1</a>', e($message->body))) !!}
                    @if ($account->signature)
                        <div style="margin-top:20px;padding-top:12px;border-top:1px solid #e4e4e7;color:#52525b;font-size:13px;">{!! nl2br(e($account->signature)) !!}</div>
                    @endif
                </td></tr>
                @if ($message->attachments)
                    <tr><td style="padding:0 24px 20px;font-size:13px;color:#52525b;text-align:{{ $rtl ? 'right' : 'left' }};">📎 {{ collect($message->attachments)->pluck('name')->implode('، ') }}</td></tr>
                @endif
            </table>
            <div style="max-width:600px;padding:12px;font-size:12px;color:#71717a;text-align:center;">{{ $name }}@if ($est?->vat_number) · {{ __('الرقم الضريبي') }} {{ $est->vat_number }}@endif</div>
        </td></tr>
    </table>
</body>
</html>
