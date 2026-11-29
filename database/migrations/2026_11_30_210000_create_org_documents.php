<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * وثائق المنشأة والفروع (السجل التجاري، والشهادة الضريبية، ورخصة البلدية، والدفاع المدني…) بمرفقاتها.
 * التجديد ينشئ وثيقة جديدة تحل محل القديمة (replaces_id)، والقديمة تبقى في السجل (archived_at).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('org_documents', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->nullable()->unique();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained()->cascadeOnDelete(); // فارغ = وثيقة المنشأة
            $t->string('type', 30);
            $t->string('title', 120)->nullable(); // اسم النوع المخصص (type = other)
            $t->string('number', 60)->nullable();
            $t->string('issuer', 120)->nullable();
            $t->date('issued_on')->nullable();
            $t->date('expires_on')->nullable();
            $t->unsignedSmallInteger('alert_days')->default(30);
            $t->string('notes', 500)->nullable();
            $t->foreignId('replaces_id')->nullable()->constrained('org_documents')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['establishment_id', 'archived_at', 'expires_on']);
        });

        Schema::create('org_document_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('org_document_id')->constrained()->cascadeOnDelete();
            $t->string('path');
            $t->string('name', 190);
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('org_document_files');
        Schema::dropIfExists('org_documents');
    }
};
