<?php

namespace App\Platform;

use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\Subscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * المنشأة التجريبية (طلب حسن #84، TAS-3043): ينشئها مشرف المنصة باسم يختاره للعروض والتجربة.
 * الدفع الإلكتروني في متجرها مفعّل ومعتمد بوضع التجربة (محاكي بطاقات HyperPay وتابي وتمارا) أيًا كانت مفاتيحها،
 * ودفعاتها mode=test فلا تدخل محفظة المتجر ولا التسويات ولا عمولات المنصة، ولا تُحسب في إحصاءات المنصة وإيراداتها.
 * اشتراكها فعّال بلا نهاية، والإضافات المدفوعة متاحة لها بلا اشتراك. يحوّلها المشرف إلى حقيقية أو يحذفها بكل بياناتها.
 */
class DemoStores
{
    /** إضافات المتجر الإلكتروني التي تُفعَّل فيها من البداية */
    public const STORE_ADDONS = ['store_coupons', 'store_online_payment', 'store_bnpl'];

    public static function is(?Establishment $est): bool
    {
        return (bool) $est?->is_demo;
    }

    /**
     * تجهيز منشأة أنشأها StoreProvisioner لتكون تجريبية: الاشتراك، وبيئة الدفع، ومتجر إلكتروني منشور بالدفع.
     * وحسابات العرض وروابط المعاينة (TAS-3182) تجريبية أيضًا: store = false لا يُنشئ متجرًا لحساب بلا متجر،
     * والمتجر الموجود تُضاف إليه إضافات الدفع.
     */
    public static function make(Establishment $est, ?PlatformAdmin $admin, bool $store = true): void
    {
        DB::transaction(function () use ($est, $admin, $store) {
            $est->forceFill(['is_demo' => true, 'addons' => $store && $est->addons !== null ? array_values(array_unique([...$est->addons, 'online_store'])) : $est->addons])->save();
            PaymentEnv::set($est, 'test', ['test'], $admin);
            $est->subscription?->update(['status' => 'active', 'ends_at' => null, 'trial_ends_at' => null, 'pay_by' => null,
                'requested_plan_id' => null, 'requested_cycle' => null, 'requested_at' => null]);
            OnlineStore::where('establishment_id', $est->id)->get()
                ->each(fn (OnlineStore $s) => $s->update(['addons' => array_values(array_unique([...(array) $s->addons, ...self::STORE_ADDONS]))]));
            if ($store && ! OnlineStore::where('establishment_id', $est->id)->exists()) {
                $branch = $est->branches()->orderBy('id')->first();
                OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $branch?->id, 'location_id' => $branch?->locations()->where('is_sellable', true)->orderBy('id')->value('id'),
                    'slug' => self::slug(), 'name' => $est->name, 'is_active' => true, 'pickup' => true, 'require_login' => false, 'addons' => self::STORE_ADDONS]);
            }
        });
    }

    /** تحويلها إلى منشأة حقيقية: الدفع بالإنتاج، والاشتراك بانتظار الدفع بمهلته المعتادة. دفعات التجربة السابقة تبقى في سجلها خارج المحفظة */
    public static function toReal(Establishment $est, ?PlatformAdmin $admin): void
    {
        DB::transaction(function () use ($est, $admin) {
            $est->forceFill(['is_demo' => false])->save();
            PaymentEnv::set($est, 'live', [], $admin);
            if ($sub = $est->subscription) {
                $sub->update(['status' => 'pending', 'ends_at' => null, 'trial_ends_at' => null, 'pay_by' => now()->addDays((int) config('platform.payment_days')),
                    'requested_plan_id' => $sub->plan_id, 'requested_cycle' => $sub->cycle, 'requested_at' => now()]);
            }
        });
    }

    /**
     * حذف المنشأة التجريبية نهائيًا بكل بياناتها ومستخدميها. كل جولة تحذف صفوف المنشأة من جداولها (establishment_id)،
     * وما منعه قيد ربط يُحذف أولًا ما يشير إليه من جداول بلا establishment_id (حركات أصنافها، وورديات مستخدميها…)، ثم يُعاد.
     */
    public static function destroy(Establishment $est): void
    {
        throw_unless(self::is($est), \InvalidArgumentException::class, 'Only a demo establishment can be deleted.');
        $all = collect(Schema::getTables())->pluck('name')->unique()->values();
        $tables = $all->filter(fn ($t) => $t !== 'establishments' && Schema::hasColumn($t, 'establishment_id'))->values()->all();
        // القيود المانعة (لا تحذف ولا تفرّغ) إلى كل جدول: [الجدول المشير، العمود]
        $blocking = [];
        foreach ($all as $t) {
            foreach (Schema::getForeignKeys($t) as $fk) {
                if (count($fk['columns']) === 1 && ! in_array(strtolower((string) $fk['on_delete']), ['cascade', 'set null'], true)) {
                    $blocking[$fk['foreign_table']][] = [$t, $fk['columns'][0], $fk['foreign_columns'][0] ?? 'id'];
                }
            }
        }
        $try = function (callable $fn): bool {
            try {
                DB::transaction($fn);

                return true;
            } catch (\Illuminate\Database\QueryException) {
                return false;
            }
        };
        DB::transaction(function () use ($est, $tables, $blocking, $try) {
            for ($round = 0; $tables !== [] && $round < 15; $round++) {
                $left = [];
                foreach ($tables as $t) {
                    if (! $try(fn () => DB::table($t)->where('establishment_id', $est->id)->delete())) {
                        $left[] = $t;
                    }
                }
                foreach ($left as $t) {
                    foreach ($blocking[$t] ?? [] as [$from, $col, $key]) {
                        if (! in_array($from, $tables, true)) {
                            $try(fn () => DB::table($from)->whereIn($col, DB::table($t)->where('establishment_id', $est->id)->select($key))->delete());
                        }
                    }
                }
                $tables = $left;
            }
            Establishment::withTrashed()->whereKey($est->id)->forceDelete();
        });
    }

    private static function slug(): string
    {
        do {
            $slug = 'demo-'.Str::lower(Str::random(8));
        } while (OnlineStore::where('slug', $slug)->exists());

        return $slug;
    }
}
