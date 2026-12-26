<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * حقول البريد (email و*_email): تُحذف حروف الاتجاه والمسافات الخفية (U+200E وأخواتها) التي تأتي مع النسخ من نص عربي،
 * فلا يُرفض عنوان صحيح ولا يُحفظ بحرف لا يُرى. مثل resources/js/input-clean.js للطلبات التي لا تمر بالسكربت (التطبيق والـ API)
 */
class CleanEmailInput extends TransformsRequest
{
    public const HIDDEN = '/[\s\x{00AD}\x{061C}\x{180E}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}]+/u';

    protected function transform($key, $value)
    {
        if (! is_string($value) || ! preg_match('/(^|[._])email$/i', (string) $key)) {
            return $value;
        }

        return preg_replace(self::HIDDEN, '', $value) ?? $value;
    }
}
