<?php

namespace App\Support;

use Illuminate\Notifications\DatabaseNotification;

/** نص إشعار الجرس بلغة القارئ الحالية (من i18n المحفوظ)، وإلا النص المحفوظ كما أُرسل (الإشعارات الأقدم وتحديثات الموظفين) */
class NotificationText
{
    public static function get(DatabaseNotification $n, string $field): string
    {
        return (string) ($n->data['i18n'][app()->getLocale()][$field] ?? $n->data[$field] ?? '');
    }
}
