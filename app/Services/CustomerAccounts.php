<?php

namespace App\Services;

use App\Models\CustomerAccount;
use App\Models\CustomerAccountAddress;
use App\Models\CustomerAccountLink;
use App\Models\Party;
use App\Models\PartyAddress;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * حساب العميل الموحّد على المنصة (TAS-2926)، مثل سلة: يسجل العميل مرة واحدة برقم جواله واسمه وبريده،
 * ويدخل به أي متجر. الجلسة واحدة على نطاق المنصة، وتنتقل إلى النطاقات الخاصة برمز دخول لمرة واحدة (دقيقتان).
 * المتجر لا يرى إلا ما شاركه العميل: سجل عميل باسمه وجواله يُنشأ في المنشأة بموافقته، والعنوان في طلب التوصيل
 * والبريد للفاتورة في الطلب نفسه. دفتر العناوين للحساب نفسه، فيظهر في كل المتاجر.
 */
class CustomerAccounts
{
    public const SESSION = 'customer_account';

    public const TOKEN_TTL = 120;


    public static function current(): ?CustomerAccount
    {
        $id = session(self::SESSION);
        if (! $id) {
            return null;
        }

        // مرة لكل طلب (خصائص الطلب لا متغير ثابت، فيُعاد الفحص في كل طلب حتى داخل الاختبارات)
        $memo = request()->attributes;
        if (! $memo->has(self::SESSION)) {
            $account = CustomerAccount::find($id);
            // جهاز أُزيل من جهاز آخر (TAS-3761): يخرج الحساب من هذه الجلسة
            if ($account && ! CustomerDevices::check($account)) {
                self::logout();
                $account = null;
            }
            $memo->set(self::SESSION, $account);
        }

        return $memo->get(self::SESSION);
    }

    public static function byPhone(string $phone): ?CustomerAccount
    {
        return CustomerAccount::where('phone', $phone)->first();
    }

    public static function create(string $phone, string $name, ?string $email): CustomerAccount
    {
        return CustomerAccount::firstOrCreate(['phone' => $phone], ['name' => trim($name), 'email' => $email ? strtolower(trim($email)) : null]);
    }

    public static function login(CustomerAccount $account): void
    {
        session()->put(self::SESSION, $account->id);
        session()->regenerate();
        CustomerDevices::register($account);
        $account->forceFill(['last_login_at' => now()])->save();
        request()->attributes->set(self::SESSION, $account);
    }

    /** الخروج من الحساب على هذا النطاق، ومعه جلسات المتاجر القديمة (قبل الحساب الموحّد) */
    public static function logout(): void
    {
        CustomerDevices::forget();
        session()->forget([self::SESSION, 'store_customer']);
        request()->attributes->remove(self::SESSION);
        session()->regenerateToken();
    }

    public static function linkFor(CustomerAccount $account, int $establishmentId): ?CustomerAccountLink
    {
        return CustomerAccountLink::where('customer_account_id', $account->id)->where('establishment_id', $establishmentId)->first();
    }

    /** سجل العميل في المنشأة إن وافق العميل على مشاركة بياناته معها */
    public static function partyFor(CustomerAccount $account, int $establishmentId): ?Party
    {
        $link = self::linkFor($account, $establishmentId);

        return $link ? Party::where('establishment_id', $establishmentId)->where('is_customer', true)->find($link->party_id) : null;
    }

    /**
     * موافقة العميل على مشاركة اسمه وجواله مع المنشأة: سجله الموجود فيها بالجوال نفسه، وإلا سجل جديد بالاسم والجوال فقط.
     * عناوين السجل القديم تنتقل إلى دفتر الحساب أول مرة (العملاء من قبل الحساب الموحّد).
     */
    public static function link(CustomerAccount $account, int $establishmentId): Party
    {
        return DB::transaction(function () use ($account, $establishmentId) {
            if ($party = self::partyFor($account, $establishmentId)) {
                return $party;
            }
            $party = Party::where('establishment_id', $establishmentId)->where('is_customer', true)->where('phone', $account->phone)->orderBy('id')->first()
                ?? Party::create([
                    'establishment_id' => $establishmentId, 'kind' => 'individual', 'is_customer' => true,
                    'name' => $account->name, 'phone' => $account->phone, 'notes' => 'من المتجر الإلكتروني',
                ]);
            CustomerAccountLink::updateOrCreate(['customer_account_id' => $account->id, 'establishment_id' => $establishmentId], ['party_id' => $party->id, 'consented_at' => now()]);
            self::adoptAddresses($account, $party);
            app(Loyalty::class)->signup($party); // مكافأة التسجيل (TAS-3374) إن فعّلها المتجر

            return $party;
        });
    }

