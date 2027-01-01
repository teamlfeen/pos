<?php

namespace App\Courier;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\LockerCompartment;
use App\Models\RateCard;
use App\Models\Role;
use App\Models\ServicePoint;
use App\Models\ShipmentType;
use Illuminate\Support\Facades\DB;

/**
 * شبكة شركة الشحن والتوصيل (TAS-3370): تجهيز البداية عند التسجيل أو عند تحويل النشاط، وخانات الخزائن.
 */
final class Network
{
    /** أدوار شركة الشحن الجاهزة (فوق الأدوار العامة، ومنها «مندوب توصيل») */
    public const ROLES = [
        'مدير العمليات' => ['settings', 'reports', 'deliver', 'collect', 'stock', 'manage-cash', 'request-invoice'],
        'موظف فرز' => ['stock', 'request-invoice'],
        'موظف نقطة استلام' => ['deliver', 'collect', 'request-invoice'],
    ];

    /**
     * تجهيز شركة شحن جديدة (لا يتكرر): الفرع الرئيسي نقطةً في الشبكة، ومركز فرز رئيسي، وأنواع الشحن، وقائمتا أسعار
     * (داخل المدينة وبين المدن)، والأدوار.
     */
    public static function starter(Establishment $est, ?Branch $branch = null): void
    {
        DB::transaction(function () use ($est, $branch) {
            $hub = ServicePoint::query()->where(['establishment_id' => $est->id, 'type' => 'hub'])->orderBy('id')->first()
                ?? ServicePoint::create(['establishment_id' => $est->id, 'type' => 'hub', 'code' => self::freeCode($est, 'HUB1'), 'name' => 'مركز الفرز الرئيسي',
                    'name_en' => 'Main sorting hub', 'services' => ['dropoff', 'returns'], 'branch_id' => $branch?->id]);
            if ($branch && ! ServicePoint::query()->where(['establishment_id' => $est->id, 'type' => 'branch', 'branch_id' => $branch->id])->exists()) {
                ServicePoint::create(['establishment_id' => $est->id, 'type' => 'branch', 'branch_id' => $branch->id, 'hub_id' => $hub->id,
                    'code' => self::freeCode($est, $branch->code ?: 'MAIN'), 'name' => $branch->name, 'services' => array_keys(ServicePoint::SERVICES)]);
            }
            if (! ShipmentType::query()->where('establishment_id', $est->id)->exists()) {
                foreach (ShipmentType::STARTERS as $i => [$code, $category, $name, $nameEn, $surcharge]) {
                    ShipmentType::create(['establishment_id' => $est->id, 'code' => $code, 'category' => $category, 'name' => $name, 'name_en' => $nameEn,
                        'surcharge' => $surcharge, 'sort' => $i + 1]);
                }
            }
            if (! RateCard::query()->where('establishment_id', $est->id)->exists()) {
                $locker = ['door' => 0, 'point' => -3, 'locker' => -5, 'branch' => -5];
                RateCard::create(['establishment_id' => $est->id, 'name' => 'داخل المدينة', 'scope' => 'same', 'base_weight' => 5, 'base_price' => 20,
                    'extra_kg_price' => 2, 'cod_fee' => 10, 'method_fees' => $locker]);
                RateCard::create(['establishment_id' => $est->id, 'name' => 'بين المدن', 'scope' => 'other', 'base_weight' => 5, 'base_price' => 30,
                    'extra_kg_price' => 3, 'cod_fee' => 10, 'method_fees' => $locker]);
            }
            foreach (self::ROLES as $name => $permissions) {
                Role::firstOrCreate(['establishment_id' => $est->id, 'name' => $name], ['permissions' => Role::expand($permissions), 'is_system' => true]);
            }
        });
    }

    /** رمز غير مستعمل في الشبكة (HUB1 ثم HUB1-2…) */
    public static function freeCode(Establishment $est, string $code): string
    {
        $base = mb_strtoupper(mb_substr($code, 0, 16));
        $try = $base;
        for ($n = 2; ServicePoint::query()->where(['establishment_id' => $est->id, 'code' => $try])->exists(); $n++) {
            $try = $base.'-'.$n;
        }

        return $try;
    }

    /**
     * يضبط خانات الخزانة على العدد المطلوب لكل مقاس ([S => 10, M => 6…]): يضيف الناقص برموز متتالية (S01، S02…)،
     * ويحذف الزائد من الفارغة فقط (الأحدث أولًا). يعيد ما لم يُحذف لأنه مشغول أو محجوز.
     *
     * @param  array<string,int>  $counts
     * @return array<string,int>
     */
    public static function syncCompartments(ServicePoint $locker, array $counts, array $cold = []): array
    {
        $kept = [];
        foreach (array_keys(LockerCompartment::SIZES) as $size) {
            $want = max(0, min(200, (int) ($counts[$size] ?? 0)));
            $have = $locker->compartments()->where('size', $size)->get()->sortBy('code', SORT_NATURAL)->values();
            if ($have->count() < $want) {
                $used = $have->pluck('code')->all();
                for ($n = 1, $add = $want - $have->count(); $add > 0; $n++) {
                    $code = $size.str_pad((string) $n, 2, '0', STR_PAD_LEFT);
                    if (! in_array($code, $used, true)) {
                        $locker->compartments()->create(['code' => $code, 'size' => $size, 'is_cold' => in_array($size, $cold, true)]);
                        $add--;
                    }
                }
            } elseif ($have->count() > $want) {
                $extra = $have->count() - $want;
                $free = $have->reverse()->filter(fn ($c) => in_array($c->status, ['free', 'disabled'], true))->take($extra);
                LockerCompartment::query()->whereKey($free->pluck('id'))->delete();
                if ($left = $extra - $free->count()) {
                    $kept[$size] = $left;
                }
            }
            $locker->compartments()->where('size', $size)->update(['is_cold' => in_array($size, $cold, true)]);
        }

        return $kept;
    }

    /** عدد الخانات لكل مقاس [S => n…] */
    public static function counts(ServicePoint $locker): array
    {
        $by = $locker->compartments()->selectRaw('size, COUNT(*) as n')->groupBy('size')->reorder()->pluck('n', 'size')->all();

        return collect(array_keys(LockerCompartment::SIZES))->mapWithKeys(fn ($s) => [$s => (int) ($by[$s] ?? 0)])->all();
    }
}
