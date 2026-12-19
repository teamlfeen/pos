<?php

namespace App\Wallet;

use App\Models\CustomerAccount;
use App\Models\LfeenPointTransaction;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\WalletPass;
use App\Platform\LfeenPoints;
use App\Services\CustomerGoals;
use App\Services\Loyalty;
use Illuminate\Support\Collection;

/**
 * «محفظتي» الموحدة (TAS-3369، المرحلة 1): عرض فقط لعلاقة العميل بكل متجر ربط حسابه به.
 * لكل متجر بطاقة من دفاتره هو (النقاط، والمستوى والمتبقي للترقية، والأختام، والرصيد)، و«الآن» الطلبات المفتوحة،
 * و«مكافآت جاهزة» (قسائم سارية، ونقاط تكفي للاستبدال). لا ينتقل رصيد بين متجرين، ولا يظهر ما لم يفعّله المتجر ولا الأصفار.
 */
class CustomerWallet
{
    /**
     * @param  Collection<int, \App\Models\CustomerAccountLink>  $links  روابط الحساب مع establishment
     * @return array{lfeen: ?array, cards: list<array>, now: list<array>, rewards: list<array>}
     */
    public static function for(CustomerAccount $account, Collection $links): array
    {
        $parties = Party::whereIn('id', $links->pluck('party_id'))->get()->keyBy('id');
        $stores = OnlineStore::whereIn('establishment_id', $links->pluck('establishment_id'))->where('is_active', true)->get()->keyBy('establishment_id');
        $cards = $now = $rewards = [];
        foreach ($links as $link) {
            $party = $parties[$link->party_id] ?? null;
            $est = $link->establishment;
            if (! $party || ! $est) {
                continue;
            }
            $party->setRelation('establishment', $est);
            $card = self::card($party, $stores[$est->id] ?? null);
            $cards[] = $card;
            if ($card['order'] && $card['order']['open']) {
                $now[] = ['store' => $card['store'], ...$card['order']];
            }
            array_push($rewards, ...array_map(fn ($r) => ['store' => $card['store'], ...$r], $card['rewards']));
        }

        $lfeen = self::lfeen($account, $links, array_column($cards, 'store', 'establishment_id'));
        if ($lfeen && $lfeen['can_redeem']) {
            array_unshift($rewards, ['store' => __('لفين — في المتاجر المشاركة'), 'type' => 'lfeen_points', 'label' => __('نقاط لفين تكفي للاستبدال'), 'amount' => $lfeen['value'], 'expires' => null, 'url' => null]);
        }

        return ['lfeen' => $lfeen, 'cards' => $cards, 'now' => $now, 'rewards' => $rewards];
    }

    /**
     * بطاقة لفين الأساسية (TAS-3375): نقاط المنصة على الحساب الموحّد، تُستعمل في كل متجر مشارك.
     * لا تظهر إلا حين تفعّل إدارة لفين البرنامج، ولمن له رصيد أو ارتباط بمتجر مشارك.
     */
    public static function lfeen(CustomerAccount $account, Collection $links, array $names = []): ?array
    {
        if (! LfeenPoints::enabled()) {
            return null;
        }
        $points = (int) $account->lfeen_points;
        $stores = $links->filter(fn ($l) => $l->establishment && LfeenPoints::participates($l->establishment))->count();
        if ($points <= 0 && ! $stores) {
            return null;
        }
        $s = LfeenPoints::settings();
        $soon = LfeenPointTransaction::where('customer_account_id', $account->id)->where('remaining', '>', 0)->whereNotNull('expires_on')
            ->where('expires_on', '<=', now(config('app.display_timezone'))->addDays(30)->toDateString())->reorder()
            ->selectRaw('COALESCE(SUM(remaining), 0) n, MIN(expires_on) d')->first();

        return [
            'points' => max(0, $points),
            'value' => LfeenPoints::value(max(0, $points)),
            'earn_rate' => $s['earn_rate'],
            'min_redeem' => $s['min_redeem'],
            'can_redeem' => $points > 0 && $points >= max(1, $s['min_redeem']),
            'expiring' => (int) $soon->n > 0 ? ['points' => (int) $soon->n, 'on' => \Illuminate\Support\Carbon::parse($soon->d)] : null,
            'stores' => $stores,
            'history' => LfeenPointTransaction::where('customer_account_id', $account->id)->latest()->latest('id')->limit(5)->get()
                ->map(fn ($t) => ['type' => __(LfeenPointTransaction::TYPES[$t->type] ?? $t->type), 'points' => (int) $t->points, 'at' => $t->created_at,
                    'store' => $names[$t->establishment_id] ?? null])->all(), // اسم المتجر الظاهر للجمهور من بطاقته
        ];
    }

