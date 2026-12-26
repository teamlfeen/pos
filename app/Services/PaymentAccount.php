<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\OnlineStore;
use Illuminate\Support\Str;

/**
 * حساب الدفع الإلكتروني للمنشأة (TAS-3233): إعداد البطاقات وتابي وتمارا وLFEEN Pay ورابط الصندوق والمحفظة
 * يُدار من «الإعدادات ← الدفع الإلكتروني» لا من المتجر الإلكتروني. يحمله سجل متجر: متجر المنشأة الذي فيه إعداد الدفع،
 * وإلا أول متاجرها، وإلا «حساب دفع» داخلي (payment_only: مغلق ولا يظهر في قوائم المتاجر).
 */
class PaymentAccount
{
    /** إضافات الدفع في سجل المتجر، وتُفعَّل من صفحة الدفع الإلكتروني */
    public const ADDONS = ['store_online_payment', 'store_bnpl', 'store_lfeen_pay'];

    public static function store(Establishment $est): ?OnlineStore
    {
        $all = OnlineStore::where('establishment_id', $est->id)->orderByDesc('is_active')->orderBy('id')->get();

        return $all->first(fn (OnlineStore $s) => array_intersect(self::ADDONS, (array) ($s->addons ?? [])) !== [] || array_diff(array_keys((array) ($s->payment_settings ?? [])), ['cod', 'rules']) !== [])
            ?? $all->first();
    }

    /** حساب الدفع، ويُنشأ الداخلي عند أول فتح لصفحة الدفع الإلكتروني إن لم يكن للمنشأة متجر */
    public static function ensure(Establishment $est): ?OnlineStore
    {
        if ($store = self::store($est)) {
            return $store;
        }
        $branch = $est->branches()->orderBy('id')->first();
        $location = $branch?->locations()->orderByDesc('is_sellable')->orderBy('id')->value('id');
        if (! $branch || ! $location) {
            return null;
        }
        do {
            $slug = 'pay-'.Str::lower(Str::random(10));
        } while (OnlineStore::where('slug', $slug)->exists());

        return OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'location_id' => $location, 'slug' => $slug,
            'name' => $est->name, 'is_active' => false, 'payment_only' => true, 'addons' => []]);
    }

    /** الحساب الداخلي يصير المتجر الأول حين ينشئ التاجر متجرًا، فتبقى إعدادات الدفع والمحفظة كما هي */
    public static function hidden(Establishment $est): ?OnlineStore
    {
        return OnlineStore::where(['establishment_id' => $est->id, 'payment_only' => true])->orderBy('id')->first();
    }
}
