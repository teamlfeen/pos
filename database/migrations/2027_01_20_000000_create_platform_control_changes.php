<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ضوابط المنصة لنقطة البيع والتأجير (TAS-3020): سجل لكل تغيير يثبّته فريق المنصة على منشأة أو يعيده للتاجر،
 * بالقيمة قبل وبعد ({locked, value}) ومن غيّر ومتى وسببه. القيم الحالية في establishments.settings.platform_controls.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_control_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_admin_id')->nullable();
            $table->string('control', 30);
            $table->json('old_value')->nullable();
            $table->json('new_value')->nullable();
            $table->string('reason', 300);
            $table->timestamp('created_at')->nullable();
            $table->index(['establishment_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_control_changes');
    }
};
