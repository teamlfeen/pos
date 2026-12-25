<?php

namespace App\Wallet;

use App\Jobs\RefreshWalletPass;
use App\Models\Activity;
use App\Models\Branch;
use App\Models\KitchenTicket;
use App\Models\OnlineOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Models\WalletPass;
use App\Services\BranchChannels;
use App\Services\MenuPayments;
use App\Support\MenuReceipt;
use Illuminate\Support\Facades\Cache;

/**
 * بطاقة الموظف في محفظة الجوال (TAS-3938): يضيفها من «حسابي» أو من تطبيق الموظف، فتعرض اسمه والمنشأة والفرع وعدد ما ينتظره،
 * وحين يصل طلب جديد يخصه (طلب المنيو، أو طلب المتجر الإلكتروني، أو تذكرة المطبخ في فروعه وحسب صلاحياته) يصله إشعار على شاشة القفل
 * «طلب جديد #N — المنيو» (Apple: changeMessage لحقل آخر طلب، Google: رسالة TEXT_AND_NOTIFY).
 * الإشعار لوصول طلب منتظر جديد فقط، وwallet_passes.state عدد ما ينتظره آخر مرة وصلت الأجهزة، فتغيّر الحالات يحدّث العدد بصمت إن تغيّر.
 * وتحديثات البطاقة الواحدة محدودة بواحد كل THROTTLE ثانية، فالطلبات المتلاحقة تصل بإشعار واحد بآخرها.
 */
class StaffPass
{
    /** القنوات: [الاسم في الإعداد، اسمها في الإشعار] */
    public const CHANNELS = ['menu' => 'طلبات المنيو', 'online' => 'طلبات المتجر الإلكتروني', 'kitchen' => 'تذاكر المطبخ'];

    public const SOURCES = ['menu' => 'المنيو', 'online' => 'المتجر الإلكتروني', 'kitchen' => 'المطبخ'];

    /** أقل مدة بين تحديثين للبطاقة نفسها (ثانية): الطلبات المتلاحقة تصل في تحديث واحد بآخرها */
    public const THROTTLE = 30;

    /** علامة لـ RefreshWalletPass: نص الإشعار من آخر طلب في البطاقة وقت التنفيذ */
    public const LATEST = '@staff-latest';

    /** القنوات المتاحة للموظف: ما تعمل به المنشأة، وما تسمح به صلاحياته (المنيو والمطبخ للمطعم، والمتجر لمن له متجر أو منيو تجزئة) */
    public static function available(User $user): array
    {
        $est = $user->establishment;
        if (! $est || ! $user->is_active) {
            return [];
        }
        $restaurant = in_array('restaurant', Activity::activeModes($est), true);
        $channels = BranchChannels::forEstablishment($est);
        $sell = $user->hasPermission('sell');

        return array_values(array_filter([
            $restaurant && $sell ? 'menu' : null,
            $sell && (in_array('store', $channels, true) || (! $restaurant && in_array('menu', $channels, true))) ? 'online' : null,
            $restaurant && $user->hasPermission('kitchen') ? 'kitchen' : null,
        ]));
    }

    /** ما اختاره الموظف من المتاح (users.ui_prefs.staff_pass، والافتراضي كل المتاح) */
    public static function chosen(User $user): array
    {
        $available = self::available($user);
        $saved = $user->ui_prefs['staff_pass'] ?? null;

        return is_array($saved) ? array_values(array_intersect($available, $saved)) : $available;
    }

    public static function choose(User $user, array $channels): void
    {
        $prefs = $user->ui_prefs ?? [];
        $prefs['staff_pass'] = array_values(array_intersect(array_keys(self::CHANNELS), $channels));
        $user->forceFill(['ui_prefs' => $prefs])->save();
        if ($pass = WalletPass::where('user_id', $user->id)->first()) {
            self::refresh($pass, false);
        }
    }

