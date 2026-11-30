<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\Party;
use App\Support\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * حساب عميل المتجر الإلكتروني: الدخول برقم الجوال ورمز تحقق (4 أرقام، 5 دقائق، 5 محاولات)،
 * والعميل هو سجل العميل نفسه في المنشأة (parties)، والجلسة لكل منشأة على حدة.
 */
class StoreCustomers
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_HOUR = 5;

    /** يرسل رمزًا جديدًا، ويرجع الرمز (للاختبار وبيئة التطوير فقط يُعرض للعميل) */
    public static function sendCode(OnlineStore $store, string $rawPhone, ?string $ip = null): array
    {
        $phone = OnlineOrderService::phone($rawPhone) ?? throw ValidationException::withMessages(['phone' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).')]);
        $est = $store->establishment_id;
        $recent = DB::table('store_login_codes')->where('establishment_id', $est)->where('phone', $phone)->where('created_at', '>=', now()->subHour());
        $last = (clone $recent)->max('created_at');
        if ($last && now()->diffInSeconds($last, true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['phone' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($recent->count() >= self::MAX_PER_HOUR) {
            throw ValidationException::withMessages(['phone' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }
        $code = (string) random_int(1000, 9999);
        DB::table('store_login_codes')->insert([
            'establishment_id' => $est, 'phone' => $phone, 'code_hash' => self::hash($code), 'ip' => $ip,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! Sms::send($phone, __('رمز الدخول إلى :store: :code', ['store' => $store->name, 'code' => $code]))) {
            throw ValidationException::withMessages(['phone' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
        }

        return ['phone' => $phone, 'code' => $code];
    }

    /** يتحقق من الرمز ويرجع العميل الموجود بهذا الجوال (أو null لعميل جديد) */
    public static function verify(OnlineStore $store, string $rawPhone, string $code): ?Party
    {
        $phone = OnlineOrderService::phone($rawPhone) ?? throw ValidationException::withMessages(['phone' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).')]);
        $row = DB::table('store_login_codes')->where('establishment_id', $store->establishment_id)->where('phone', $phone)
            ->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->first();
        if (! $row || $row->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages(['code' => __('انتهت صلاحية الرمز — اطلب رمزًا جديدًا.')]);
        }
        if (! hash_equals($row->code_hash, self::hash(trim($code)))) {
            DB::table('store_login_codes')->where('id', $row->id)->increment('attempts');
            $left = self::MAX_ATTEMPTS - $row->attempts - 1;
            throw ValidationException::withMessages(['code' => $left > 0 ? trans_choice('{1} الرمز غير صحيح — بقيت محاولة واحدة.|{2} الرمز غير صحيح — بقيت محاولتان.|[3,*] الرمز غير صحيح — بقيت :count محاولات.', $left) : __('انتهت المحاولات — اطلب رمزًا جديدًا.')]);
        }
        DB::table('store_login_codes')->where('id', $row->id)->update(['used_at' => now(), 'updated_at' => now()]);
        session()->put(self::key($store->establishment_id, 'verified'), $phone);

        return self::customerByPhone($store->establishment_id, $phone);
    }

    /** عميل جديد بعد التحقق من جواله: يُنشأ باسمه */
    public static function register(OnlineStore $store, string $name, ?string $email = null): Party
    {
        $phone = session(self::key($store->establishment_id, 'verified')) ?? throw ValidationException::withMessages(['name' => __('انتهت الجلسة — أعد إدخال رقم الجوال.')]);
        $email = $email ? strtolower(trim($email)) : null;
        $existing = self::customerByPhone($store->establishment_id, $phone);
        // العميل الموجود بالجوال يأخذ البريد إن لم يكن له بريد
        if ($existing) {
            $email && ! $existing->email && $existing->update(['email' => $email]);

            return $existing;
        }

        return Party::create([
            'establishment_id' => $store->establishment_id, 'kind' => 'individual', 'is_customer' => true,
            'name' => trim($name), 'phone' => $phone, 'email' => $email, 'notes' => 'من المتجر الإلكتروني',
        ]);
    }

    public static function login(int $establishmentId, Party $party): void
    {
        session()->forget(self::key($establishmentId, 'verified'));
        session()->put(self::key($establishmentId, 'id'), $party->id);
        session()->regenerate();
    }

    public static function logout(int $establishmentId): void
    {
        session()->forget([self::key($establishmentId, 'id'), self::key($establishmentId, 'verified')]);
        session()->regenerateToken();
    }

    public static function current(int $establishmentId): ?Party
    {
        $id = session(self::key($establishmentId, 'id'));

        return $id ? Party::where('establishment_id', $establishmentId)->where('is_customer', true)->find($id) : null;
    }

    /** الطلب يحتاج حساب عميل: مفعّل في المتجر ويمكن إرسال الرمز */
    public static function required(OnlineStore $store): bool
    {
        return $store->require_login && Sms::available();
    }

    public static function enabled(): bool
    {
        return Sms::available();
    }

    private static function customerByPhone(int $establishmentId, string $phone): ?Party
    {
        return Party::where('establishment_id', $establishmentId)->where('is_customer', true)->where('phone', $phone)->orderBy('id')->first();
    }

    private static function key(int $establishmentId, string $part): string
    {
        return 'store_customer.'.$establishmentId.'.'.$part;
    }

    private static function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
