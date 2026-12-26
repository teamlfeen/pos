<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\PlatformAdmin;

/**
 * بيئة مزودي الدفع لكل منشأة (طلب حسن 05/12، TAS-3093): المنصة وحدها تحددها.
 * الحساب الحقيقي على الإنتاج دائمًا بلا أي خيار. والحساب التجريبي (للاختبارات والعروض) تتيح له المنصة
 * بيئة التجربة أو الإنتاج أو كلتيهما، فإن أتاحت الاثنتين اختار التاجر لكل حساب خاص (تمارا وتابي والبطاقات).
 * حساب المنصة نفسه على الإنتاج دائمًا.
 * establishments.settings.payment_env = {kind: live|test, envs: [live, test], by, at}
 */
class PaymentEnv
{
    public const KINDS = ['live' => 'حساب حقيقي', 'test' => 'حساب تجريبي'];

    public const ENVS = ['live' => 'الإنتاج', 'test' => 'التجربة'];

    public static function kind(?Establishment $est): string
    {
        return ($est?->settings['payment_env']['kind'] ?? null) === 'test' ? 'test' : 'live';
    }

    /** @return list<string> البيئات المتاحة للمنشأة */
    public static function envs(?Establishment $est): array
    {
        if (config('platform.sandbox')) {
            return ['test']; // خادم التجربة (TAS-3100): كل الحسابات على بيئة التجربة
        }
        if (self::kind($est) !== 'test') {
            return ['live'];
        }
        $envs = array_values(array_intersect(array_keys(self::ENVS), (array) ($est->settings['payment_env']['envs'] ?? [])));

        return $envs ?: ['test'];
    }

    /** للتاجر أن يختار البيئة بنفسه: حساب تجريبي أُتيحت له البيئتان */
    public static function choosable(?Establishment $est): bool
    {
        return count(self::envs($est)) > 1;
    }

    /** بيئة التجربة لحساب خاص بالمتجر: الوحيدة المتاحة، أو اختارها التاجر حين تتاح البيئتان (live=false في إعداد الطريقة) */
    public static function sandbox(?Establishment $est, array $setting = []): bool
    {
        $envs = self::envs($est);

        return count($envs) > 1 ? array_key_exists('live', $setting) && ! $setting['live'] : $envs === ['test'];
    }

    public static function set(Establishment $est, string $kind, array $envs, ?PlatformAdmin $admin): void
    {
        $envs = $kind === 'test' ? (array_values(array_intersect(array_keys(self::ENVS), $envs)) ?: ['test']) : ['live'];
        $settings = (array) $est->settings;
        $settings['payment_env'] = ['kind' => $kind === 'test' ? 'test' : 'live', 'envs' => $envs, 'by' => $admin?->name, 'at' => now()->toIso8601String()];
        $est->forceFill(['settings' => $settings])->save();
    }
}
