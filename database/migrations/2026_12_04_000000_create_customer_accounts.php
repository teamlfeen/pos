<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * حساب العميل الموحّد على المنصة (TAS-2926): حساب واحد برقم الجوال يدخل به كل المتاجر،
 * وربطه بسجل العميل (party) في كل منشأة عند موافقته، ودفتر عناوين واحد للحساب.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->unique();
            $t->string('phone', 20)->unique();
            $t->string('name', 120);
            $t->string('email', 190)->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
        });

        Schema::create('customer_account_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $t->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('party_id')->constrained()->cascadeOnDelete();
            $t->timestamp('consented_at');
            $t->timestamps();
            $t->unique(['customer_account_id', 'establishment_id'], 'cust_links_account_est_unique');
            $t->index(['establishment_id', 'party_id'], 'cust_links_est_party_index');
        });

        Schema::create('customer_account_addresses', function (Blueprint $t) {
            $t->id();
            $t->string('public_id', 24)->unique();
            $t->foreignId('customer_account_id')->constrained()->cascadeOnDelete();
            $t->string('label', 100);
            $t->string('short_address', 8)->nullable();
            $t->string('region', 60)->nullable();
            $t->string('city', 100)->nullable();
            $t->string('district', 100)->nullable();
            $t->string('street', 150)->nullable();
            $t->string('building', 20)->nullable();
            $t->string('additional_number', 4)->nullable();
            $t->string('postal_code', 5)->nullable();
            $t->string('details')->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('contact_name', 100)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });

        // رموز الدخول صارت للمنصة: رمز من صفحة «حسابي» لا يخص منشأة
        Schema::table('store_login_codes', function (Blueprint $t) {
            $t->index(['phone', 'created_at']);
        });
        Schema::table('store_login_codes', function (Blueprint $t) {
            $t->foreignId('establishment_id')->nullable()->change();
        });

        $this->migrateCustomers();
    }

    /** العملاء الحاليون الذين طلبوا من متجر: حساب لكل جوال، وربطه بسجله في كل منشأة طلب منها (موافقته بأول طلب) */
    private function migrateCustomers(): void
    {
        $rows = DB::table('online_orders')->join('parties', 'parties.id', '=', 'online_orders.party_id')
            ->whereNotNull('parties.phone')->where('parties.phone', '!=', '')
            ->groupBy('parties.id', 'parties.phone', 'parties.name', 'parties.email', 'parties.establishment_id')
            ->select('parties.id', 'parties.phone', 'parties.name', 'parties.email', 'parties.establishment_id', DB::raw('MIN(online_orders.created_at) as first_at'), DB::raw('MAX(online_orders.created_at) as last_at'))
            ->get()->groupBy('phone');
        foreach ($rows as $phone => $parties) {
            $latest = $parties->sortByDesc('last_at')->first();
            $now = now();
            $accountId = DB::table('customer_accounts')->insertGetId([
                'public_id' => Str::lower(Str::random(20)), 'phone' => mb_substr((string) $phone, 0, 20), 'name' => mb_substr((string) $latest->name, 0, 120),
                'email' => $parties->pluck('email')->filter()->first(), 'created_at' => $now, 'updated_at' => $now,
            ]);
            foreach ($parties->groupBy('establishment_id') as $est => $same) {
                $first = $same->sortBy('first_at')->first();
                DB::table('customer_account_links')->insert([
                    'customer_account_id' => $accountId, 'establishment_id' => $est, 'party_id' => $first->id,
                    'consented_at' => $first->first_at ?? $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('store_login_codes', function (Blueprint $t) {
            $t->dropIndex(['phone', 'created_at']);
        });
        Schema::dropIfExists('customer_account_addresses');
        Schema::dropIfExists('customer_account_links');
        Schema::dropIfExists('customer_accounts');
    }
};
