<?php

namespace App\Services;

use App\Models\Branch;

/**
 * امتداد المنيو الإلكتروني (TAS-3044): اسم يختاره التاجر لكل فرع بدل الرمز العشوائي، فيصير الرابط menu.lfeen.com/cookieme.
 * الرمز القديم (‎/m/{token}) يبقى يعمل ويُحوَّل 301 إلى الامتداد، فلا تتعطل رموز QR المطبوعة.
 */
class MenuSlug
{
    public const MIN = 3;

    /** أقصر من طول الرمز (32) فلا يلتبس امتداد برمز */
    public const MAX = 30;

    public const PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    /** أسماء محجوزة: مسارات نطاق المنيو والمنصة، وما يوهم أنه صفحة رسمية */
    public const RESERVED = [
        'admin', 'api', 'app', 'auth', 'brand', 'build', 'cart', 'checkout', 'cookies', 'dashboard', 'en', 'ar', 'help', 'home', 'index', 'kitchen',
        'lfeen', 'locale', 'login', 'logout', 'mail', 'mcp', 'media', 'menu', 'menus', 'msp', 'my-account', 'oauth', 'order', 'orders', 'pay', 'payment',
        'payments', 'pos', 'privacy', 'register', 'rent', 'robots', 'sabeel', 'secure', 'settings', 'signup', 'staff', 'static', 'status', 'storage',
        'store', 'support', 'system', 'terms', 'test', 'up', 'well-known', 'www',
    ];

    /** يوحّد ما يكتبه التاجر: أحرف صغيرة، والمسافات والشرطة السفلية شرطة، وبلا شرطة في الطرفين */
    public static function normalize(?string $input): string
    {
        $s = strtolower(trim((string) $input));
        $s = preg_replace('/[\s_]+/', '-', $s);

        return trim((string) preg_replace('/-+/', '-', $s), '-');
    }

    /** سبب رفض الامتداد، أو null إن كان صالحًا ومتاحًا لهذا الفرع */
    public static function invalidReason(string $slug, ?Branch $branch = null): ?string
    {
        if (mb_strlen($slug) < self::MIN || mb_strlen($slug) > self::MAX || ! preg_match(self::PATTERN, $slug)) {
            return __('الامتداد من :min إلى :max حرفًا: أحرف إنجليزية صغيرة وأرقام وشرطة بينها، مثل cookieme.', ['min' => self::MIN, 'max' => self::MAX]);
        }
        if (in_array($slug, self::RESERVED, true)) {
            return __('هذا الاسم محجوز للمنصة، فاختر اسمًا آخر.');
        }
        if (Branch::withTrashed()->where('menu_slug', $slug)->when($branch, fn ($q) => $q->whereKeyNot($branch->id))->exists()) {
            return __('هذا الامتداد مستخدم في منيو آخر، فاختر اسمًا آخر.');
        }

        return null;
    }

    /** الفرع المفعّل بامتداده أو برمزه */
    public static function find(string $key): ?Branch
    {
        $q = Branch::with('establishment', 'activity')->where('is_active', true);

        return preg_match('/^[A-Za-z0-9]{32}$/', $key)
            ? $q->where('menu_token', $key)->first()
            : $q->where('menu_slug', strtolower($key))->first();
    }

    /** يقترح امتدادًا متاحًا من اسم المنشأة الإنجليزي أو اسم الفرع */
    public static function suggest(Branch $branch): ?string
    {
        $est = $branch->establishment;
        foreach ([$est?->name_en ?? null, $est?->name, $branch->name] as $name) {
            $base = substr(self::normalize(preg_replace('/[^A-Za-z0-9\s_-]/', '', (string) $name)), 0, self::MAX);
            $base = trim($base, '-');
            if (mb_strlen($base) < self::MIN) {
                continue;
            }
            foreach (['', '-'.self::normalize(preg_replace('/[^A-Za-z0-9\s_-]/', '', (string) $branch->name))] as $suffix) {
                $s = trim(substr($base.$suffix, 0, self::MAX), '-');
                if (mb_strlen($s) >= self::MIN && ! self::invalidReason($s, $branch)) {
                    return $s;
                }
            }
        }

        return null;
    }
}
