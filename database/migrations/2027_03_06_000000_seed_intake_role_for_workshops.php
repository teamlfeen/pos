<?php

use App\Models\Establishment;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;

/** دور «موظف استقبال» الجاهز للمنشآت التي تعمل بإضافة الورشة (TAS-3286) */
return new class extends Migration
{
    public function up(): void
    {
        Establishment::query()->get(['id', 'addons'])
            ->filter(fn ($e) => $e->addons === null || in_array('workshop', $e->addons, true))
            ->each(fn ($e) => Role::seedWorkshop($e->id));
    }

    public function down(): void
    {
        Role::query()->where('name', 'موظف استقبال')->where('is_system', true)->delete();
    }
};
