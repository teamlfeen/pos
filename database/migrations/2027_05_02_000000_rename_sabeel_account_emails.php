<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * «sabeel» لا يظهر لأحد (طلب حسن، TAS-3692): بريد حسابات المعاينة يصير ‎@demo.lfeen.com، وحسابات البيانات التجريبية ‎@lfeen.test.
     * الحساب الذي يوجد بريده الجديد مسبقًا يبقى كما هو (لا تعارض مع الفهرس الفريد).
     */
    private const MAP = ['@demo.sabeel.sa' => '@demo.lfeen.com', '@sabeel.test' => '@lfeen.test'];

    public function up(): void
    {
        $this->rename(self::MAP);
    }

    public function down(): void
    {
        $this->rename(array_flip(self::MAP));
    }

    private function rename(array $map): void
    {
        foreach ($map as $from => $to) {
            DB::table('users')->where('email', 'like', '%'.$from)->orderBy('id')->get(['id', 'email'])->each(function ($u) use ($from, $to) {
                $email = substr($u->email, 0, -strlen($from)).$to;
                if (! DB::table('users')->where('email', $email)->exists()) {
                    DB::table('users')->where('id', $u->id)->update(['email' => $email]);
                }
            });
        }
    }
};
