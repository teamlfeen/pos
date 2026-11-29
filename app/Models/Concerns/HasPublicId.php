<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * معرّف عام عشوائي للروابط بدل الرقم المتسلسل (طلب حسن: لا تُخمَّن الروابط مثل /hr/employees/1).
 * الرقم يبقى المفتاح الداخلي للعلاقات، والروابط وAPI v1 تستخدم public_id.
 */
trait HasPublicId
{
    public const PUBLIC_ID_LENGTH = 20;

    public static function bootHasPublicId(): void
    {
        static::creating(function (Model $model) {
            if (static::hasPublicIdColumn($model)) {
                $model->public_id ??= static::newPublicId();
            }
        });
    }

    /** الترحيلات القديمة تنشئ سجلات قبل إضافة العمود؛ النتيجة الإيجابية فقط تُحفظ */
    protected static function hasPublicIdColumn(Model $model): bool
    {
        static $known = null;
        $known ??= new WeakMap; // لكل اتصال (قاعدة الاختبار في الذاكرة جديدة مع كل اختبار)
        $connection = $model->getConnection();
        $pdo = $connection->getPdo();
        $table = $model->getTable();

        if (! isset($known[$pdo][$table])) {
            if (! $connection->getSchemaBuilder()->hasColumn($table, 'public_id')) {
                return false;
            }
            $known[$pdo] = [$table => true] + ($known[$pdo] ?? []);
        }

        return true;
    }

    /** 20 حرفًا من a-z و0-9 (نحو 103 بت) */
    public static function newPublicId(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $id = '';
        for ($i = 0; $i < self::PUBLIC_ID_LENGTH; $i++) {
            $id .= $chars[random_int(0, 35)];
        }

        return $id;
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** النسخة معرّفها جديد */
    public function replicate(?array $except = null)
    {
        return parent::replicate(array_merge($except ?? [], ['public_id']));
    }
}
