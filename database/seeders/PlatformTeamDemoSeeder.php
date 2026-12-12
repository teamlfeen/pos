<?php

namespace Database\Seeders;

use App\Models\Conversation;
use App\Models\PlatformAdmin;
use App\Models\PlatformDepartment;
use App\Models\PlatformRole;
use Illuminate\Database\Seeder;

/** فريق منصة تجريبي (TAS-3177) لنسخة العرض فقط: `php artisan db:seed --class=PlatformTeamDemoSeeder` (كلمة المرور Team@12345) */
class PlatformTeamDemoSeeder extends Seeder
{
    public function run(): void
    {
        $people = [
            ['ريم الحربي', 'reem@lfeen.test', 'أخصائية خدمة عملاء', 'موظف خدمة العملاء', true],
            ['فهد العتيبي', 'fahad@lfeen.test', 'أخصائي خدمة عملاء', 'موظف خدمة العملاء', true],
            ['نورة القحطاني', 'noura@lfeen.test', 'مشرفة خدمة العملاء', 'مشرف خدمة العملاء', true],
            ['سلمان الدوسري', 'salman@lfeen.test', 'مسؤول مبيعات', 'مسؤول مبيعات', true],
            ['هيا الشمري', 'haya@lfeen.test', 'محاسبة', 'محاسب', true],
            ['ماجد الزهراني', 'majed@lfeen.test', 'مهندس تكاملات', 'مسؤول التكاملات', false],
        ];
        foreach ($people as [$name, $email, $title, $roleName, $joined]) {
            $role = PlatformRole::where('name', $roleName)->firstOrFail();
            $admin = PlatformAdmin::query()->firstOrNew(['email' => $email]);
            $admin->forceFill(['name' => $name, 'job_title' => $title, 'role_id' => $role->id, 'department_id' => $role->department_id, 'password' => 'Team@12345', 'is_active' => true,
                'password_set_at' => $joined ? now() : null, 'invite_token' => $joined ? null : hash('sha256', 'demo'), 'invited_at' => now(), 'last_login_at' => $joined ? now()->subHours(rand(1, 72)) : null])->save();
        }
        $cs = PlatformDepartment::where('name', 'خدمة العملاء')->first();
        $cs?->update(['head_id' => PlatformAdmin::where('email', 'noura@lfeen.test')->value('id')]);
        PlatformAdmin::where('email', 'platform@sabeel.test')->update(['job_title' => 'المدير التنفيذي']);
        // تذاكر الدعم المفتوحة: الأولى لريم والباقي بلا مسؤول
        Conversation::where('channel', 'support')->where('status', 'open')->orderBy('id')->limit(1)->update(['assigned_admin_id' => PlatformAdmin::where('email', 'reem@lfeen.test')->value('id')]);
    }
}
