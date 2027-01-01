<?php

namespace App\Courier;

use App\Models\RateCard;
use App\Models\ShipmentType;

/**
 * تسعير الشحنة من قوائم الأسعار (TAS-3370): تُختار القائمة الأخص (عقد التاجر، ثم نوع الشحن، ثم المسار المحدد، ثم داخل
 * المدينة أو بين المدن، ثم العامة)، والسعر = الأساسي + الكيلوات الزائدة (تُقرّب لأعلى) + فرق طريقة التسليم + رسوم الدفع
 * عند الاستلام + رسوم نوع الشحن.
 */
final class Rates
{
    /** توحيد اسم المدينة للمقارنة: بلا «ال» في أوله، والهمزات ألفًا، والتاء المربوطة هاءً */
    public static function city(?string $name): string
    {
        $s = mb_strtolower(trim((string) $name));
        $s = preg_replace(['/[\x{064B}-\x{0652}\x{0640}]/u', '/\s+/u'], ['', ' '], $s);
        $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);

        return preg_replace('/^ال/u', '', $s);
    }

    /** @return array{card:RateCard, weight:float, base:float, extra:float, method:float, cod:float, surcharge:float, total:float}|null */
    public static function quote(int $establishmentId, array $q): ?array
    {
        $type = isset($q['type']) ? ($q['type'] instanceof ShipmentType ? $q['type'] : ShipmentType::find($q['type'])) : null;
        $from = self::city($q['from'] ?? null);
        $to = self::city($q['to'] ?? null);
        $party = $q['party_id'] ?? null;
        $method = $q['method'] ?? 'door';

        $card = RateCard::query()->where(['establishment_id' => $establishmentId, 'is_active' => true])->orderBy('id')->get()
            ->filter(fn (RateCard $c) => ($c->party_id === null || $c->party_id === $party)
                && ($c->shipment_type_id === null || $c->shipment_type_id === $type?->id)
                && match ($c->scope) {
                    'same' => $from !== '' && $from === $to,
                    'other' => $from !== '' && $to !== '' && $from !== $to,
                    'route' => self::city($c->from_city) === $from && self::city($c->to_city) === $to,
                    default => true,
                })
            ->sortByDesc(fn (RateCard $c) => ($c->party_id ? 8 : 0) + ($c->shipment_type_id ? 4 : 0) + match ($c->scope) {
                'route' => 2, 'same', 'other' => 1, default => 0
            })
            ->first();
        if (! $card) {
            return null;
        }

        $weight = max(0, (float) ($q['weight'] ?? 0));
        $extra = max(0, (int) ceil(round($weight - $card->base_weight, 3))) * $card->extra_kg_price;
        $codAmount = max(0, (float) ($q['cod'] ?? 0));
        $cod = $codAmount > 0 ? $card->cod_fee + round($codAmount * $card->cod_percent / 100, 2) : 0;
        $methodFee = (float) ($card->method_fees[$method] ?? 0);
        $surcharge = (float) ($type?->surcharge ?? 0);
        $total = max(0, round($card->base_price + $extra + $methodFee + $cod + $surcharge, 2));

        return ['card' => $card, 'weight' => $weight, 'base' => $card->base_price, 'extra' => round($extra, 2), 'method' => $methodFee,
            'cod' => round($cod, 2), 'surcharge' => $surcharge, 'total' => $total];
    }
}
