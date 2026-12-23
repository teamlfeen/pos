<?php

namespace App\Services;

use App\Models\CustomerAccount;
use App\Models\Branch;
use App\Models\OnlineStore;
use App\Support\BranchBrand;
use App\Models\Party;
use App\Platform\Sandbox;
use App\Support\Countries;
use App\Support\Sms;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * دخول عميل المتجر الإلكتروني برقم الجوال ورمز تحقق (4 أرقام، 5 دقائق، 5 محاولات).
 * منذ TAS-2926 الدخول لحساب المنصة الموحّد (CustomerAccounts): يدخل العميل مرة واحدة فيعمل حسابه في كل المتاجر،
 * والعميل في كل منشأة هو سجل العميل (parties) المرتبط بالحساب بموافقته. $store = null دخول من صفحة «حسابي».
 * حساب التجربة (TAS-3182): لا تُرسل رسالة والرمز Sandbox::CODE، والعميل سجل في المنشأة التجريبية وحدها بجلسة خاصة بها،
 * فلا يُنشأ حساب منصة ولا يُفتح حساب موجود، ولا يصلح رمزها في متجر حقيقي.
 */
class StoreCustomers
{
    public const TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_SECONDS = 60;

    public const MAX_PER_HOUR = 5;

    private const VERIFIED = 'customer_verified';

