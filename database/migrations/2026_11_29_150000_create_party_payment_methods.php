<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // طرق دفع العميل/المورد (تحويل بنكي، محفظة، شيك، نقدًا، بطاقة) — تُضاف من صفحة الطرف بعد إنشائه
        Schema::create('party_payment_methods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10); // bank | wallet | cheque | cash | card
            $t->string('provider', 100)->nullable(); // اسم البنك أو مزود المحفظة
            $t->string('account_name', 150)->nullable(); // اسم صاحب الحساب أو المستفيد من الشيك
            $t->string('iban', 34)->nullable();
            $t->string('account_number', 40)->nullable(); // رقم الحساب أو رقم المحفظة
            $t->string('notes', 255)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
            $t->index(['party_id', 'type']);
        });

        // الآيبان المحفوظ في ملف الطرف يصير أول طريقة دفع (تحويل بنكي افتراضي)
        $now = now();
        DB::table('parties')->whereNotNull('iban')->where('iban', '<>', '')->orderBy('id')->each(function ($p) use ($now) {
            DB::table('party_payment_methods')->insert([
                'party_id' => $p->id, 'type' => 'bank', 'provider' => \App\Models\PartyPaymentMethod::bankFromIban($p->iban), 'account_name' => $p->name, 'iban' => $p->iban,
                'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('party_payment_methods');
    }
};
