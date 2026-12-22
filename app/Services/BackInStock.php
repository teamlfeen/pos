<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Party;
use App\Models\Product;
use App\Models\ProductAlert;
use App\Models\WalletPass;
use App\Support\BranchBrand;
use App\Wallet\CardDesign;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «غير متاح حاليًا» و«نبّهني عند الإتاحة» (TAS-3409).
 * الصنف (أو أصله صاحب الأحجام) موقوف بـ unavailable_at حتى يتيحه التاجر أو يحين back_at. من ينتظره في المنيو يُسجَّل
 * برقم جواله مرة واحدة لكل صنف، وعند الإتاحة يصله إشعار واحد: على بطاقة المحفظة إن كانت مضافة، وإلا برسالة نصية.
 */
class BackInStock
{
    /** الصنف موقوف هو أو أصله */
    public static function unavailable(Product $p): bool
    {
        return $p->isUnavailable() || ($p->parent_id && $p->parent?->isUnavailable());
    }

    /** موعد العودة المتوقع (للمنيو): موعد الصنف أو أصله، بتوقيت العرض */
    public static function backAt(Product $p): ?string
    {
        $at = $p->isUnavailable() ? $p->back_at : ($p->parent?->isUnavailable() ? $p->parent->back_at : null);

        return $at?->tz(config('app.display_timezone'))->locale(app()->getLocale())->translatedFormat(app()->getLocale() === 'en' ? 'j M, g:i a' : 'j F، g:i a');
    }

    /** تسجيل الانتظار: الصنف من المنشأة نفسها وموقوف الآن، والرقم مرة واحدة لكل صنف (تسجيل جديد بعد إشعار سابق ينتظر من جديد) */
    public static function subscribe(Branch $branch, int $productId, string $phone, ?Party $party): ProductAlert
    {
        $p = Product::with('parent')->where(['establishment_id' => $branch->establishment_id, 'is_active' => true])->find($productId);
        if (! $p || ! self::unavailable($p)) {
            throw ValidationException::withMessages(['product_id' => __('الصنف متاح الآن، فاطلبه مباشرة.')]);
        }

        return ProductAlert::query()->updateOrCreate(['product_id' => $p->id, 'phone' => $phone], [
            'establishment_id' => $branch->establishment_id, 'branch_id' => $branch->id, 'party_id' => $party?->id,
            'locale' => app()->getLocale() === 'en' ? 'en' : 'ar', 'notified_at' => null, 'channel' => null,
        ]);
    }

    /** يرسل الإشعار لكل من ينتظر الصنف أو أحجامه، مرة واحدة لكل تسجيل */
    public static function notify(int $productId): int
    {
        $p = Product::withoutGlobalScope('templates')->find($productId);
        if (! $p || $p->isUnavailable()) {
            return 0;
        }
        $ids = $p->has_variants ? Product::query()->where('parent_id', $p->id)->pluck('id')->push($p->id) : collect([$p->id]);
        $sent = 0;
        ProductAlert::with(['product.parent', 'branch.establishment', 'party'])->whereIn('product_id', $ids)->whereNull('notified_at')->orderBy('id')
            ->chunkById(100, function (Collection $alerts) use (&$sent) {
                foreach ($alerts as $a) {
                    // الحجم الموقوف بنفسه ينتظر إتاحته هو
                    if (! $a->product || self::unavailable($a->product)) {
                        continue;
                    }
                    // قفل السجل: لا يصل الإشعار مرتين لو عملت مهمتان معًا
                    $claimed = DB::table('product_alerts')->where('id', $a->id)->whereNull('notified_at')->update(['notified_at' => now(), 'updated_at' => now()]);
                    if ($claimed) {
                        $a->forceFill(['channel' => self::deliver($a)])->save();
                        $sent++;
                    }
                }
            });

        return $sent;
    }

    /** بطاقة المحفظة المضافة أولًا (بلا تكلفة رسالة)، وإلا رسالة نصية من رصيد المنشأة */
    private static function deliver(ProductAlert $a): string
    {
        $branch = $a->branch;
        $est = $branch?->establishment ?? $a->product->establishment;
        $locale = $a->locale === 'en' ? 'en' : 'ar';
        $p = $a->product;
        $name = $p->parent_id && $p->parent
            ? trim((($locale === 'en' && filled($p->parent->name_en)) ? $p->parent->name_en : $p->parent->name).' — '.(($locale === 'en' && filled($p->variant_en)) ? $p->variant_en : $p->variantLabel()), ' —')
            : (($locale === 'en' && filled($p->name_en)) ? $p->name_en : $p->name);
        $store = $branch ? BranchBrand::name($branch, $est) : '';
        $text = __('«:name» متاح الآن في :store. اطلبه من المنيو: :url', ['name' => $name, 'store' => $store, 'url' => $branch?->menuUrl() ?? ''], $locale);
        $text = \App\Support\MessageTexts::apply($est, 'back_in_stock', $text, ['product' => $name, 'store' => $store, 'url' => $branch?->menuUrl() ?? '']);

        $pass = $a->party_id ? WalletPass::query()->where(['kind' => 'member', 'party_id' => $a->party_id])->first() : null;
        if ($pass && ($pass->google_issued_at || $pass->devices()->exists()) && CardDesign::for($est)['notify']) {
            // تعذّر تحديث البطاقة لا يمنع تسجيل الإشعار (يُعاد من طابور البطاقة نفسه)
            rescue(fn () => WalletPass::refreshFor($a->party, $text));

            return 'wallet';
        }

        return Outbox::send($est, $a->phone, $text, 'back_in_stock') ? 'sms' : 'failed';
    }

    /** الأصناف التي حان موعد عودتها: تُتاح، فيُرسل إشعارها من حدث الحفظ */
    public static function release(): int
    {
        $n = 0;
        Product::withoutGlobalScope('templates')->whereNotNull('unavailable_at')->whereNotNull('back_at')->where('back_at', '<=', now())
            ->each(function (Product $p) use (&$n) {
                $p->forceFill(['unavailable_at' => null, 'back_at' => null])->save();
                $n++;
            });

        return $n;
    }

    /** «بانتظار الإتاحة» في لوحة التحكم: لكل صنف عدد من ينتظره ولم يصله إشعار */
    public static function waiting(int $establishmentId): Collection
    {
        return ProductAlert::query()->where('establishment_id', $establishmentId)->whereNull('notified_at')
            ->select('product_id', DB::raw('COUNT(*) as waiting'), DB::raw('MAX(created_at) as last_at'))->groupBy('product_id')
            ->orderByDesc('waiting')->get()->keyBy('product_id');
    }
}
