<?php

namespace App\Security;

use App\Services\AccountSecurity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * تخزين مفاتيح المرور (TAS-3783) لجدولين بالأسلوب نفسه: user_passkeys (المالك ['user_id' => …]) وcustomer_passkeys
 * (المالك ['customer_account_id' => …, 'establishment_id' => …]). المفتاح يُبحث عنه دائمًا بنطاق الطلب (rp_id) مع بصمة معرّفه،
 * فمفتاح نطاق أو منشأة لا يظهر في غيرهما.
 */
class Passkeys
{
    public const USERS = 'user_passkeys';

    public const CUSTOMERS = 'customer_passkeys';

    /** الحد الأعلى لمفاتيح المالك الواحد */
    public const MAX = 20;

    public const NAME_MAX = 80;

    public static function list(string $table, array $owner): Collection
    {
        return DB::table($table)->where($owner)->orderByDesc('id')->get();
    }

    /** معرّفات مفاتيح المالك على هذا النطاق (excludeCredentials) */
    public static function idsOn(string $table, array $owner, string $rpId): array
    {
        return DB::table($table)->where($owner)->where('rp_id', $rpId)->pluck('credential_id')->all();
    }

    public static function count(string $table, array $owner): int
    {
        return DB::table($table)->where($owner)->count();
    }

    /** اسم افتراضي من المتصفح: «iPhone · Safari» */
    public static function defaultName(Request $request): string
    {
        return Str::limit(AccountSecurity::device((string) $request->userAgent()), self::NAME_MAX, '');
    }

    public static function cleanName(?string $name, Request $request): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return $name === '' ? self::defaultName($request) : Str::limit($name, self::NAME_MAX, '');
    }

    /** يحفظ مفتاحًا تحقق منه WebAuthn::verifyRegistration */
    public static function add(string $table, array $owner, array $verified, string $name): object
    {
        if (DB::table($table)->where('rp_id', $verified['rp_id'])->where('credential_hash', $verified['credential_hash'])->exists()) {
            throw new WebAuthnException('duplicate', 'credential already registered');
        }
        $row = $owner + [
            'public_id' => strtolower(Str::random(20)), 'name' => $name,
            'rp_id' => $verified['rp_id'], 'credential_id' => $verified['credential_id'], 'credential_hash' => $verified['credential_hash'],
            'public_key' => $verified['public_key'], 'alg' => $verified['alg'], 'sign_count' => $verified['sign_count'],
            'transports' => $verified['transports'] ? json_encode($verified['transports']) : null, 'aaguid' => $verified['aaguid'],
            'user_verified' => $verified['user_verified'], 'created_at' => now(), 'updated_at' => now(),
        ];
        $id = DB::table($table)->insertGetId($row);

        return DB::table($table)->find($id);
    }

    public static function find(string $table, array $owner, string $publicId): ?object
    {
        return DB::table($table)->where($owner)->where('public_id', $publicId)->first();
    }

    public static function rename(string $table, object $row, string $name): void
    {
        DB::table($table)->where('id', $row->id)->update(['name' => $name, 'updated_at' => now()]);
    }

    public static function remove(string $table, object $row): void
    {
        DB::table($table)->where('id', $row->id)->delete();
    }

    /** دخول ناجح: العدّاد الجديد ووقت آخر استخدام */
    public static function used(string $table, object $row, int $signCount): void
    {
        DB::table($table)->where('id', $row->id)->update(['sign_count' => $signCount, 'last_used_at' => now(), 'updated_at' => now()]);
    }

    /** عدّاد لم يتقدّم: يُوقف المفتاح حتى يحذفه صاحبه */
    public static function flag(string $table, string $rpId, array $credential): void
    {
        try {
            DB::table($table)->where('rp_id', $rpId)->where('credential_hash', WebAuthn::credentialHash($credential))->update(['flagged_at' => now(), 'updated_at' => now()]);
        } catch (WebAuthnException) {
        }
    }

    /** معرّف المستخدم في المفتاح (user.id): ثابت لكل مالك، ولا يكشف رقمه */
    public static function handle(string $scope): string
    {
        return substr(hash_hmac('sha256', 'passkey:'.$scope, (string) config('app.key'), true), 0, 16);
    }
}
