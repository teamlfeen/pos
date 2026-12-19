<?php

namespace App\Platform;

use App\Models\CoreService;
use App\Models\Establishment;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * التسعير حسب الخدمة (TAS-3498، اعتمده حسن 14/12): يختار التاجر الخدمات التي يحتاجها (نقطة البيع لكل فرع، والمتجر الإلكتروني،
 * والمنيو الإلكتروني)، ولكل خدمة سعرها وما تشمله، مع خصم الجمع وخصم الفروع. ما يزيد على المشمول من الصناديق والمستخدمين
 * يُحسب بسعره. الأسعار في core_services، والخصومات وأسعار الزيادة وجدول الاقتراح في platform_settings.service_pricing،
 * وكلها تُعدّل من لوحة المنصة. الاشتراك القديم (subscriptions.services = null) يبقى على سعر الباقة في PlanPricing.
 */
class ServicePricing
{
    public const CYCLES = ['monthly', 'yearly'];

    public const SELLS = ['shop' => 'في محل', 'online' => 'عبر الإنترنت', 'both' => 'في محل وعبر الإنترنت'];

    /** الخدمات عند الترحيل الأول (تُعدّل بعدها من لوحة المنصة) */
    public const DEFAULT_SERVICES = [
        [
            'key' => 'pos', 'name' => 'نقطة البيع (الكاشير)', 'name_en' => 'Point of sale (POS)',
            'description' => 'الكاشير والمخزون والفواتير الضريبية والتقارير، ويشمل كل فرع صندوقين و5 مستخدمين.',
            'description_en' => 'Cashier, inventory, tax invoices and reports. Each branch includes 2 registers and 5 users.',
            'price_monthly' => 50, 'price_yearly' => 600, 'branch_monthly' => 50, 'branch_yearly' => 600, 'branch_discount' => true,
            'registers_included' => 2, 'users_included' => 5, 'products_included' => null, 'addons' => [],
        ],
        [
            'key' => 'store', 'name' => 'المتجر الإلكتروني', 'name_en' => 'Online store',
            'description' => 'متجر بنطاق فرعي، والطلبات بلا حد، و1000 منتج.',
            'description_en' => 'A store on its own subdomain, unlimited orders and 1,000 products.',
            'price_monthly' => 50, 'price_yearly' => 600, 'branch_monthly' => null, 'branch_yearly' => null, 'branch_discount' => false,
            'registers_included' => 1, 'users_included' => 2, 'products_included' => 1000, 'addons' => ['online_store'],
        ],
        [
            'key' => 'menu', 'name' => 'المنيو الإلكتروني', 'name_en' => 'Digital menu',
            'description' => 'منيو برمز QR، والطلب محليًا وسفريًا وتوصيلًا. السعر لفرع واحد، ولكل فرع إضافي سعره.',
            'description_en' => 'A QR menu with dine-in, takeaway and delivery orders. The price covers one branch; each extra branch has its own price.',
            'price_monthly' => 50, 'price_yearly' => 600, 'branch_monthly' => 25, 'branch_yearly' => 300, 'branch_discount' => false,
            'registers_included' => 1, 'users_included' => 2, 'products_included' => null, 'addons' => ['digital_menu'],
        ],
    ];

    public const DEFAULTS = [
        // خصم الجمع حسب عدد الخدمات (%)
        'bundle' => ['2' => 10, '3' => 20],
        // خصم الفروع في الخدمات التي عليها خصم الفروع: من الفرع رقم from بنسبة pct
        'branch_tiers' => [['from' => 6, 'pct' => 20], ['from' => 11, 'pct' => 30]],
        // الزيادة على المشمول: صندوق واحد، وحزمة مستخدمين
        'register' => ['monthly' => 12.5, 'yearly' => 150],
        'users' => ['pack' => 5, 'monthly' => 12.5, 'yearly' => 150],
        // الخدمات المقترحة في التسجيل لكل فئة نشاط ومكان بيع
        'suggest' => [
            'retail' => ['shop' => ['pos'], 'online' => ['store'], 'both' => ['pos', 'store']],
            'restaurant' => ['shop' => ['pos', 'menu'], 'online' => ['menu'], 'both' => ['pos', 'menu']],
            'courier' => ['shop' => ['pos'], 'online' => ['pos'], 'both' => ['pos']],
        ],
    ];