    /** إيقاف المشاركة مع متجر: لا يصل المتجر إلى الحساب بعدها، ويسأل الدخول التالي فيه عن الموافقة من جديد */
    public static function unlink(CustomerAccount $account, CustomerAccountLink $link): void
    {
        abort_unless($link->customer_account_id === $account->id, 404);
        $link->delete();
        session()->forget('store_customer.'.$link->establishment_id);
    }

    /** الحساب المرتبط بسجل عميل (لدفتر العناوين) */
    public static function accountOf(Party $party): ?CustomerAccount
    {
        $current = self::current();
        if ($current && CustomerAccountLink::where('customer_account_id', $current->id)->where('party_id', $party->id)->exists()) {
            return $current;
        }

        return CustomerAccountLink::where('party_id', $party->id)->first()?->account;
    }

    /** عملاء ما قبل الحساب الموحّد: عناوين سجلهم في المتجر تُنسخ إلى دفتر الحساب إن كان فارغًا */
    public static function adoptAddresses(CustomerAccount $account, Party $party): void
    {
        if ($account->addresses()->exists()) {
            return;
        }
        foreach ($party->deliveryAddresses()->get() as $a) {
            $account->addresses()->create(collect($a->getAttributes())->only([...PartyAddress::FIELDS, 'is_default'])->all());
        }
    }

    public static function saveAddress(CustomerAccount $account, array $data, ?CustomerAccountAddress $address = null): CustomerAccountAddress
    {
        return DB::transaction(function () use ($account, $data, $address) {
            $row = collect($data)->only(PartyAddress::FIELDS)->map(fn ($v) => $v === '' ? null : $v)->all();
            if (! empty($row['phone'])) {
                $row['phone'] = preg_replace('/^(\+?966)/', '0', $row['phone']);
            }
            if (! empty($row['short_address'])) {
                $row['short_address'] = strtoupper($row['short_address']);
            }
            foreach (['lat', 'lng'] as $k) {
                if (isset($row[$k])) {
                    $row[$k] = round((float) $row[$k], 7);
                }
            }
            $first = ! $account->addresses()->whereKeyNot($address?->id)->exists();
            $default = $first || ! empty($data['is_default']) || ($address?->is_default && ! array_key_exists('is_default', $data));
            $address ??= new CustomerAccountAddress(['customer_account_id' => $account->id]);
            $address->fill($row + ['is_default' => $default])->save();
            if ($default) {
                CustomerAccountAddress::where('customer_account_id', $account->id)->whereKeyNot($address->id)->update(['is_default' => false]);
            }

            return $address;
        });
    }

    public static function deleteAddress(CustomerAccountAddress $address): void
    {
        DB::transaction(function () use ($address) {
            $address->delete();
            if ($address->is_default) {
                CustomerAccountAddress::where('customer_account_id', $address->customer_account_id)->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });
    }

    /** رمز دخول لمرة واحدة ينقل الجلسة بين نطاق المنصة والنطاق الخاص للمتجر */
    public static function issueToken(CustomerAccount $account): string
    {
        $token = Str::random(48);
        Cache::put('customer_sso.'.hash('sha256', $token), $account->id, self::TOKEN_TTL);

        return $token;
    }

    public static function consumeToken(?string $token): ?CustomerAccount
    {
        if (! $token || strlen($token) !== 48) {
            return null;
        }
        $id = Cache::pull('customer_sso.'.hash('sha256', $token));

        return $id ? CustomerAccount::find($id) : null;
    }

    /** رابط على نطاق المنصة (حيث جلسة الحساب الموحّد) حتى من طلب على نطاق خاص */
    public static function platformUrl(string $name, array $params = []): string
    {
        return rtrim((string) config('app.url'), '/').route($name, $params, false);
    }

    /** اسم المنصة كما يراه العميل في نافذة الدخول وصفحة «حسابي» */
    public static function brand(): string
    {
        return app()->getLocale() === 'en' ? (string) config('platform.customer_brand_en', 'LFEEN') : (string) config('platform.customer_brand', 'لفين');
    }
}