    /** عدد ما ينتظر الموظف في كل قناة اختارها: طلبات المنيو بانتظار القبول، وطلبات المتجر الجديدة، وتذاكر المطبخ الجديدة @return array<string,int> */
    public static function counts(User $user): array
    {
        $branches = $user->branchIds();
        $out = [];
        foreach (self::chosen($user) as $ch) {
            $out[$ch] = match ($ch) {
                'menu' => TableRequest::query()->whereIn('branch_id', $branches)->where(['kind' => 'order', 'status' => 'pending'])->count(),
                'online' => OnlineOrder::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branches)->where('status', 'new')->count(),
                'kitchen' => KitchenTicket::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branches)->where('status', 'new')->count(),
            };
        }

        return $out;
    }

    /** صفحة الطلبات المناسبة للقناة الأولى (تفتح بعد الدخول) */
    public static function url(?User $user): string
    {
        $first = $user ? (self::chosen($user)[0] ?? null) : null;

        return match ($first) {
            'menu' => route('menu-orders.index', ['tab' => 'pending']),
            'online' => route('online-orders.index', ['tab' => 'new']),
            'kitchen' => route('kitchen.index'),
            default => route('me.account'),
        };
    }

    /** محتوى البطاقة (WalletPass::content) */
    public static function content(WalletPass $pass): array
    {
        $user = $pass->user;
        $est = $pass->establishment;
        $live = $user && $user->is_active && $user->establishment_id === $pass->establishment_id;
        $counts = $live ? self::counts($user) : [];
        $branches = $live ? Branch::query()->whereIn('id', $user->branchIds())->where('is_active', true)->orderBy('id')->pluck('name') : collect();

        return [
            'kind' => 'staff', 'title' => __('بطاقة الموظف'), 'store' => $est->brand_name ?: $est->name,
            'holder' => $user?->name, 'code' => (string) ($user?->public_id ?? $pass->serial), 'display_code' => (string) $user?->name,
            'balance' => null, 'points' => null, 'points_value' => null, 'expires' => null,
            'voided' => ! $live, 'status' => $live ? null : __('موقوفة'), 'message' => null,
            'role' => $user ? $user->roleName() : null,
            'branch' => $branches->count() > 2 ? $branches->first().' (+'.($branches->count() - 1).')' : $branches->implode('، '),
            'waiting' => array_sum($counts), 'counts' => $counts,
            'channels' => implode('، ', array_map(fn ($c) => __(self::SOURCES[$c]), array_keys($counts))),
            'latest' => $pass->notice, 'recent' => $live ? self::recent($user) : [], 'url' => self::url($user), 'barcode' => 'none',
        ];
    }

    /** عدد آخر الطلبات في البطاقة: ثلاثة على الوجه، والقائمة كلها في الخلف */
    public const RECENT = 5;

    /**
     * آخر طلبات المنيو والمتجر الإلكتروني في فروع الموظف، من القنوات التي اختارها (طلب حسن 25/12): «#رقم — العميل — المبلغ».
     * غير المدفوع بعد لا يظهر لأنه لم يصل المطعم، وتذاكر المطبخ بلا مبلغ ولا عميل فلا تدخلها.
     *
     * @return list<string>
     */
    public static function recent(User $user): array
    {
        $chosen = self::chosen($user);
        $branches = $user->branchIds();
        $rows = collect();
        if (in_array('menu', $chosen, true)) {
            $rows = $rows->concat(TableRequest::query()->with('restaurantOrder')->whereIn('branch_id', $branches)->where('kind', 'order')
                ->where('status', '!=', MenuPayments::UNPAID)->latest('id')->limit(self::RECENT)->get()
                ->map(fn (TableRequest $r) => [$r->created_at, self::line(self::requestRef($r), $r->contact['name'] ?? null, $r->total), 'menu']));
        }
        if (in_array('online', $chosen, true)) {
            $rows = $rows->concat(OnlineOrder::query()->where('establishment_id', $user->establishment_id)->whereIn('branch_id', $branches)
                ->whereNotIn('status', OnlineOrder::UNPAID)->latest('id')->limit(self::RECENT)->get()
                ->map(fn (OnlineOrder $o) => [$o->created_at, self::line('#'.$o->number, $o->customer_name, $o->total), 'online']));
        }
        // المصدر يظهر حين يختار الموظف أكثر من قناة للطلبات
        $both = $rows->pluck(2)->unique()->count() > 1;

        return $rows->sortByDesc(fn ($r) => $r[0]?->getTimestamp() ?? 0)->take(self::RECENT)
            ->map(fn ($r) => $r[1].($both ? ' ('.__(self::SOURCES[$r[2]]).')' : ''))->values()->all();
    }

    /** «#12 — شهد — 25 ر.س» */
    public static function line(string $ref, ?string $customer, $total): string
    {
        $amount = $total !== null ? rtrim(rtrim(number_format((float) $total, 2), '0'), '.').' '.__('ر.س') : null;

        return implode(' — ', array_filter([$ref, filled($customer) ? trim($customer) : null, $amount]));
    }

    /** رقم طلب المنيو: رقمه الداخلي بعد القبول، وإلا مرجعه */
    private static function requestRef(TableRequest $r): string
    {
        return $r->restaurantOrder?->number ? '#'.$r->restaurantOrder->number : '#'.MenuReceipt::ref($r);
    }

    /** نص الإشعار: «طلب جديد #12 — المنيو» */
    public static function notice(string $latest): string
    {
        return __('طلب جديد :ref', ['ref' => $latest]);
    }

    /**
     * وصل طلب جديد أو تغيّرت حالة طلب في الفرع: تُحدَّث بطاقات موظفي المنشأة الذين يخصهم الفرع.
     * $ref مرجع الطلب الجديد المنتظر في قناته («#12») فيصل إشعار، وnull لتغيّر الحالة (تحديث صامت للعدد إن تغيّر).
     */
    public static function ping(int $establishmentId, int $branchId, string $channel, ?string $ref = null): void
    {
        if (! OrderPass::configured()) {
            return;
        }
        $passes = WalletPass::query()->where(['establishment_id' => $establishmentId, 'kind' => 'staff'])->whereNotNull('user_id')->with('user')->get();
        foreach ($passes as $pass) {
            $user = $pass->user;
            if (! $user?->is_active || ! in_array($channel, self::chosen($user), true) || ! $user->canAccessBranch($branchId)) {
                continue;
            }
            $waiting = array_sum(self::counts($user));
            $new = $ref !== null;
            if (! $new && $pass->state === (string) $waiting) {
                continue;
            }
            // طلب المنيو والمتجر: «#12 — العميل — المبلغ»، وتذكرة المطبخ: «#12 — المطبخ»
            $notice = $channel === 'kitchen' || ! str_contains((string) $ref, ' — ') ? $ref.' — '.__(self::SOURCES[$channel]) : $ref;
            $pass->forceFill(['state' => (string) $waiting] + ($new ? ['notice' => $notice] : []))->saveQuietly();
            self::refresh($pass, $new);
        }
    }

    /** طلب المنيو الجديد أو تغيّر حالته */
    public static function fromRequest(TableRequest $r, bool $created): void
    {
        if ($r->kind !== 'order') {
            return;
        }
        // يصل الطلب حين يبدأ انتظار القبول: عند إنشائه، أو بعد دفعه إلكترونيًا (unpaid ← pending)
        $arrived = ($r->status ?? 'pending') === 'pending' && ($created || ($r->wasChanged('status') && $r->getOriginal('status') === MenuPayments::UNPAID));
        self::ping($r->establishment_id, $r->branch_id, 'menu', $arrived ? self::line(self::requestRef($r), $r->contact['name'] ?? null, $r->total) : null);
    }

    public static function fromOnline(OnlineOrder $o, bool $created): void
    {
        // كالمنيو: الطلب المدفوع إلكترونيًا يصل حين يتأكد دفعه (pending_payment ← new)
        $arrived = ($o->status ?? 'new') === 'new' && ($created || ($o->wasChanged('status') && in_array($o->getOriginal('status'), OnlineOrder::UNPAID, true)));
        self::ping($o->establishment_id, $o->branch_id, 'online', $arrived ? self::line('#'.$o->number, $o->customer_name, $o->total) : null);
    }

    public static function fromTicket(KitchenTicket $t, bool $created): void
    {
        $new = $created && ($t->status ?? 'new') === 'new' && ! $t->isVoidSlip();
        self::ping($t->establishment_id, $t->branch_id, 'kitchen', $new ? '#'.($t->order?->number ?? $t->seq) : null);
    }

    /** إيقاف الموظف أو حذفه أو تغيّر صلاحياته: تُحدَّث بطاقته فتظهر موقوفة */
    public static function forUser(User $user): void
    {
        if (OrderPass::configured() && ($pass = WalletPass::where('user_id', $user->id)->first())) {
            self::refresh($pass, false);
        }
    }

    /**
     * يرسل التحديث بعد إتمام المعاملة، بحد تحديث واحد للبطاقة كل THROTTLE ثانية: ما يصل داخل المدة يُجمع في تحديث مؤجل واحد
     * يقرأ المحتوى وقت تنفيذه، فيصل آخر طلب وعدد الطلبات الحالي بإشعار واحد.
     */
    public static function refresh(WalletPass $pass, bool $notify): void
    {
        // يقرأ RefreshWalletPass آخر طلب وقت التنفيذ، فيحمل التحديث المؤجل آخر ما وصل لا أوله
        $notice = $notify ? self::LATEST : null;
        if (Cache::add('wallet-staff:'.$pass->id, 1, self::THROTTLE)) {
            RefreshWalletPass::dispatch($pass->id, $notice)->afterCommit();
        } elseif (Cache::add('wallet-staff-later:'.$pass->id, 1, self::THROTTLE)) {
            RefreshWalletPass::dispatch($pass->id, $notice)->delay(now()->addSeconds(self::THROTTLE))->afterCommit();
        }
    }

    /**
     * وجه بطاقة Apple: عدد ما ينتظرك، وآخر طلب بعميله ومبلغه (تغيّره يُظهر الإشعار)، وآخر الطلبات، والاسم والفرع، وفي الخلف القائمة كاملة والقنوات ورابط الطلبات.
     * اسم المتجر في الرأس بلا مفتاح label: التسمية الفارغة تحجز سطرًا فوقه فينزل عن مستوى الشعار (بلاغ حسن 25/12).
     */
    public static function appleFields(array $c): array
    {
        $recent = $c['recent'] ?? [];

        return [
            [['key' => 'brand', 'value' => $c['store'], 'textAlignment' => 'PKTextAlignmentRight']],
            [['key' => 'waiting', 'label' => __('طلبات بانتظارك'), 'value' => $c['voided'] ? $c['status'] : $c['waiting']]],
            array_values(array_filter([
                ['key' => 'latest', 'label' => __('آخر طلب'), 'value' => $c['latest'] ?: '—', 'changeMessage' => __('طلب جديد %@')],
                $recent ? ['key' => 'recent', 'label' => __('آخر الطلبات'), 'value' => implode("\n", array_slice($recent, 0, 3))] : null,
            ])),
            array_values(array_filter([
                ['key' => 'holder', 'label' => __('الموظف'), 'value' => (string) $c['holder']],
                $c['branch'] ? ['key' => 'branch', 'label' => __('الفرع'), 'value' => $c['branch']] : null,
            ])),
            [
                ...($recent ? [['key' => 'recent_all', 'label' => __('آخر الطلبات'), 'value' => implode("\n", $recent)]] : []),
                ['key' => 'channels', 'label' => __('تُشعرك بـ'), 'value' => $c['channels'] ?: __('لم تختر أي نوع')],
                ['key' => 'how', 'label' => __('طريقة الاستخدام'), 'value' => __('أبقِ البطاقة في محفظتك، وسيصلك إشعار على شاشة القفل حين يصل طلب جديد. تختار أنواع الطلبات من «حسابي».')],
                ['key' => 'link', 'label' => __('الطلبات'), 'value' => $c['url'], 'attributedValue' => '<a href="'.e($c['url']).'">'.e(__('فتح الطلبات')).'</a>'],
            ],
        ];
    }
}
