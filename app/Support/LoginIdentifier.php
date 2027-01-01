<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * حقل الدخول الموحّد «رقم الجوال أو البريد الإلكتروني» (TAS-3644): بدل تبويبَي البريد والجوال،
 * يُعرف النوع من المكتوب نفسه — أرقام فقط (مع + والمسافات والشرطات) = جوال، وغير ذلك = بريد.
 * يحوّله الخادم إلى via وemail أو phone كما كانت التبويبات ترسلها، فلا يعتمد الدخول على السكربت.
 */
final class LoginIdentifier
{
    public static function kind(string $value): string
    {
        return preg_match('/^[\d\s+()\-٠-٩۰-۹]+$/u', trim($value)) ? 'phone' : 'email';
    }

    public static function apply(Request $request): void
    {
        if (! $request->filled('identifier')) {
            return;
        }
        $value = trim((string) $request->input('identifier'));
        $via = self::kind($value);
        $request->merge(['via' => $via, $via => $value]);
    }
}