    /** بطاقة متجر واحد: كل حقل null حين لا يفعّله المتجر أو قيمته صفر */
    public static function card(Party $party, ?OnlineStore $store = null): array
    {
        $est = $party->establishment;
        $loyalty = Loyalty::enabled($est) ? Loyalty::settings($est) : null;
        $points = $loyalty ? (int) $party->loyalty_points : 0;
        $balances = CustomerHub::cards($party);
        $order = CustomerHub::lastOrder($party);

        $rewards = $balances->where('type', 'promo')->map(fn ($c) => ['type' => 'voucher', 'label' => __('قسيمة شرائية'),
            'amount' => round((float) $c->balance, 2), 'expires' => $c->expires_on, 'url' => \App\Support\StoreDomain::route('gift-cards.public', $c->public_token, true, $est)])->values()->all();
        // مكافآت «صنف مجاني» المعلّقة من بطاقة الزيارات (TAS-3407): تُستبدل عند الكاشير
        foreach ($loyalty ? CustomerGoals::pendingItems($party) : [] as $it) {
            $rewards[] = ['type' => 'item', 'label' => $it['label'], 'amount' => null, 'expires' => null, 'url' => null];
        }
        if ($loyalty && $points > 0 && $points >= max(1, $loyalty['min_redeem'])) {
            $rewards[] = ['type' => 'points', 'label' => __('نقاطك تكفي للاستبدال'), 'amount' => round($points * $loyalty['point_value'], 2), 'expires' => null, 'url' => null];
        }

        return [
            'establishment_id' => $est->id,
            // اسم المتجر الظاهر للجمهور (لا الاسم القانوني للمنشأة إلا حين لا متجر ولا علامة)
            'store' => $store?->title() ?? ($est->brand_name ?: $est->name),
            'points' => $points > 0 ? $points : null,
            'points_value' => $points > 0 ? round($points * $loyalty['point_value'], 2) : null,
            'tier' => $loyalty ? self::tier($party) : null,
            'stamps' => $loyalty ? self::stamps($party) : [],
            // رصيد بطاقات الهدية والاسترجاع (القسائم في المكافآت)، والمدفوع مسبقًا منفصلًا (TAS-3372)، والرصيد الدائن في حساب العميل
            'balance' => ($b = round((float) $balances->whereNotIn('type', ['promo', 'prepaid'])->sum('balance'), 2)) > 0 ? $b : null,
            'prepaid' => ($pp = round((float) $balances->where('type', 'prepaid')->sum('balance'), 2)) > 0 ? $pp : null,
            // الكاش باك (TAS-3373) مستقل عن النقاط، ويظهر متى فعّله المتجر فقط
            'cashback' => \App\Services\Cashback::enabled($est) && ($cb = round((float) $party->cashback_balance, 2)) > 0 ? $cb : null,
            'credit' => ($c = round(max(0, -(float) $party->balance), 2)) > 0 ? $c : null,
            'order' => $order ? ['number' => $order['number'], 'label' => $order['label'], 'open' => $order['open'], 'url' => $order['url']] : null,
            'rewards' => $rewards,
            'card_url' => WalletPass::for($party)->publicUrl(),
            'store_url' => $store?->url(),
        ];
    }

    /** المستوى الحالي والتالي والمتبقي له من مشتريات آخر 12 شهرًا @return array{name: ?string, next: ?string, remaining: ?float}|null */
    private static function tier(Party $party): ?array
    {
        $tiers = Loyalty::tiers($party->establishment);
        if (! $tiers) {
            return null;
        }
        $spend = Loyalty::yearSpend($party->establishment_id, [$party->id])[$party->id] ?? 0.0;
        $current = Loyalty::tierOf($tiers, $spend);
        $next = collect($tiers)->first(fn ($t) => $t['min'] > $spend + 0.004);

        return $current || $next ? ['name' => $current['name'] ?? null, 'next' => $next['name'] ?? null, 'remaining' => $next ? round($next['min'] - $spend, 2) : null] : null;
    }

    /** بطاقات الأختام الفعّالة (أهداف الزيارات والأصناف) @return list<array{label: string, have: int, of: int, reward: string}> */
    private static function stamps(Party $party): array
    {
        return array_values(array_map(fn ($g) => ['label' => $g['name'] ?: $g['label'], 'have' => (int) floor($g['into']), 'of' => $g['stamps'], 'reward' => $g['reward']],
            array_filter(CustomerGoals::progressAll($party), fn ($g) => $g['stamps'] !== null)));
    }
}
