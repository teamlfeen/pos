<?php

namespace App\Wallet;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\GiftCard;
use App\Models\OnlinePayment;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PayRequest;
use App\Models\User;
use App\Services\GiftCardService;
use App\Services\PosPayLinks;
use App\Services\StorePayments;
use App\Support\Addons;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * الرصيد المدفوع مسبقًا (TAS-3369، المرحلة 3 — TAS-3372): يشحنه العميل بنفسه من «رصيدي ومكافآتي» بالدفع الإلكتروني المفعّل في المتجر.
 * بطاقة رصيد واحدة لكل عميل من نوع prepaid على التزام البطاقات (2109)، منفصلة عن القسائم الترويجية ورصيد الاسترجاع،
 * تُستعمل في نقطة البيع والمتجر كأي بطاقة رصيد، ولا تنتقل إلى متجر آخر. الإعداد في بطاقات الهدايا: on وmin وmax.
 */
class Prepaid
{
    /** التقسيط لا يُشحن به رصيد (سياسة تابي وتمارا للقيمة المخزنة) */
    private const NO_BNPL = \App\Payments\Bnpl::PROVIDERS;

    /** @return array{on: bool, min: float, max: float} */
    public static function settings(Establishment $est): array
    {
        $s = ['on' => false, 'min' => 10, 'max' => 1000, ...(GiftCardService::settings($est)['prepaid'] ?? [])];

        return ['on' => (bool) $s['on'], 'min' => (float) $s['min'], 'max' => (float) $s['max']];
    }

    /** الشحن متاح في هذا المتجر: الإعداد مفعّل وإضافة بطاقات الهدايا مفعّلة، وفيه طريقة دفع إلكتروني جاهزة */
    public static function enabled(OnlineStore $store): bool
    {
        $est = $store->establishment;

        return self::settings($est)['on'] && Addons::on($est, 'gift_cards') && self::methods($store) !== [];
    }

    /** @return list<string> مفاتيح طرق الدفع الجاهزة للشحن */
    public static function methods(OnlineStore $store): array
    {
        return array_values(array_diff(array_column(app(PosPayLinks::class)->available($store), 'key'), array_keys(self::NO_BNPL)));
    }

    /** رابط الشحن في بطاقة العميل (زر «شحن الرصيد» في Apple Wallet): أول متجر نشط متاح فيه الشحن، أو null */
    public static function topupUrl(Establishment $est): ?string
    {
        $store = OnlineStore::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get()
            ->first(fn (OnlineStore $s) => self::enabled($s->setRelation('establishment', $est)));

        return $store ? \App\Support\StoreDomain::route('store.balance', $store->slug).'#top-up' : null;
    }

    /** بطاقة العميل السارية (null قبل أول شحن) */
    public static function card(Party $party): ?GiftCard
    {
        return GiftCard::where('establishment_id', $party->establishment_id)->where('party_id', $party->id)->where('type', 'prepaid')
            ->whereIn('status', ['active', 'redeemed'])->orderBy('id')->first();
    }

    /**
     * المتاح للدفع في المتجر: رصيد البطاقة ناقص المحجوز للطلبات المفتوحة التي لم تُفوتر (يُخصم بقيده عند الفوترة).
     * الاستعمال يتبع إضافة بطاقات الهدايا لا إعداد الشحن، فالرصيد المشحون يبقى للعميل ولو أوقف المتجر الشحن.
     *
     * @return array{0: ?GiftCard, 1: float}
     */
    public static function available(Party $party, bool $lock = false): array
    {
        $est = Establishment::find($party->establishment_id);
        $card = $est && Addons::on($est, 'gift_cards') ? self::card($party) : null;
        if (! $card || GiftCardService::problem($card)) {
            return [null, 0.0];
        }
        if ($lock) {
            $card = GiftCard::whereKey($card->id)->lockForUpdate()->first();
        }
        $held = (float) \App\Models\OnlineOrder::where('gift_card_id', $card->id)->whereNull('invoice_id')->whereNotIn('status', ['completed', 'cancelled'])->sum('balance_used');

        return [$card, round(max(0, (float) $card->balance - $held), 2)];
    }

