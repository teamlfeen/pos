<?php

namespace App\Services;

use App\Models\ApiRefreshToken;
use App\Models\ApiSession;
use App\Models\User;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * جلسات API v1 لتطبيق الموظف (TAS-3066). الدخول يفتح جلسة للجهاز ويصدر أكسس توكن (60 دقيقة) ورفرش توكن،
 * والتجديد يستبدل الاثنين ويمدّ الجلسة refresh_days (90 يومًا) من وقته، فلا يخرج إلا من غاب أكثر منها. الرفرش المستبدَل إذا عاد يعني أن نسخة منه تسربت،
 * فتُلغى الجلسة كلها. يُحفظ من الرفرش بصمته فقط (SHA-256).
 */
class ApiSessions
{
    /** رموز رفض التجديد، تُرسل في code مع 401 */
    public const INVALID = 'REFRESH_INVALID';

    public const EXPIRED = 'REFRESH_EXPIRED';

    public const REUSED = 'REFRESH_REUSED';

    public const INACTIVE = 'USER_INACTIVE';

    public static function accessMinutes(): int
    {
        return max(1, (int) config('auth.api.access_minutes', 60));
    }

    public static function refreshDays(): int
    {
        return max(1, (int) config('auth.api.refresh_days', 30));
    }

    /**
     * جلسة جديدة للجهاز. الجهاز نفسه (device_id، أو اسمه للتطبيقات القديمة) يُغلق جلسته السابقة.
     *
     * @return array{0: ApiSession, 1: array}
     */
    public static function open(User $user, Request $request, string $deviceName, ?string $deviceId = null, ?string $platform = null): array
    {
        return DB::transaction(function () use ($user, $request, $deviceName, $deviceId, $platform) {
            $same = $user->apiSessions()->whereNull('revoked_at')
                ->when($deviceId, fn ($q) => $q->where('device_id', $deviceId), fn ($q) => $q->whereNull('device_id')->where('device_name', $deviceName))->get();
            foreach ($same as $old) {
                self::revoke($old, 'relogin');
            }
            // توكنات ما قبل الجلسات بالاسم نفسه
            $user->tokens()->whereNull('api_session_id')->where('name', $deviceName)->delete();

            $session = ApiSession::create([
                'user_id' => $user->id, 'device_id' => $deviceId, 'device_name' => $deviceName,
                'platform' => $platform ?: self::platform((string) $request->userAgent()),
                'ip' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'expires_at' => now()->addDays(self::refreshDays()), 'last_used_at' => now(),
            ]);

            return [$session, self::issue($session, $user)];
        });
    }

    /**
     * تجديد بالرفرش: يُستبدل الأكسس والرفرش، وتمتد الجلسة refresh_days من الآن. يرمي DomainException برمز الرفض.
     *
     * @return array{0: ApiSession, 1: array}
     */
    public static function refresh(string $plain, Request $request): array
    {
        $result = DB::transaction(function () use ($plain, $request) {
            $row = ApiRefreshToken::where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();
            if (! $row) {
                return self::INVALID;
            }
            $session = ApiSession::lockForUpdate()->find($row->api_session_id);
            if (! $session || $session->revoked_at) {
                return self::INVALID;
            }
            if ($row->used_at) {
                // رفرش استُبدل من قبل: نسخة منه عند غير صاحبه، فتُلغى الجلسة على الطرفين
                self::revoke($session, 'reuse');

                return self::REUSED;
            }
            if ($session->expires_at->isPast()) {
                self::revoke($session, 'expired');

                return self::EXPIRED;
            }
            $user = $session->user;
            if (! $user?->is_active) {
                self::revoke($session, 'inactive');

                return self::INACTIVE;
            }
            $row->update(['used_at' => now()]);
            $session->update(['ip' => $request->ip(), 'last_used_at' => now(), 'expires_at' => now()->addDays(self::refreshDays())]);

            return [$session, self::issue($session, $user)];
        });
        if (is_string($result)) {
            throw new DomainException($result);
        }

        return $result;
    }

    /** أكسس توكن جديد (ويُحذف ما قبله للجلسة) ورفرش جديد */
    private static function issue(ApiSession $session, User $user): array
    {
        $session->accessTokens()->delete();
        $expires = now()->addMinutes(self::accessMinutes());
        $token = $user->createToken($session->device_name, ['*'], $expires);
        $token->accessToken->forceFill(['api_session_id' => $session->id])->save();

        $refresh = 'rt_'.Str::random(64);
        $session->refreshTokens()->create(['token_hash' => hash('sha256', $refresh)]);

        return [
            'token' => $token->plainTextToken, // للتطبيقات القديمة
            'access_token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'expires_in' => self::accessMinutes() * 60,
            'expires_at' => $expires->toIso8601String(),
            'refresh_token' => $refresh,
            'refresh_expires_at' => $session->expires_at->toIso8601String(),
            'session_id' => $session->public_id,
        ];
    }

    public static function revoke(ApiSession $session, string $reason): void
    {
        $session->accessTokens()->delete();
        if (! $session->revoked_at) {
            $session->update(['revoked_at' => now(), 'revoke_reason' => $reason]);
        }
    }

    /** يغلق كل جلسات المستخدم في التطبيق ويحذف توكنات ما قبل الجلسات، عدا الجلسة أو التوكن الحالي إن مُرّر. يرجع العدد */
    public static function revokeAll(User $user, string $reason, ?int $exceptSession = null, ?int $exceptToken = null): int
    {
        $sessions = ApiSession::where('user_id', $user->id)->whereNull('revoked_at')->when($exceptSession, fn ($q) => $q->where('id', '!=', $exceptSession))->get();
        foreach ($sessions as $s) {
            self::revoke($s, $reason);
        }
        $legacy = $user->tokens()->whereNull('api_session_id')->when($exceptToken, fn ($q) => $q->where('id', '!=', $exceptToken))->delete();

        return $sessions->where('expires_at', '>', now())->count() + $legacy;
    }

    /** الجلسة صاحبة الأكسس توكن الحالي */
    public static function current(Request $request): ?ApiSession
    {
        $id = $request->user()?->currentAccessToken()?->api_session_id ?? null;

        return $id ? ApiSession::find($id) : null;
    }

    /** الجلسات السارية من الأحدث استخدامًا، وآخر استخدام = آخر طلب بالأكسس توكن أو آخر تجديد */
    public static function list(User $user): Collection
    {
        return ApiSession::where('user_id', $user->id)->active()
            ->withMax('accessTokens as token_used_at', 'last_used_at')->get()
            ->each(function (ApiSession $s) {
                $t = $s->token_used_at ? Carbon::parse($s->token_used_at) : null;
                $s->seen_at = $t && $t->gt($s->last_used_at) ? $t : $s->last_used_at;
            })->sortByDesc('seen_at')->values();
    }

    /** عدد أجهزة التطبيق السارية: الجلسات وتوكنات ما قبل الجلسات */
    public static function legacyCount(User $user): int
    {
        return $user->tokens()->whereNull('api_session_id')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count();
    }

    public static function platform(string $ua): ?string
    {
        return match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iOS') => 'ios',
            str_contains($ua, 'Android') => 'android',
            str_contains($ua, 'Mozilla') => 'web',
            default => null,
        };
    }
}
