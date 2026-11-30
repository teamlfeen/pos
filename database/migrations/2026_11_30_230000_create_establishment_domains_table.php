<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * نطاقات المنشأة لكل غرض (TAS-2730): الأساسي (الدخول ونقطة البيع والروابط العامة)، والمتجر الإلكتروني، والمنيو الإلكتروني.
 * نطاق واحد لكل غرض، والنطاق فريد على المنصة كلها. وينقل نطاق establishments.custom_domain الحالي ليكون «الأساسي».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('establishment_domains', function (Blueprint $t) {
            $t->id();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 20);
            $t->string('domain', 190)->unique();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamps();
            $t->unique(['establishment_id', 'purpose']);
        });

        $now = now();
        foreach (DB::table('establishments')->whereNotNull('custom_domain')->get(['id', 'custom_domain', 'domain_verified_at', 'domain_checked_at', 'domain_error']) as $e) {
            DB::table('establishment_domains')->insert([
                'establishment_id' => $e->id, 'purpose' => 'main', 'domain' => $e->custom_domain,
                'verified_at' => $e->domain_verified_at, 'checked_at' => $e->domain_checked_at, 'error' => $e->domain_error,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('establishments', function (Blueprint $t) {
            $t->dropUnique(['custom_domain']);
        });
        Schema::table('establishments', function (Blueprint $t) {
            $t->dropColumn(['custom_domain', 'domain_verified_at', 'domain_checked_at', 'domain_error']);
        });
    }

    public function down(): void
    {
        Schema::table('establishments', function (Blueprint $t) {
            $t->string('custom_domain', 190)->nullable()->unique();
            $t->timestamp('domain_verified_at')->nullable();
            $t->timestamp('domain_checked_at')->nullable();
            $t->string('domain_error', 255)->nullable();
        });
        foreach (DB::table('establishment_domains')->where('purpose', 'main')->get() as $d) {
            DB::table('establishments')->where('id', $d->establishment_id)->update([
                'custom_domain' => $d->domain, 'domain_verified_at' => $d->verified_at, 'domain_checked_at' => $d->checked_at, 'domain_error' => $d->error,
            ]);
        }
        Schema::dropIfExists('establishment_domains');
    }
};
