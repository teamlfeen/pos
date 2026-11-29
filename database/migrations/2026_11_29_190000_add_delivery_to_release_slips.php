<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** تسليم أمر الفسح: متى سُلّمت الأصناف ومن سلّمها ومن استلمها */
    public function up(): void
    {
        Schema::table('release_slips', function (Blueprint $table) {
            $table->timestamp('delivered_at')->nullable()->after('printed_by');
            $table->foreignId('delivered_by')->nullable()->after('delivered_at')->constrained('users')->nullOnDelete();
            $table->string('received_by', 120)->nullable()->after('delivered_by');
        });
    }

    public function down(): void
    {
        Schema::table('release_slips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('delivered_by');
            $table->dropColumn(['delivered_at', 'received_by']);
        });
    }
};
