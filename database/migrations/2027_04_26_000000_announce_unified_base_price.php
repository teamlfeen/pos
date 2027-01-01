<?php

use App\Platform\ServicePricing;
use Illuminate\Database\Migrations\Migration;

/**
 * السعر الأساسي الموحد (TAS-3635): يُفعَّل بالإعداد الافتراضي، فمن يرتفع سعره من المشتركين بالخدمات يبقى على سعره
 * حتى نهاية فترته وما لا يقل عن 14 يومًا، ويُشعر. لا تغيير في المخطط.
 */
return new class extends Migration
{
    public function up(): void
    {
        ServicePricing::announceUnified();
    }

    public function down(): void {}
};
