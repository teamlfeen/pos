<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * بيانات صاحب الهوية في طلب توثيق العمل الحر (TAS-3052): تاريخ الميلاد وانتهاء الهوية (ميلادي محسوب، والهجري كما كُتب)،
 * والجنسية، وصورة الهوية، وما أعاده نفاذ منها
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->date('legal_birth_date')->nullable()->after('legal_id_role');
            $t->string('legal_birth_hijri', 10)->nullable()->after('legal_birth_date');
            $t->date('legal_id_expiry')->nullable()->after('legal_birth_hijri');
            $t->string('legal_id_expiry_hijri', 10)->nullable()->after('legal_id_expiry');
            $t->char('legal_nationality', 2)->nullable()->after('legal_id_expiry_hijri');
            $t->string('legal_id_image_path')->nullable()->after('legal_nationality');
            $t->string('legal_id_image_name', 180)->nullable()->after('legal_id_image_path');
            $t->json('legal_nafath_data')->nullable()->after('legal_nafath_at');
        });
    }

    public function down(): void
    {
        Schema::table('establishments', fn (Blueprint $t) => $t->dropColumn([
            'legal_birth_date', 'legal_birth_hijri', 'legal_id_expiry', 'legal_id_expiry_hijri', 'legal_nationality',
            'legal_id_image_path', 'legal_id_image_name', 'legal_nafath_data',
        ]));
    }
};
