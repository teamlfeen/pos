<?php

namespace App\Platform;

use App\Models\DesktopDevice;
use App\Models\Establishment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * تراخيص تطبيق سطح المكتب (TAS-3110). النسخة المثبتة تُربط بجلسة مستخدم من متجر باشتراك فعّال فتأخذ رمزًا
 * (يُحفظ مجزّأً)، وتتحقق به كل check_minutes. إلغاء الاشتراك يُبطل كل رموز المنشأة قبل حفظ الإلغاء
 * (Subscription::saving)، فتمسح النسخة بياناتها وتتوقف. الانتهاء أو الإيقاف يقفلها دون مسح حتى يُجدَّد.
 */
class DesktopLicenses
{
    /** يربط جهازًا ويعيد [الجهاز، الرمز الصريح]. ربط الجهاز نفسه من جديد يُبطل رمزه القديم */
    public static function activate(User $user, string $uid, string $name, string $platform, ?string $version, ?string $ip): array
    {
        DesktopDevice::active()->where(['establishment_id' => $user->establishment_id, 'device_uid' => $uid])
            ->update(['revoked_at' => now(), 'revoked_reason' => 'replaced', 'revoked_by' => $user->name]);

        $token = Str::random(48);
        $device = DesktopDevice::create([
            'establishment_id' => $user->establishment_id, 'user_id' => $user->id, 'device_uid' => $uid,
            'name' => Str::limit($name, 78, ''), 'platform' => $platform, 'app_version' => $version,
            'token_hash' => self::hash($token), 'last_seen_at' => now(), 'last_ip' => $ip,
        ]);

        return [$device, $token];
    }

    /**
     * فحص الترخيص من النسخة المثبتة: [رمز HTTP، الجسم].
     * 200 active، و402 locked (اشتراك منتهٍ أو موقوف: تُقفل دون مسح)، و410 revoked (تمسح بياناتها).
     */
    public static function check(string $token, ?string $uid, ?string $version, ?string $ip): array
    {
        $device = DesktopDevice::with('establishment')->where('token_hash', self::hash($token))->first();
        if (! $device || ($uid !== null && ! hash_equals($device->device_uid, $uid))) {
            return [410, self::revokedBody(null)];
        }
        if ($device->isRevoked()) {
            return [410, self::revokedBody($device)];
        }

        $sub = Subscription::query()->where('establishment_id', $device->establishment_id)->first();
        $state = $sub?->state();
        // الإلغاء بنهاية الفترة المدفوعة يحدث بمرور الوقت بلا حفظ، فيُبطَل هنا عند أول فحص بعده
        if ($state === 'cancelled') {
            self::revokeAll($device->establishment, 'subscription_cancelled');

            return [410, self::revokedBody($device->fresh())];
        }

        $device->forceFill(['last_seen_at' => now(), 'last_ip' => $ip] + ($version ? ['app_version' => $version] : []))->save();
        if ($sub && ! $sub->allowsAccess()) {
            return [402, ['status' => 'locked', 'state' => $state, 'message' => $state === 'suspended'
                ? __('تم إيقاف حساب المتجر. تواصل مع الدعم الفني.')
                : __('انتهى اشتراك المتجر. جدّد الاشتراك لمتابعة العمل.')] + self::timing()];
        }

        return [200, ['status' => 'active', 'store' => $device->establishment->name, 'device' => $device->name] + self::timing()];
    }

    /** يُبطل كل أجهزة المنشأة، ويعيد عددها */
    public static function revokeAll(Establishment $est, string $reason, ?string $by = null): int
    {
        return DesktopDevice::active()->where('establishment_id', $est->id)
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'revoked_by' => $by, 'updated_at' => now()]);
    }

    public static function revoke(DesktopDevice $device, string $reason, ?string $by): void
    {
        if (! $device->isRevoked()) {
            $device->update(['revoked_at' => now(), 'revoked_reason' => $reason, 'revoked_by' => $by]);
        }
    }

    /** يسمح بتحميل التطبيق وربط جهاز: المنشأة بلا اشتراك أو باشتراك يسمح بالدخول */
    public static function allowed(Establishment $est): bool
    {
        $sub = Subscription::query()->where('establishment_id', $est->id)->first();

        return ! $sub || $sub->allowsAccess();
    }

    /**
     * نظام الجهاز من User-Agent (TAS-3273): ويندوز أو ماك، وما عداهما (الجوال، والآيباد، ولينكس) null.
     * آيباد بوضع سطح المكتب يُعرّف نفسه «Macintosh» فتفرزه الصفحة بلمس الشاشة.
     */
    public static function platformFor(?string $ua): ?string
    {
        $ua = (string) $ua;
        if (preg_match('/Android|iPhone|iPad|iPod|Mobile|CrOS/i', $ua)) {
            return null;
        }
        if (preg_match('/Windows NT/i', $ua)) {
            return 'win32';
        }

        return preg_match('/Macintosh|Mac OS X/i', $ua) ? 'darwin' : null;
    }

    /** جهاز مرتبط برمزه ويحق له تحميل التحديث (غير مُبطل، واشتراك متجره يسمح بالدخول)، وإلا null */
    public static function deviceFor(string $token): ?DesktopDevice
    {
        $device = strlen($token) === 48 ? DesktopDevice::with('establishment')->where('token_hash', self::hash($token))->first() : null;

        return $device && ! $device->isRevoked() && $device->establishment && self::allowed($device->establishment) ? $device : null;
    }

    /** ملف التثبيت لنظام، أو null إن لم يُرفع بعد */
    public static function file(string $platform): ?string
    {
        $name = config("desktop.files.$platform");
        $path = $name ? rtrim(config('desktop.dir'), '/').'/'.$name : null;

        return $path && is_file($path) ? $path : null;
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function timing(): array
    {
        // latest: آخر إصدار منشور، فتحمّله النسخة الأقدم وتثبّته (من 1.2.0: GET /api/v1/desktop/update/{platform} برمزها)
        return ['check_minutes' => (int) config('desktop.check_minutes'), 'offline_hours' => (int) config('desktop.offline_hours'), 'server_time' => now()->toIso8601String(), 'latest' => (string) config('desktop.version')];
    }

    private static function revokedBody(?DesktopDevice $device): array
    {
        return ['status' => 'revoked', 'reason' => $device?->revoked_reason, 'message' => $device?->revoked_reason === 'subscription_cancelled'
            ? __('أُلغي اشتراك المتجر، فأُوقفت هذه النسخة ومُسحت بياناتها من الجهاز. جدّد الاشتراك ثم اربط الجهاز من جديد.')
            : __('أُبطل ترخيص هذا الجهاز. اربطه من جديد بحساب المتجر.')];
    }
}