    /** @return array{bundle: array<string,float>, branch_tiers: list<array{from:int,pct:float}>, register: array, users: array, suggest: array} */
    public static function settings(): array
    {
        $s = PlatformSetting::get('service_pricing') + self::DEFAULTS;
        $s['bundle'] = array_map('floatval', (array) $s['bundle']);
        $s['branch_tiers'] = collect((array) $s['branch_tiers'])->map(fn ($t) => ['from' => (int) $t['from'], 'pct' => (float) $t['pct']])->sortBy('from')->values()->all();
        $s['register'] = array_map('floatval', ((array) $s['register']) + self::DEFAULTS['register']);
        $s['users'] = ((array) $s['users']) + self::DEFAULTS['users'];
        $s['users'] = ['pack' => max(1, (int) $s['users']['pack']), 'monthly' => (float) $s['users']['monthly'], 'yearly' => (float) $s['users']['yearly']];
        $s['suggest'] = array_replace_recursive(self::DEFAULTS['suggest'], (array) $s['suggest']);

        return $s;
    }

    /** كل الخدمات بترتيبها (المفعّلة فقط إن طُلب) */
    public static function catalog(bool $activeOnly = false): Collection
    {
        if (! Schema::hasTable('core_services')) {
            return collect();
        }

        return CoreService::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('sort')->orderBy('id')->get();
    }

    public static function activeKeys(): array
    {
        return self::catalog(true)->pluck('key')->all();
    }

    /** الخدمات المقترحة لفئة نشاط ومكان بيع (المفعّلة منها فقط) */
    public static function suggest(?string $mode, ?string $sells): array
    {
        $keys = self::settings()['suggest'][$mode ?: 'retail'][$sells ?: 'shop'] ?? ['pos'];
        $keys = array_values(array_intersect($keys, self::activeKeys()));

        return $keys ?: array_slice(self::activeKeys(), 0, 1);
    }

    /** نسبة خصم الجمع لعدد الخدمات: أعلى درجة لا تزيد على العدد */
    public static function bundlePct(int $count): float
    {
        $pct = 0.0;
        foreach (self::settings()['bundle'] as $n => $p) {
            if ((int) $n <= $count && (int) $n > 1) {
                $pct = max($pct, (float) $p);
            }
        }

        return $pct;
    }

    /** نسبة خصم الفرع رقم $i (الأول = 1) */
    public static function branchPct(int $i): float
    {
        $pct = 0.0;
        foreach (self::settings()['branch_tiers'] as $t) {
            if ($i >= $t['from']) {
                $pct = $t['pct'];
            }
        }

        return $pct;
    }

