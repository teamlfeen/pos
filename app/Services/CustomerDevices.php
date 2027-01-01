<?php

namespace App\Services;

use App\Models\CustomerAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * أجهزة حساب العميل الموحّد (TAS-3761). كل دخول يسجّل جهازًا برمز عشوائي في الجلسة (لا معرّف الجلسة نفسه، فتجديد
 * الجلسة لا يُخرجه)، والجدول يحفظ بصمته فقط. الجهاز الذي أُزيل من جهاز آخر يخرج في أول طلب بعدها.
 * الجلسات القديمة (قبل هذه الميزة) تُسجَّل جهازًا عند أول طلب بدل إخراجها.
 */
class CustomerDevices
{
    public const SESSION = 'customer_device';

    /** تحديث «آخر ظهور» مرة كل خمس دقائق على الأكثر */
    private const TOUCH_SECONDS = 300;

    public static function register(CustomerAccount $account): void
    {
        $token = Str::random(40);
        session()->put(self::SESSION, $token);
        $r = request();
        DB::table('customer_account_devices')->insert([
            'customer_account_id' => $account->id, 'public_id' => Str::random(20), 'token_hash' => hash('sha256', $token),
            'host' => Str::limit((string) $r->getHost(), 120, ''), 'user_agent' => Str::limit((string) $r->userAgent(), 250, ''), 'ip' => $r->ip(),
            'last_seen_at' => now(), 'created_at' => now(),
        ]);
    }

    /** هل جهاز هذه الجلسة ما زال مسجّلًا؟ false = أُزيل، فيخرج الحساب من هذه الجلسة */
    public static function check(CustomerAccount $account): bool
    {
        $token = session(self::SESSION);
        if (! is_string($token) || $token === '') {
            self::register($account);

            return true;
        }
        $row = DB::table('customer_account_devices')->where('token_hash', hash('sha256', $token))->first(['id', 'customer_account_id', 'last_seen_at']);
        if (! $row || (int) $row->customer_account_id !== $account->id) {
            return false;
        }
        if (! $row->last_seen_at || Carbon::parse($row->last_seen_at)->lt(now()->subSeconds(self::TOUCH_SECONDS))) {
            DB::table('customer_account_devices')->where('id', $row->id)->update(['last_seen_at' => now(), 'ip' => request()->ip()]);
        }

        return true;
    }

    /** أجهزة الحساب من الأحدث، والحالي معلَّم */
    public static function list(CustomerAccount $account): array
    {
        $current = self::currentHash();

        return DB::table('customer_account_devices')->where('customer_account_id', $account->id)->orderByDesc('last_seen_at')->limit(30)->get()
            ->map(fn ($d) => [
                'id' => $d->public_id, 'current' => $current !== null && hash_equals($d->token_hash, $current),
                'device' => AccountSecurity::device((string) $d->user_agent), 'host' => $d->host, 'ip' => $d->ip,
                'at' => Carbon::parse($d->last_seen_at ?? $d->created_at),
            ])->all();
    }

    /** إزالة جهاز آخر (لا الحالي): يرجع اسمه أو null */
    public static function end(CustomerAccount $account, string $id): ?string
    {
        $row = DB::table('customer_account_devices')->where('customer_account_id', $account->id)->where('public_id', $id)
            ->when(self::currentHash(), fn ($q, $h) => $q->where('token_hash', '!=', $h))->first(['id', 'user_agent']);
        if (! $row) {
            return null;
        }
        DB::table('customer_account_devices')->where('id', $row->id)->delete();

        return AccountSecurity::device((string) $row->user_agent);
    }

    /** الخروج من كل الأجهزة الأخرى: يرجع عددها */
    public static function endOthers(CustomerAccount $account): int
    {
        return DB::table('customer_account_devices')->where('customer_account_id', $account->id)
            ->when(self::currentHash(), fn ($q, $h) => $q->where('token_hash', '!=', $h))->delete();
    }

    /** الخروج من هذا الجهاز: يُحذف سجله */
    public static function forget(): void
    {
        if ($h = self::currentHash()) {
            DB::table('customer_account_devices')->where('token_hash', $h)->delete();
        }
        session()->forget(self::SESSION);
    }

    private static function currentHash(): ?string
    {
        $token = session(self::SESSION);

        return is_string($token) && $token !== '' ? hash('sha256', $token) : null;
    }
}
