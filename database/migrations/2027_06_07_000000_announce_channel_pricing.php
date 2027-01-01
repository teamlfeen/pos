<?php

use App\Platform\ServicePricing;
use Illuminate\Database\Migrations\Migration;

/**
 * السعر بالقناة (TAS-3926): كل قناة بعد الأولى بالسعر الأساسي بخصم 50%. من يزيد سعره من المشتركين (أكثر من قناة)
 * يبقى على سعر القناة الواحدة حتى نهاية فترته وما لا يقل عن مدة الإشعار، ويُشعر. لا تغيير في المخطط.
 */
return new class extends Migration
{
    public function up(): void
    {
        ServicePricing::announceChannels();
    }

    public function down(): void {}
};
