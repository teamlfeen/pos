<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // دليل الحسابات (شجرة): الحسابات التجميعية للعرض، والقيود على الحسابات الفرعية فقط
        Schema::create('ledger_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('ledger_accounts')->nullOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->string('name_en')->nullable();
            $t->string('type', 20); // asset | liability | equity | revenue | expense
            $t->boolean('is_group')->default(false);
            $t->string('system_key', 40)->nullable(); // حسابات يرحّل عليها النظام تلقائياً
            $t->foreignId('financial_account_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->string('description', 500)->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'code']);
            $t->unique(['establishment_id', 'system_key']);
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->string('number', 30);
            $t->date('entry_date');
            $t->string('kind', 20)->default('auto'); // auto | manual | opening
            $t->string('source_kind', 30)->nullable(); // sale | credit_note | purchase | cash | payroll ...
            $t->nullableMorphs('source');
            $t->string('description', 500)->nullable();
            $t->string('reference', 100)->nullable();
            $t->decimal('total', 16, 2)->default(0);
            $t->string('status', 20)->default('posted'); // posted | void
            $t->foreignId('reversal_of_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['establishment_id', 'number']);
            $t->unique(['source_type', 'source_id', 'source_kind']);
            $t->index(['establishment_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ledger_account_id')->constrained();
            $t->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('party_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('debit', 16, 2)->default(0);
            $t->decimal('credit', 16, 2)->default(0);
            $t->string('description', 255)->nullable();
            $t->index(['ledger_account_id', 'journal_entry_id']);
            $t->index(['party_id']);
        });

        // تاريخ إقفال: لا قيود يدوية ولا تعديل قبله
        Schema::table('establishments', function (Blueprint $t) {
            $t->date('books_locked_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $t) => $t->dropColumn('books_locked_until'));
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('ledger_accounts');
    }
};