    /** يرسل رمزًا جديدًا، ويرجع الرمز (للاختبار وبيئة التطوير فقط يُعرض للعميل) */
    public static function sendCode(OnlineStore|Branch|null $store, string $rawPhone, ?string $ip = null): array
    {
        $phone = OnlineOrderService::phone($rawPhone) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        if (self::sandbox($store)) {
            DB::table('store_login_codes')->insert([
                'establishment_id' => $store->establishment_id, 'phone' => $phone, 'code_hash' => self::hash(Sandbox::CODE), 'ip' => $ip,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['phone' => $phone, 'code' => Sandbox::CODE, 'sandbox' => true];
        }
        // الحد لكل جوال على المنصة كلها، لأن الحساب واحد
        $recent = DB::table('store_login_codes')->where('phone', $phone)->where('created_at', '>=', now()->subHour());
        $last = (clone $recent)->max('created_at');
        if ($last && now()->diffInSeconds($last, true) < self::RESEND_SECONDS) {
            throw ValidationException::withMessages(['phone' => __('أُرسل رمز قبل قليل — انتظر دقيقة ثم أعد الإرسال.')]);
        }
        if ($recent->count() >= self::MAX_PER_HOUR) {
            throw ValidationException::withMessages(['phone' => __('طلبت رموزًا كثيرة — حاول بعد ساعة.')]);
        }
        $code = (string) random_int(1000, 9999);
        DB::table('store_login_codes')->insert([
            'establishment_id' => $store?->establishment_id, 'phone' => $phone, 'code_hash' => self::hash($code), 'ip' => $ip,
            'expires_at' => now()->addMinutes(self::TTL_MINUTES), 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! Outbox::send($store?->establishment_id, $phone, __('رمز الدخول إلى :store: :code', ['store' => ($store instanceof Branch ? BranchBrand::name($store, $store->establishment) : $store?->name) ?? __('حساب :brand', ['brand' => CustomerAccounts::brand()]), 'code' => $code]), 'login_code')) {
            throw ValidationException::withMessages(['phone' => __('تعذر إرسال الرمز — حاول بعد قليل.')]);
        }

        return ['phone' => $phone, 'code' => $code, 'sandbox' => false];
    }

    /** متجر أو منيو منشأة تجريبية */
    public static function sandbox(OnlineStore|Branch|null $store): bool
    {
        return $store !== null && Sandbox::on($store->establishment_id);
    }

    /** طول الرمز: 6 في حساب التجربة (111111)، و4 لغيره */
    public static function codeLength(OnlineStore|Branch|null $store): int
    {
        return self::sandbox($store) ? strlen(Sandbox::CODE) : 4;
    }

    /** ما يُضاف إلى رد «أرسل الرمز»: طوله، والرمز ظاهرًا في حساب التجربة وبيئة التطوير */
    public static function sentPayload(array $sent, OnlineStore|Branch|null $store): array
    {
        return ['phone' => $sent['phone'], 'resend' => $sent['sandbox'] ? 0 : self::RESEND_SECONDS, 'length' => self::codeLength($store)]
            + ($sent['sandbox'] ? ['sandbox' => true, 'debug_code' => $sent['code']] : (Sms::exposesCode() ? ['debug_code' => $sent['code']] : []));
    }

    /** قاعدة التحقق من الرمز ورسالتها */
    public static function codeRules(OnlineStore|Branch|null $store): array
    {
        $n = self::codeLength($store);

        return [['phone' => ['required', 'string', 'max:20'], 'code' => ['required', 'digits:'.$n]], ['code.digits' => __('الرمز :n أرقام.', ['n' => $n])]];
    }

    /**
     * يتحقق من الرمز ويُدخل صاحب الحساب، ويرجع حسابه (أو null لعميل جديد يكمل اسمه وبريده).
     * عميل المتجر من قبل الحساب الموحّد يأخذ حسابًا باسمه وبريده في هذا المتجر دون أن يُسأل.
     */
    public static function verify(OnlineStore|Branch|null $store, string $rawPhone, string $code): CustomerAccount|Party|null
    {
        $phone = OnlineOrderService::phone($rawPhone) ?? throw ValidationException::withMessages(['phone' => Countries::invalidMessage()]);
        $sandbox = self::sandbox($store);
        // رمز المنشأة التجريبية يصلح فيها وحدها، ولا يُقبل خارجها
        $row = DB::table('store_login_codes')->where('phone', $phone)
            ->when($sandbox, fn ($q) => $q->where('establishment_id', $store->establishment_id),
                fn ($q) => $q->where(fn ($w) => $w->whereNull('establishment_id')->orWhereNotIn('establishment_id', \App\Models\Establishment::select('id')->where('is_demo', true))))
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
        if ($sandbox) {
            $party = self::customerByPhone($store->establishment_id, $phone);
            session()->put($party ? self::key($store->establishment_id, 'id') : self::VERIFIED, $party ? $party->id : $phone);
            if ($party) {
                app(Loyalty::class)->signup($party); // أول دخول للعميل في المتجر كأول ربط في الحساب الموحّد (مرة واحدة)
            }

            return $party;
        }
        $account = CustomerAccounts::byPhone($phone);
        if (! $account && $store && ($legacy = self::customerByPhone($store->establishment_id, $phone))) {
            $account = CustomerAccounts::create($phone, $legacy->name, $legacy->email);
        }
        if (! $account) {
            session()->put(self::VERIFIED, $phone);

            return null;
        }
        self::enter($store, $account);

        return $account;
    }

    /** عميل جديد بعد التحقق من جواله: حساب المنصة باسمه وبريده */
    public static function register(OnlineStore|Branch|null $store, string $name, ?string $email = null): CustomerAccount|Party
    {
        $phone = session(self::VERIFIED) ?? throw ValidationException::withMessages(['name' => __('انتهت الجلسة — أعد إدخال رقم الجوال.')]);
        if (self::sandbox($store)) {
            $party = Party::create(['establishment_id' => $store->establishment_id, 'kind' => 'individual', 'is_customer' => true,
                'name' => trim($name), 'phone' => $phone, 'email' => $email ? strtolower($email) : null, 'notes' => 'من المتجر الإلكتروني']);
            app(Loyalty::class)->signup($party); // مكافأة التسجيل (TAS-3374) في المتجر التجريبي كذلك
            session()->forget(self::VERIFIED);
            session()->put(self::key($store->establishment_id, 'id'), $party->id);

            return $party;
        }
        $account = CustomerAccounts::create($phone, $name, $email);
        session()->forget(self::VERIFIED);
        self::enter($store, $account);

        return $account;
    }

    /** دخول الحساب، وفي متجر: موافقته على مشاركة اسمه وجواله معه (نافذة الدخول تعرض ذلك قبل التأكيد) */
    public static function enter(OnlineStore|Branch|null $store, CustomerAccount $account): ?Party
    {
        CustomerAccounts::login($account);

        return $store ? CustomerAccounts::link($account, $store->establishment_id) : null;
    }

    public static function logout(int $establishmentId): void
    {
        session()->forget(self::key($establishmentId, 'id'));
        if (Sandbox::on($establishmentId)) {
            return;
        }
        CustomerAccounts::logout();
    }

    /** عميل المنشأة في هذه الجلسة: سجل الحساب الموحّد فيها، أو جلسة متجر قديمة (قبل الحساب الموحّد) */
    public static function current(int $establishmentId): ?Party
    {
        // المنشأة التجريبية لا ترى حساب المنصة: جلستها الخاصة فقط
        if (! Sandbox::on($establishmentId) && ($account = CustomerAccounts::current())) {
            return CustomerAccounts::partyFor($account, $establishmentId);
        }
        $id = session(self::key($establishmentId, 'id'));

        return $id ? Party::where('establishment_id', $establishmentId)->where('is_customer', true)->find($id) : null;
    }

    /** الطلب يحتاج حساب عميل: مفعّل في المتجر ويمكن إرسال الرمز */
    public static function required(OnlineStore $store): bool
    {
        return $store->require_login && OwnSms::available($store->establishment_id) && ! self::codesBlocked($store);
    }

    /**
     * رموز التحقق لا تصل الآن (TAS-3778): انتهى الحد المجاني اليومي أو الشهري للرسائل الأساسية ورصيد رسائل المنشأة لا يكفي رسالة.
     * حينها لا يُشترط الدخول، فيطلب العميل باسمه وجواله بدل أن يتوقف البيع عند «تعذر إرسال الرمز».
     */
    public static function codesBlocked(OnlineStore $store): bool
    {
        // مزوّد التاجر الخاص (TAS-3868) لا يمر بحد المنصة ولا رصيدها
        return ! self::sandbox($store) && ! OwnSms::active($store->establishment_id) && ! MessageCredits::basicFree($store->establishment_id)
            && MessageCredits::balance($store->establishment_id) < MessageCredits::price('sms');
    }

    /** التحقق مؤجل إلى «تأكيد الطلب» (TAS-3778): صفحة إتمام الطلب تُفتح بلا دخول، والرمز يصل عند الإرسال */
    public static function atConfirm(OnlineStore $store): bool
    {
        return self::required($store) && $store->login_at === 'confirm';
    }

    /** الدخول مطلوب قبل فتح صفحة إتمام الطلب نفسها */
    public static function requiredBefore(OnlineStore $store): bool
    {
        return self::required($store) && ! self::atConfirm($store);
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
