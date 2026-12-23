<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\User;
use App\Platform\PlanLimits;

/**
 * المتجر الإلكتروني فرع من فروع المنشأة (طلب حسن 23/12، TAS-3866): كل متجر جديد يأخذ فرعًا من نوع «متجر إلكتروني»
 * (site_type = cloud) خاصًا به، فيُحسب في الاشتراك كأي فرع (ExtraCharges عند إنشاء الفرع). الفرع بلا مقر ولا صندوق:
 * موقع التجهيز من مخزون المحل، والطلب يُفوتر من صندوق فرع الموقع الذي جُهّز منه (OnlineOrderService).
 * المتاجر القائمة على فرع محل تبقى كما هي.
 */
class StoreBranch
{
    /** هل الفرع فيه قناة «متجر إلكتروني» (BranchChannels) ولا متجر عليه (غير المتجر المستثنى) */
    public static function isFree(Branch $branch, ?OnlineStore $except = null): bool
    {
        return $branch->hasChannel('store') && ! OnlineStore::query()->shops()->where('branch_id', $branch->id)
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->exists();
    }

    /** ينشئ فرع «متجر إلكتروني» باسم المتجر، على نشاط الفرع الرئيسي، ومالكو المنشأة فيه */
    public static function create(Establishment $est, string $name): Branch
    {
        app(PlanLimits::class)->assertCanAdd($est->id, 'branches', 'branch_id');
        $main = Branch::where('establishment_id', $est->id)->orderBy('id')->first();
        $branch = Branch::create([
            'establishment_id' => $est->id, 'activity_id' => $main?->activity_id, 'code' => self::code($est->id),
            'name' => mb_substr($name, 0, 120), 'site_type' => 'cloud', 'channels' => ['store'], 'is_active' => true,
        ]);
        $owners = User::where('establishment_id', $est->id)->where('role', 'owner')->pluck('id');
        $branch->users()->attach($owners->mapWithKeys(fn ($id) => [$id => ['role' => 'owner']])->all());

        return $branch;
    }

    /** رمز فرع غير مستخدم في المنشأة: WEB، WEB2، WEB3… */
    private static function code(int $estId): string
    {
        $used = Branch::withTrashed()->where('establishment_id', $estId)->pluck('code')->map(fn ($c) => strtoupper((string) $c))->all();
        for ($i = 1; in_array($code = 'WEB'.($i > 1 ? $i : ''), $used, true); $i++);

        return $code;
    }
}
