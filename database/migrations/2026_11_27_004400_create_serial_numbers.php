<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * تتبع الأرقام التسلسلية / IMEI (جوالات، أجهزة، إلكترونيات): كل قطعة لها رقم،
 * يُسجّل عند الشراء، ويتنقل بين المواقع، ويُباع لعميل بفاتورة، ويرجع بالمرتجع — وسجل كامل لكل رقم.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $t) {
            $t->boolean('track_serials')->default(false)->after('track_batches');
        });
        Schema::table('purchase_items', fn (Blueprint $t) => $t->json('serials')->nullable());
        Schema::table('invoice_items', fn (Blueprint $t) => $t->json('serials')->nullable());
        Schema::create('serial_numbers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('serial', 60);
            // in_stock | in_transit | sold | supplier_return | removed
            $t->string('status', 20)->default('in_stock');
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('cost', 14, 4)->default(0);
            $t->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $t->date('received_on')->nullable();
            $t->timestamp('sold_at')->nullable();
            $t->string('note', 255)->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'serial']);
            $t->index(['product_id', 'location_id', 'status']);
        });
        Schema::create('serial_moves', function (Blueprint $t) {
            $t->id();
            $t->foreignId('serial_number_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_movement_id')->constrained()->cascadeOnDelete();
            $t->smallInteger('direction'); // 1 داخل، -1 خارج
            $t->string('status', 20);
            $t->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('serial_moves');
        Schema::dropIfExists('serial_numbers');
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('serials'));
        Schema::table('purchase_items', fn (Blueprint $t) => $t->dropColumn('serials'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('track_serials'));
    }
};
