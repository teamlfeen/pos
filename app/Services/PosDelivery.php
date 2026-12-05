<?php

namespace App\Services;

use App\Models\Party;
use App\Models\ShippingCarrier;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * توصيل سطور فاتورة نقطة البيع (TAS-2911): عنوان من عناوين العميل، ومنفذ التوصيل (مندوب المحل أو شركة شحن أو يُحدَّد لاحقًا).
 * يُحفظ نسخة في invoices.meta.delivery فلا يتغير بتعديل ملف العميل لاحقًا، ويظهر في ورقة الفسح والطباعة وصفحة الفاتورة.
 */
class PosDelivery
{
    public const CHANNELS = ['driver' => 'مندوب المحل', 'carrier' => 'شركة توصيل', 'pending' => 'يُحدَّد لاحقًا'];

    /** مندوبو الفرع (صلاحية التوصيل) وشركات الشحن المفعّلة في متاجر المنشأة */
    public static function options(int $establishmentId, int $branchId): array
    {
        return [
            'drivers' => OnlineOrderService::drivers($establishmentId, $branchId)->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
            'carriers' => self::carriers($establishmentId)->map(fn (ShippingCarrier $c) => ['id' => $c->id, 'name' => $c->displayName()])->values()->all(),
        ];
    }

    public static function carriers(int $establishmentId): Collection
    {
        return ShippingCarrier::where('establishment_id', $establishmentId)
            ->where('is_active', true)->orderBy('id')->get()
            ->reject(fn (ShippingCarrier $c) => $c->platformStopped())
            ->unique(fn (ShippingCarrier $c) => $c->displayName())->values();
    }

    /**
     * نسخة التوصيل للفاتورة. بلا address_id (طلبات قديمة أو API) يُؤخذ العنوان الافتراضي للعميل كما في TAS-2903.
     *
     * @param  array{address_id?: ?string, channel?: ?string, driver_id?: ?int, carrier_id?: ?int, fee?: ?float, notes?: ?string}  $input
     */
    public static function resolve(Party $party, int $establishmentId, int $branchId, array $input): array
    {
        $address = null;
        if (! empty($input['address_id'])) {
            $address = $party->deliveryAddresses()->where('public_id', $input['address_id'])->first()
                ?? throw ValidationException::withMessages(['delivery.address_id' => __('عنوان التوصيل ليس من عناوين هذا العميل.')]);
        } else {
            $address = $party->deliveryAddresses()->first();
        }

        $channel = $input['channel'] ?? null;
        $driver = $carrier = null;
        if ($channel === 'driver') {
            $driver = OnlineOrderService::drivers($establishmentId, $branchId)->firstWhere('id', (int) ($input['driver_id'] ?? 0))
                ?? throw ValidationException::withMessages(['delivery.driver_id' => __('يجب أن يكون المندوب موظفًا في الفرع ولديه صلاحية التوصيل.')]);
        } elseif ($channel === 'carrier') {
            $carrier = self::carriers($establishmentId)->firstWhere('id', (int) ($input['carrier_id'] ?? 0))
                ?? throw ValidationException::withMessages(['delivery.carrier_id' => __('اختر شركة توصيل من الشركات المفعّلة في المتجر.')]);
        }

        return array_filter([
            'address_id' => $address?->public_id,
            'label' => $address?->label,
            'address' => $address?->line() ?: (collect($party->address ?? [])->filter()->join('، ') ?: null),
            'contact' => $address?->contact_name,
            'phone' => $address?->phone ?: $party->phone,
            'lat' => $address?->lat, 'lng' => $address?->lng,
            'channel' => $channel,
            'driver_id' => $driver?->id, 'driver' => $driver?->name,
            'carrier_id' => $carrier?->id, 'carrier' => $carrier?->displayName(),
            'fee' => isset($input['fee']) && (float) $input['fee'] > 0 ? round((float) $input['fee'], 2) : null,
            'notes' => $input['notes'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /** اسم المنفذ للعرض: «مندوب المحل — أحمد» أو «شركة توصيل — سمسا» */
    public static function channelLine(?array $delivery, bool $print = false): ?string
    {
        if (empty($delivery['channel'])) {
            return null;
        }
        $who = $delivery['driver'] ?? $delivery['carrier'] ?? null;
        $name = self::CHANNELS[$delivery['channel']] ?? $delivery['channel'];

        return ($print ? $name : __($name)).($who ? ' — '.$who : ''); // المطبوعات عربية دائمًا
    }
}
