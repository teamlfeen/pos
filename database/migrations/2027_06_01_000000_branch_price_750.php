<?php

use App\Models\PlatformSetting;
use App\Platform\ServicePricing;
use Illuminate\Database\Migrations\Migration;

/**
 * سعر الفرع الإضافي 750 ريال سنويًا و90 شهريًا (طلب حسن 23/12، TAS-3866)، والمتجر الإلكتروني فرع يُحسب مثله.
 * يرفع السعر المحفوظ في لوحة المنصة إن كان أقل، ثم من يرتفع سعره بفروعه الحالية يبقى على السعر القديم حتى نهاية فترته
 * وما لا يقل عن 14 يومًا، ويُشعر. لا تغيير في المخطط.
 */
return new class extends Migration
{
    public function up(): void
    {
        $saved = PlatformSetting::get('service_pricing');
        // السعر السابق: المحفوظ من لوحة المنصة، وإلا الافتراضي السابق (30 شهريًا و300 سنويًا)
        $old = ['monthly' => (float) ($saved['unified']['branch_monthly'] ?? 30), 'yearly' => (float) ($saved['unified']['branch_yearly'] ?? 300)];
        if (isset($saved['unified'])) {
            $saved['unified']['branch_monthly'] = max($old['monthly'], 90.0);
            $saved['unified']['branch_yearly'] = max($old['yearly'], 750.0);
            PlatformSetting::put('service_pricing', $saved);
        }
        ServicePricing::announceBranchPrice($old);
    }

    public function down(): void {}
};
