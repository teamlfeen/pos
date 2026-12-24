<?php

namespace App\Platform;

use App\Models\CoreService;
use App\Models\Establishment;
use App\Models\PlatformSetting;
use App\Models\Subscription;
use App\Models\SubscriptionCharge;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PriceChangeNotice;
use App\Support\Addons;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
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

    /** «من البيت» (TAS-3866): أسرة منتجة أو مشروع منزلي بلا محل، يبيع بالمنيو الإلكتروني */
    public const SELLS = ['shop' => 'في محل', 'online' => 'عبر الإنترنت', 'both' => 'في محل وعبر الإنترنت', 'home' => 'من البيت'];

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
        // السعر الأساسي الموحد (TAS-3635، قرار حسن 19/12): سعر واحد لكل الأنشطة يشمل كل الخدمات لفرع واحد،
        // والفرق في الفروع والصناديق والمستخدمين والإضافات المدفوعة. السنة الأولى yearly، وكل تجديد سنوي بعدها renewal.
        // on = false يعيد التسعير حسب الخدمة (أسعار core_services وخصم الجمع).
        // كل فرع إضافي، محلًا كان أو متجرًا إلكترونيًا، بـ 750 ريال سنويًا (طلب حسن 23/12، TAS-3866)
        // السعر بالقناة (TAS-3926، قرار حسن 24/12): القناة الأولى (محل، أو متجر إلكتروني، أو منيو) بالسعر الأساسي كاملًا،
        // وكل قناة إضافية بالسعر نفسه بخصم channel_pct%. ولا تتغير أسعار الفروع والصناديق والمستخدمين والإضافات
        'unified' => ['on' => true, 'monthly' => 90, 'yearly' => 750, 'renewal' => 600, 'branch_monthly' => 90, 'branch_yearly' => 750, 'channel_pct' => 50, 'registers' => 2, 'users' => 5],
        // خصم الجمع حسب عدد الخدمات (%)
        'bundle' => ['2' => 10, '3' => 20],
        // خصم الفروع في الخدمات التي عليها خصم الفروع: من الفرع رقم from بنسبة pct
        'branch_tiers' => [['from' => 6, 'pct' => 20], ['from' => 11, 'pct' => 30]],
        // الزيادة على المشمول: صندوق واحد، وحزمة مستخدمين
        'register' => ['monthly' => 12.5, 'yearly' => 150],
        'users' => ['pack' => 5, 'monthly' => 12.5, 'yearly' => 150],
        // الخدمات المقترحة في التسجيل لكل فئة نشاط ومكان بيع
        'suggest' => [
            'retail' => ['shop' => ['pos'], 'online' => ['store'], 'both' => ['pos', 'store'], 'home' => ['menu']],
            'restaurant' => ['shop' => ['pos', 'menu'], 'online' => ['menu'], 'both' => ['pos', 'menu'], 'home' => ['menu']],
            'courier' => ['shop' => ['pos'], 'online' => ['pos'], 'both' => ['pos'], 'home' => ['pos']],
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
        $u = ((array) $s['unified']) + self::DEFAULTS['unified'];
        $s['unified'] = ['on' => (bool) $u['on']] + array_map('floatval', array_diff_key($u, ['on' => 1, 'registers' => 1, 'users' => 1]))
            + ['registers' => (int) $u['registers'], 'users' => (int) $u['users']];

        return $s;
    }

    /** إعداد السعر الموحد إن كان مفعّلًا، أو null (التسعير حسب الخدمة) */
    public static function unified(): ?array
    {
        $u = self::settings()['unified'];

        return $u['on'] ? $u : null;
    }

    /** سعر المدة الأساسي الموحد: الشهري، أو السنة الأولى، أو التجديد السنوي */
    public static function basePrice(string $cycle, bool $renewal = false): float
    {
        $u = self::settings()['unified'];

        return $cycle === 'monthly' ? $u['monthly'] : ($renewal ? $u['renewal'] : $u['yearly']);
    }

    /** دفع المنشأة سنة كاملة من قبل، فالسنة القادمة تجديد بسعر التجديد */
    public static function isRenewal(int $estId): bool
    {
        return SubscriptionPayment::query()->where('establishment_id', $estId)->where('cycle', 'yearly')->where('amount', '>', 0)->where('method', '!=', 'free')->exists();
    }

    /** الإضافات المدفوعة بأسعارها السنوية والشهرية (الفرق بين الأنشطة يأتي منها) */
    public static function paidAddons(): Collection
    {
        return collect(Addons::prices())->filter(fn ($p, $key) => isset(Addons::catalog()[$key]) && Addons::isPaid($key) && ($p->price('yearly') > 0 || $p->price('monthly') > 0))
            ->map(fn ($p, $key) => ['key' => $key, 'name' => Addons::name($key), 'monthly' => $p->price('monthly'), 'yearly' => $p->price('yearly')])
            ->sortBy('name')->values();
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

    /** خدمة كل قناة بيع (TAS-3921): المحل = نقطة البيع */
    public const CHANNEL_SERVICES = ['shop' => 'pos', 'store' => 'store', 'menu' => 'menu'];

    /** مكان البيع القديم (sells_at) من القنوات المختارة، لما بقي يقرؤه (نوع الفرع وجدول الاقتراح) */
    public static function sellsFrom(array $channels, ?string $mode): string
    {
        $shop = in_array('shop', $channels, true);
        $online = array_intersect(['store', 'menu'], $channels) !== [];

        return match (true) {
            $shop && $online => 'both',
            $shop || ! $online => 'shop',
            ! in_array('store', $channels, true) && $mode !== 'restaurant' => 'home',
            default => 'online',
        };
    }

    /** القنوات من مكان البيع القديم (اقتراح المساعد والطلبات القديمة): المطعم يبيع عبر الإنترنت بالمنيو، وغيره بالمتجر */
    public static function channelsFromSells(?string $sells, ?string $mode): array
    {
        $online = $mode === 'restaurant' ? 'menu' : 'store';

        return match ($sells) {
            'online' => [$online],
            'both' => ['shop', $online],
            'home' => ['menu'],
            default => ['shop'],
        };
    }

    /** الخدمات المقترحة للقنوات المختارة: خدمة لكل قناة (الشحن والتوصيل على جدوله) */
    public static function forChannels(?string $mode, array $channels): array
    {
        if ($mode === 'courier') {
            return self::suggest($mode, self::sellsFrom($channels, $mode));
        }
        $keys = array_values(array_intersect(array_map(fn ($c) => self::CHANNEL_SERVICES[$c], array_values(array_intersect(array_keys(self::CHANNEL_SERVICES), $channels))), self::activeKeys()));

        return $keys ?: self::suggest($mode, self::sellsFrom($channels, $mode));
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

    /** خدمات القنوات (نقطة البيع، والمتجر، والمنيو) من خدمات الاشتراك بترتيبها: كل واحدة قناة (TAS-3926) */
    public static function channelServices(Collection $services): array
    {
        return $services->filter(fn ($svc) => in_array($svc->key, self::CHANNEL_SERVICES, true))->values()->all();
    }

    public static function pctLabel(float $pct): string
    {
        return rtrim(rtrim(number_format($pct, 1), '0'), '.');
    }

    /**
     * سعر المدة لخدمات وعدد فروع وصناديق ومستخدمين.
     *
     * @param  array{branches?:int, registers?:int, users?:int}  $counts
     * @param  array{renewal?:bool, legacy?:bool, branch?:array, single?:bool}  $opts  renewal = السنة القادمة تجديد، legacy = التسعير القديم حسب الخدمة (لمن بقي على سعره)،
     *                                                                   branch = سعر الفرع القديم {monthly, yearly} لمن بقي عليه حتى موعد التغيير، single = سعر قناة واحدة لكل القنوات (لمن بقي عليه حتى التجديد)
     */
    public static function quote(array $keys, string $cycle, array $counts = [], array $opts = []): array
    {
        $cycle = in_array($cycle, self::CYCLES, true) ? $cycle : 'yearly';
        $s = self::settings();
        $branches = max(1, (int) ($counts['branches'] ?? 1));
        $services = self::catalog()->whereIn('key', $keys)->values();
        $lines = [];
        $channelDiscounts = [];
        $subtotal = 0.0;
        $incRegisters = 0;
        $incUsers = 0;
        $unified = empty($opts['legacy']) && $s['unified']['on'];
        $channelPct = max(0.0, min(100.0, (float) $s['unified']['channel_pct']));
        $renewal = $unified && $cycle === 'yearly' && ! empty($opts['renewal']);
        if ($unified) {
            // سعر واحد يشمل كل الخدمات المختارة لفرع واحد، وكل فرع بعده بسعر الفرع (وعليه خصم الفروع)
            $u = $s['unified'];
            $base = self::basePrice($cycle, $renewal);
            $branchesAmount = 0.0;
            for ($i = 2; $i <= $branches; $i++) {
                $branchesAmount += (float) ($opts['branch'][$cycle] ?? $u['branch_'.$cycle]) * (1 - self::branchPct($i) / 100);
            }
            $incRegisters = $u['registers'] * $branches;
            $incUsers = $u['users'] * $branches;
            $subtotal = round($base + $branchesAmount, 2);
            $lines[] = ['key' => 'base', 'name' => __('الاشتراك الأساسي'), 'base' => round($base, 2), 'extra_branches' => $branches - 1, 'branches_amount' => round($branchesAmount, 2), 'amount' => $subtotal];
            // كل قناة بعد الأولى بالسعر الأساسي نفسه، وعليها سطر خصم (TAS-3926). single = سعر قناة واحدة لمن بقي على سعره حتى التجديد
            $extra = empty($opts['single']) ? array_slice(self::channelServices($services), 1) : [];
            foreach ($extra as $svc) {
                $lines[] = ['key' => 'channel', 'service' => $svc->key, 'name' => __(':name (قناة إضافية)', ['name' => $svc->label()]), 'base' => round($base, 2), 'extra_branches' => 0, 'branches_amount' => 0.0, 'amount' => round($base, 2)];
                $channelDiscounts[] = ['service' => $svc->key, 'name' => __('خصم القناة الإضافية :pct%', ['pct' => self::pctLabel($channelPct)]), 'amount' => round($base * $channelPct / 100, 2)];
                $subtotal = round($subtotal + $base, 2);
            }
        }
        foreach ($unified ? [] : $services as $svc) {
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
        // خصم الجمع للتسعير حسب الخدمة فقط، والسعر الموحد خصمه للقنوات الإضافية
        $pct = $unified ? 0.0 : self::bundlePct(count($lines));
        $bundle = round($subtotal * $pct / 100, 2);
        $channelsDiscount = round(array_sum(array_column($channelDiscounts, 'amount')), 2);
        $extraRegisters = max(0, (int) ($counts['registers'] ?? 0) - $incRegisters);
        $extraUsers = max(0, (int) ($counts['users'] ?? 0) - $incUsers);
        $packs = (int) ceil($extraUsers / $s['users']['pack']);
        $registersAmount = round($extraRegisters * $s['register'][$cycle], 2);
        $usersAmount = round($packs * $s['users'][$cycle], 2);
        $total = round($subtotal - $bundle - $channelsDiscount + $registersAmount + $usersAmount, 2);

        return [
            'pricing' => 'services', 'cycle' => $cycle, 'services' => $services->pluck('key')->all(), 'lines' => $lines,
            'unified' => $unified, 'renewal' => $renewal, 'legacy' => ! empty($opts['legacy']), 'names' => $services->map(fn ($svc) => $svc->label())->all(),
            'counts' => ['branches' => $branches, 'registers' => (int) ($counts['registers'] ?? 0), 'users' => (int) ($counts['users'] ?? 0)],
            'included' => ['registers' => $incRegisters, 'users' => $incUsers],
            'subtotal' => round($subtotal, 2), 'bundle_pct' => $pct, 'bundle' => $bundle,
            'channels' => $unified ? 1 + count($channelDiscounts) : count($lines), 'channel_pct' => $unified ? $channelPct : 0.0, 'channel_discounts' => $channelDiscounts, 'channels_discount' => $channelsDiscount,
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

        return self::quote((array) $keys, $cycle, self::counts($id), ['renewal' => self::isRenewal($id)]);
    }

    /**
     * ما يُدفع للتجديد: سعر المدة القادمة، وبنود الفاتورة القادمة المعلقة (الإضافات بنسبة المدة).
     * من أُعلن له ارتفاع سعره عند توحيد السعر يبقى على التسعير القديم حتى موعد التغيير، إن كان أقل.
     */
    public static function forSubscription(Subscription $sub, string $cycle): array
    {
        $counts = self::counts($sub->establishment_id);
        $q = self::quote((array) $sub->services, $cycle, $counts, ['renewal' => self::isRenewal($sub->establishment_id)] + self::keptBranch($sub) + self::keptSingle($sub));
        if ($q['unified'] && ($sub->price_terms['legacy'] ?? false) && $sub->cycle === $cycle && $sub->price_change_at?->isFuture()) {
            $old = self::quote((array) $sub->services, $cycle, $counts, ['legacy' => true]);
            $old['state_total'] < $q['state_total'] && $q = $old + ['kept' => true];
        }
        $pending = SubscriptionCharge::query()->where('subscription_id', $sub->id)->pending()->orderBy('id')->get(['id', 'amount']);
        $q['charges'] = $pending->pluck('id')->all();
        $q['charges_total'] = round((float) $pending->sum('amount'), 2);
        $q['total'] = round($q['state_total'] + $q['charges_total'], 2);

        return $q;
    }

    /**
     * عند تفعيل السعر الموحد (TAS-3635): المشترك الساري الذي يرتفع سعره يبقى على سعره القديم حتى نهاية فترته
     * وما لا يقل عن NOTICE_DAYS يومًا من الآن، ويُشعر. ومن لم يدفع بعد (تجربة أو بانتظار الدفع) يُشعر فقط.
     * ومن ينخفض سعره يُطبّق عليه الجديد في الدفعة القادمة بلا إشعار. يُرجع عدد من أُشعروا.
     */
    public static function announceUnified(): int
    {
        if (! self::unified()) {
            return 0;
        }
        $n = 0;
        Subscription::query()->with('establishment')->whereNotNull('services')->whereIn('status', ['active', 'trial', 'pending'])->orderBy('id')
            ->each(function (Subscription $sub) use (&$n) {
                if (! $sub->establishment || ! in_array($sub->cycle, self::CYCLES, true) || ($sub->price_terms['legacy'] ?? false)) {
                    return;
                }
                $counts = self::counts($sub->establishment_id);
                $old = self::quote((array) $sub->services, $sub->cycle, $counts, ['legacy' => true])['state_total'];
                $new = self::quote((array) $sub->services, $sub->cycle, $counts, ['renewal' => self::isRenewal($sub->establishment_id)])['state_total'];
                if ($new <= $old + 0.005) {
                    return;
                }
                $at = null;
                if ($sub->status === 'active') {
                    $at = max($sub->ends_at ?? now(), now()->addDays(PlanPricing::NOTICE_DAYS));
                    $sub->forceFill(['price_terms' => ['legacy' => true, 'total' => $old], 'price_change_at' => $at])->save();
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PriceChangeNotice($sub, $old, $new, $at)));
                $n++;
            });

        return $n;
    }

    /** سعر الفرع القديم لمن أُشعر برفعه ولم يحن موعد التغيير (TAS-3866)، خيارًا لـ quote */
    public static function keptBranch(Subscription $sub): array
    {
        $old = $sub->price_terms['branch'] ?? null;

        return is_array($old) && $sub->price_change_at?->isFuture() ? ['branch' => array_map('floatval', $old)] : [];
    }

    /** سعر القناة الواحدة لمن أُشعر بالسعر بالقناة ولم يحن موعد تجديده (TAS-3926)، خيارًا لـ quote */
    public static function keptSingle(Subscription $sub): array
    {
        return ($sub->price_terms['single'] ?? false) && $sub->price_change_at?->isFuture() ? ['single' => true] : [];
    }

    /**
     * عند تطبيق السعر بالقناة (TAS-3926): المشترك الساري الذي يزيد سعره لأن له أكثر من قناة يبقى على سعر القناة الواحدة
     * حتى نهاية فترته وما لا يقل عن NOTICE_DAYS يومًا من الآن، ويُشعر. ومن لم يدفع بعد يُشعر فقط. يُرجع عدد من أُشعروا.
     */
    public static function announceChannels(): int
    {
        if (! self::unified()) {
            return 0;
        }
        $n = 0;
        Subscription::query()->with('establishment')->whereNotNull('services')->whereIn('status', ['active', 'trial', 'pending'])->orderBy('id')
            ->each(function (Subscription $sub) use (&$n) {
                if (! $sub->establishment || ! in_array($sub->cycle, self::CYCLES, true) || self::keptSingle($sub)) {
                    return;
                }
                $counts = self::counts($sub->establishment_id);
                $opts = ['renewal' => self::isRenewal($sub->establishment_id)] + self::keptBranch($sub);
                $was = self::quote((array) $sub->services, $sub->cycle, $counts, $opts + ['single' => true])['state_total'];
                $new = self::quote((array) $sub->services, $sub->cycle, $counts, $opts)['state_total'];
                if ($new <= $was + 0.005) {
                    return;
                }
                $at = null;
                if ($sub->status === 'active') {
                    $at = max($sub->ends_at ?? now(), $sub->price_change_at?->isFuture() ? $sub->price_change_at : now(), now()->addDays(PlanPricing::NOTICE_DAYS));
                    $sub->forceFill(['price_terms' => ['single' => true] + (array) $sub->price_terms, 'price_change_at' => $at])->save();
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PriceChangeNotice($sub, $was, $new, $at)));
                $n++;
            });

        return $n;
    }

    /**
     * عند رفع سعر الفرع الإضافي (TAS-3866): المشترك الساري الذي يرتفع سعره بفروعه الحالية يبقى على سعر الفرع القديم
     * حتى نهاية فترته وما لا يقل عن NOTICE_DAYS يومًا من الآن، ويُشعر. ومن لم يدفع بعد يُشعر فقط. الفرع الذي يُضاف
     * بعد الرفع يُحسب بالسعر الجديد (ExtraCharges). يُرجع عدد من أُشعروا.
     *
     * @param  array{monthly: float, yearly: float}  $old
     */
    public static function announceBranchPrice(array $old): int
    {
        if (! self::unified()) {
            return 0;
        }
        $n = 0;
        Subscription::query()->with('establishment')->whereNotNull('services')->whereIn('status', ['active', 'trial', 'pending'])->orderBy('id')
            ->each(function (Subscription $sub) use (&$n, $old) {
                if (! $sub->establishment || ! in_array($sub->cycle, self::CYCLES, true) || isset(self::keptBranch($sub)['branch'])) {
                    return;
                }
                $counts = self::counts($sub->establishment_id);
                $opts = ['renewal' => self::isRenewal($sub->establishment_id)];
                $was = self::quote((array) $sub->services, $sub->cycle, $counts, $opts + ['branch' => $old])['state_total'];
                $new = self::quote((array) $sub->services, $sub->cycle, $counts, $opts)['state_total'];
                if ($new <= $was + 0.005) {
                    return;
                }
                $at = null;
                if ($sub->status === 'active') {
                    $at = max($sub->ends_at ?? now(), $sub->price_change_at?->isFuture() ? $sub->price_change_at : now(), now()->addDays(PlanPricing::NOTICE_DAYS));
                    $sub->forceFill(['price_terms' => ['branch' => $old] + (array) $sub->price_terms, 'price_change_at' => $at])->save();
                }
                $owners = User::query()->where('establishment_id', $sub->establishment_id)->where('role', 'owner')->where('is_active', true)->get();
                $owners->isNotEmpty() && rescue(fn () => Notification::send($owners, new PriceChangeNotice($sub, $was, $new, $at)));
                $n++;
            });

        return $n;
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