    /**
     * سعر المدة لخدمات وعدد فروع وصناديق ومستخدمين.
     *
     * @param  array{branches?:int, registers?:int, users?:int}  $counts
     */
    public static function quote(array $keys, string $cycle, array $counts = []): array
    {
        $cycle = in_array($cycle, self::CYCLES, true) ? $cycle : 'yearly';
        $s = self::settings();
        $branches = max(1, (int) ($counts['branches'] ?? 1));
        $services = self::catalog()->whereIn('key', $keys)->values();
        $lines = [];
        $subtotal = 0.0;
        $incRegisters = 0;
        $incUsers = 0;
        foreach ($services as $svc) {
            $base = $svc->price($cycle);
            $extraBranches = 0;
            $branchesAmount = 0.0;
            if ($svc->perBranch()) {
                $unit = (float) $svc->branchPrice($cycle);
                for ($i = 2; $i <= $branches; $i++) {
                    $branchesAmount += $unit * (1 - ($svc->branch_discount ? self::branchPct($i) : 0) / 100);
                }
                $extraBranches = $branches - 1;
            }
            $mult = $svc->perBranch() ? $branches : 1;
            $incRegisters = max($incRegisters, $svc->registers_included * $mult);
            $incUsers = max($incUsers, $svc->users_included * $mult);
            $amount = round($base + $branchesAmount, 2);
            $lines[] = ['key' => $svc->key, 'name' => $svc->label(), 'base' => round($base, 2), 'extra_branches' => $extraBranches, 'branches_amount' => round($branchesAmount, 2), 'amount' => $amount];
            $subtotal += $amount;
        }
        $pct = self::bundlePct(count($lines));
        $bundle = round($subtotal * $pct / 100, 2);
        $extraRegisters = max(0, (int) ($counts['registers'] ?? 0) - $incRegisters);
        $extraUsers = max(0, (int) ($counts['users'] ?? 0) - $incUsers);
        $packs = (int) ceil($extraUsers / $s['users']['pack']);
        $registersAmount = round($extraRegisters * $s['register'][$cycle], 2);
        $usersAmount = round($packs * $s['users'][$cycle], 2);
        $total = round($subtotal - $bundle + $registersAmount + $usersAmount, 2);

        return [
            'pricing' => 'services', 'cycle' => $cycle, 'services' => $services->pluck('key')->all(), 'lines' => $lines,
            'counts' => ['branches' => $branches, 'registers' => (int) ($counts['registers'] ?? 0), 'users' => (int) ($counts['users'] ?? 0)],
            'included' => ['registers' => $incRegisters, 'users' => $incUsers],
            'subtotal' => round($subtotal, 2), 'bundle_pct' => $pct, 'bundle' => $bundle,
            'extra_registers' => $extraRegisters, 'registers_amount' => $registersAmount,
            'extra_users' => $extraUsers, 'user_packs' => $packs, 'users_amount' => $usersAmount,
            'state_total' => $total, 'charges' => [], 'charges_total' => 0.0, 'total' => $total,
        ];
    }

    /** العدد الحالي للفروع والصناديق والمستخدمين النشطين */
    public static function counts(int $estId): array
    {
        return app(PlanLimits::class)->usage($estId);
    }

    /** سعر المنشأة بخدمات اشتراكها (أو خدمات محددة) وأعدادها الحالية */
    public static function forEstablishment(Establishment|int $est, string $cycle, ?array $keys = null): array
    {
        $id = $est instanceof Establishment ? $est->id : $est;
        $keys ??= Subscription::query()->where('establishment_id', $id)->value('services');
        $keys = is_string($keys) ? json_decode($keys, true) : $keys;

        return self::quote((array) $keys, $cycle, self::counts($id));
    }

    /** ما يُدفع للتجديد: سعر المدة القادمة، وبنود الفاتورة القادمة المعلقة (الإضافات بنسبة المدة) */
    public static function forSubscription(Subscription $sub, string $cycle): array
    {
        $q = self::quote((array) $sub->services, $cycle, self::counts($sub->establishment_id));
        $pending = SubscriptionCharge::query()->where('subscription_id', $sub->id)->pending()->orderBy('id')->get(['id', 'amount']);
        $q['charges'] = $pending->pluck('id')->all();
        $q['charges_total'] = round((float) $pending->sum('amount'), 2);
        $q['total'] = round($q['state_total'] + $q['charges_total'], 2);

        return $q;
    }

    /** خدمات صالحة من مدخلات (مفعّلة وبالترتيب) */
    public static function clean(array $keys): array
    {
        return array_values(array_intersect(self::activeKeys(), $keys));
    }

    /** الإضافات التي تفتحها الخدمات */
    public static function addonsOf(array $keys): array
    {
        return self::catalog()->whereIn('key', $keys)->flatMap(fn ($s) => (array) $s->addons)->unique()->values()->all();
    }

    /** يفعّل إضافات الخدمات للمنشأة (null = الكل مفعّل أصلًا) */
    public static function enableAddons(Establishment $est, array $keys): void
    {
        // منيو المطعم ضمن إضافة المطعم، فلا يُفتح له منيو التجزئة
        $add = array_values(array_diff(self::addonsOf($keys), $est->business_mode === 'restaurant' ? ['digital_menu'] : []));
        if ($est->addons === null || ! $add) {
            return;
        }
        $est->forceFill(['addons' => array_values(array_unique([...$est->addons, ...$add]))])->save();
    }
}
