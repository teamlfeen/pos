<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * طلب التوثيق (TAS-2958): الوثيقة الأساسية (ملف السجل التجاري أو وثيقة العمل الحر في التخزين الخاص)،
 * وهوية المالك أو المفوض (الرقم والاسم كما في الهوية). لا يُرسل طلب بلاهما.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->string('legal_doc_path')->nullable()->after('legal_reviewed_by');
            $t->string('legal_doc_name', 180)->nullable()->after('legal_doc_path');
            $t->string('legal_doc_type', 12)->nullable()->after('legal_doc_name');
            $t->string('legal_id_number', 10)->nullable()->after('legal_doc_type');
            $t->string('legal_id_name', 150)->nullable()->after('legal_id_number');
            $t->string('legal_id_role', 10)->nullable()->after('legal_id_name');
        });

        // الطلبات القائمة بلا وثيقة ولا هوية لا تُعتمد بعد اليوم: تعود «بلا توثيق» حتى يكمّلها التاجر (المعتمد يبقى كما هو)
        DB::table('establishments')->where('legal_status', 'pending')->update(['legal_status' => 'none']);
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropColumn(['legal_doc_path', 'legal_doc_name', 'legal_doc_type', 'legal_id_number', 'legal_id_name', 'legal_id_role']);
        });
    }
};
