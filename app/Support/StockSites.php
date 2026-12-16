<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\StockTransfer;
use App\Models\TransferRequest;
use Illuminate\Support\Facades\Cache;

/**
 * تحويل المخزون وطلبات التحويل (TAS-3532، طلب حسن): تظهر فقط عندما يكون للمنشأة فرعان فعليان أو أكثر
 * (محل، مستودع، معرض…)، فالمتجر أو المنيو السحابي لا يُحسب، ولا صالة الفرع الواحد ومخزنه.
 * وتبقى ظاهرة ما دام هناك تحويل أو طلب مفتوح لم يكتمل (حتى يُستلم أو يُصرف بعد إيقاف أحد الفرعين).
 */
final class StockSites
{
    /** صفحات الصلاحيات وبادئات المسارات التابعة للتحويل */
    public const PAGES = ['transfers', 'transfer-requests'];

    public const ROUTES = ['transfers.', 'transfer-requests.'];

    /** عدد الفروع الفعّالة غير السحابية التي لها موقع مخزني فعّال (المستودع المستقل فرع من نوع مستودع) */
    public static function physicalCount(?Establishment $est): int
    {
        if (! $est) {
            return 0;
        }

        return Branch::query()->where('establishment_id', $est->id)->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('site_type')->orWhere('site_type', '!=', 'cloud'))
            ->whereHas('locations', fn ($l) => $l->where('is_active', true))
            ->count();
    }

    /**
     * تُحسب مرة لكل طلب (القائمة والصلاحيات والتنبيهات تسأل عنها كثيرًا)، وتُحفظ دقيقة لكل منشأة
     * فلا تضيف استعلامًا لكل صفحة. يمسحها حفظ الفرع أو الموقع أو التحويل أو الطلب (forget) فيظهر التحويل فور إضافة فرع.
     */
    public static function canTransfer(?Establishment $est): bool
    {
        if (! $est) {
            return false;
        }
        $cache = app()->bound('request') ? request()->attributes : null;
        $key = 'stock-sites.'.$est->id;
        if ($cache?->has($key)) {
            return $cache->get($key);
        }
        $on = Cache::remember(self::key($est->id), 60, fn () => self::physicalCount($est) >= 2
            || StockTransfer::query()->where('establishment_id', $est->id)->whereIn('status', ['draft', 'sent'])->exists()
            || TransferRequest::query()->where('establishment_id', $est->id)->whereIn('status', ['pending', 'sent'])->exists());
        $cache?->set($key, $on);

        return $on;
    }

    public static function forget(?int $establishmentId): void
    {
        if ($establishmentId) {
            Cache::forget(self::key($establishmentId));
            if (app()->bound('request')) {
                request()->attributes->remove('stock-sites.'.$establishmentId);
            }
        }
    }

    private static function key(int $establishmentId): string
    {
        return 'stock-sites:'.$establishmentId;
    }

    public static function isRoute(?string $route): bool
    {
        return $route !== null && collect(self::ROUTES)->contains(fn ($p) => str_starts_with($route, $p));
    }

    /** صفحات الصلاحيات المخفية عن هذه المنشأة */
    public static function hiddenPages(?Establishment $est): array
    {
        return self::canTransfer($est) ? [] : self::PAGES;
    }
}
