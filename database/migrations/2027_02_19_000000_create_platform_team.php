<?php

use App\Platform\AdminAccess;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * فريق المنصة (TAS-3177): أقسام وأدوار بصلاحيات لكل مجال في /admin، ولكل مشرف قسم ودور ومسمى، ودعوة بالبريد،
 * وسجل لتغييرات الفريق، وإسناد تذاكر الدعم إلى مشرف. المشرفون الحاليون يأخذون دور «مدير المنصة» فلا يفقد أحد صلاحياته.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('head_id')->nullable(); // platform_admins.id
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('platform_roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('description', 255)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('platform_departments')->nullOnDelete();
            $table->boolean('full_access')->default(false);
            $table->boolean('is_system')->default(false);
            $table->json('permissions');
            $table->timestamps();
        });

        Schema::table('platform_admins', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('phone')->constrained('platform_departments')->nullOnDelete();
            $table->foreignId('role_id')->nullable()->after('department_id')->constrained('platform_roles')->nullOnDelete();
            $table->string('job_title', 80)->nullable()->after('role_id');
            $table->string('invite_token', 64)->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('password_set_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
        });

        Schema::create('platform_team_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('platform_admins')->nullOnDelete();
            $table->string('subject_type', 20); // admin | role | department
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_name', 120);
            $table->string('action', 30);
            $table->json('details')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['subject_type', 'subject_id']);
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('assigned_admin_id')->nullable()->constrained('platform_admins')->nullOnDelete();
        });

        $owner = AdminAccess::seedDefaults();
        $management = DB::table('platform_roles')->where('id', $owner)->value('department_id');
        DB::table('platform_admins')->whereNull('role_id')->update(['role_id' => $owner, 'department_id' => $management, 'password_set_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assigned_admin_id');
        });
        Schema::dropIfExists('platform_team_changes');
        Schema::table('platform_admins', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
            $table->dropConstrainedForeignId('department_id');
            $table->dropColumn(['job_title', 'invite_token', 'invited_at', 'password_set_at', 'created_by']);
        });
        Schema::dropIfExists('platform_roles');
        Schema::dropIfExists('platform_departments');
    }
};