    /** رابط دفع الشحن (صفحة /lp/{token} الموحّدة)، ويُلغى رابط شحن مفتوح سابق للعميل */
    public static function request(OnlineStore $store, Party $party, float $amount): PayRequest
    {
        $est = $store->establishment;
        $s = self::settings($est);
        if (! self::enabled($store)) {
            throw ValidationException::withMessages(['amount' => __('شحن الرصيد غير متاح الآن.')]);
        }
        $amount = round($amount, 2);
        if ($amount < $s['min'] || $amount > $s['max']) {
            throw ValidationException::withMessages(['amount' => __('مبلغ الشحن بين :min و:max.', ['min' => self::num($s['min']), 'max' => self::num($s['max'])])]);
        }
        if ((float) (self::card($party)?->balance ?? 0) + $amount > GiftCardService::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount' => __('الحد الأعلى لرصيد البطاقة :max.', ['max' => number_format(GiftCardService::MAX_AMOUNT)])]);
        }
        PayRequest::where('party_id', $party->id)->where('purpose', 'topup')->where('status', 'open')->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        $reference = 'TOP-'.strtoupper(Str::random(6));

        return PayRequest::create([
            'establishment_id' => $est->id, 'online_store_id' => $store->id, 'purpose' => 'topup', 'party_id' => $party->id,
            'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='), 'source' => 'customer',
            'sender_name' => Str::limit($store->title(), 120, ''), 'methods' => self::methods($store), 'phone' => $party->phone,
            'amount' => $amount, 'status' => 'open', 'expires_at' => now()->addMinutes(30),
            'sale' => ['reference' => $reference, 'vat' => 0, 'lines' => [[
                'name' => __('شحن الرصيد المدفوع مسبقًا'), 'sku' => $reference, 'quantity' => 1, 'price' => $amount, 'line_total' => $amount,
            ]]],
        ]);
    }

    /**
     * دفعة مؤكدة على رابط الشحن (من PosPayLinks::settle داخل معاملة StorePayments::apply).
     * false = لم يعد الرابط ينتظر هذا المبلغ، فتُسترد الدفعة. الدفعة التي بدأت من رابط صالح تُقبل ولو أوقف المتجر الشحن بعدها.
     */
    public static function paid(PayRequest $req, OnlinePayment $p): bool
    {
        $req = PayRequest::whereKey($req->id)->lockForUpdate()->first();
        $party = $req ? Party::where('establishment_id', $req->establishment_id)->find($req->party_id) : null;
        if (! $req || ! $party || $req->status !== 'open' || abs((float) $p->amount - (float) $req->amount) > 0.005) {
            return false;
        }
        $est = Establishment::find($req->establishment_id);
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est->id))->where('is_active', true)
            ->orderByRaw('CASE WHEN branch_id = ? THEN 0 ELSE 1 END', [(int) $req->store?->branch_id])->orderBy('id')->first();
        $user = User::where('establishment_id', $est->id)->where('role', 'owner')->orderBy('id')->first();
        if (! $register || ! $user) {
            Log::warning('Prepaid top-up: no register or owner', ['pay_request' => $req->id]);

            return false;
        }
        $register->setRelation('branch', $register->branch()->first()->setRelation('establishment', $est));
        $card = app(GiftCardService::class)->topUpOnline($party, $register, (float) $p->amount, [
            'financial_account_id' => StorePayments::account($p)->id,
            'reference' => Str::limit(StorePayments::label($p).' '.$p->merchant_reference, 100, ''),
        ], $user);
        $req->update(['status' => 'paid', 'paid_at' => now(), 'gift_card_id' => $card->id]);

        return true;
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }
}
