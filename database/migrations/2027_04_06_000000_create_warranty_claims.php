<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مطالبات الضمان (TAS-3447): عميل رجع بجهاز تعطل وضمانه سارٍ، فيُسجَّل العطل والإجراء،
 * ويختار الموظف مدة الضمان بعدها: ضمان جديد كامل من يوم المطالبة، أو إكمال المدة المتبقية.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warranty_claims', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('issue', 500);
            $table->string('resolution', 10); // repair | replace | agent
            $table->string('term', 10); // restart = ضمان جديد من اليوم، continue = المدة المتبقية
            $table->date('claimed_on');
            $table->date('previous_ends_on');
            $table->date('ends_on');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warranty_claims');
    }
};
