<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * من دخل برمز على جواله أو بريده فقد ثبتت الوجهة: يُوثَّق الجوال والبريد لمن له دخول سابق بهذه الطريقة
 * (كان المالك يرى «غير موثّق» على جوال يدخل به كل يوم).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sms' => 'phone_verified_at', 'email' => 'email_verified_at'] as $method => $col) {
            $first = DB::table('login_events')->where(['guard' => 'web', 'event' => 'login', 'method' => $method])->whereNotNull('user_id')
                ->groupBy('user_id')->selectRaw('user_id, MIN(created_at) as at')->pluck('at', 'user_id');
            foreach ($first as $id => $at) {
                DB::table('users')->where('id', $id)->whereNull($col)->update([$col => $at]);
            }
        }
    }

    public function down(): void {}
};
