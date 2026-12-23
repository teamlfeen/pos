<?php

namespace App\Platform;

use App\Models\Activity;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\PlatformControlChange;
use App\Services\BranchChannels;
use App\Services\PosPayLinks;
use App\Services\Rentals;
use App\Services\StorePayments;
use App\Support\Addons;
use App\Support\SalesPolicy;
use Illuminate\Support\Facades\DB;

/**
 * ضوابط المنصة لنقطة البيع والتأجير (TAS-3020، طلب حسن في TAS-3009: «نتحكم بكل شي من الادمن»).
 * فريق المنصة يثبّت إعدادًا على منشأة بقيمة وسبب، فيُطبَّق بدل إعداد التاجر، ويراه التاجر مقفلًا مع السبب،
 * ويبقى إعداد التاجر المحفوظ كما هو فيعود عند فتح القفل.
 * establishments.settings.platform_controls = {key: {value, reason, by, at}}، والسجل في platform_control_changes.
 */
class PosControls
{
    /** أقصى عدد للفواتير المفتوحة (تبويبات) في نقطة البيع حين لا تثبّت المنصة غيره */
    public const MAX_TABS = 8;

    /** إضافات لا تعمل إلا في نقطة البيع: من فعّل إحداها يبيع من الصندوق */
    public const POS_ADDONS = ['restaurant', 'loyalty', 'gift_cards', 'price_lists'];

    /** type: bool | choice | number (نسبة 0–100) | int (min–max)، وscope قناة البيع التي يخصها: pos | rental | online */
    public const CONTROLS = [
        'credit' => ['label' => '«على الحساب» (البيع الآجل لعميل)', 'type' => 'bool', 'scope' => 'pos'],
        'bnpl' => ['label' => '«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)', 'type' => 'bool', 'scope' => 'pos'],
        'pay_link' => ['label' => 'رابط الدفع من الصندوق', 'type' => 'bool', 'scope' => 'pos'],
        'contract_payment' => ['label' => 'الدفع عند إصدار عقد الإيجار', 'type' => 'choice', 'options' => Rentals::CONTRACT_PAYMENT, 'scope' => 'rental'],
        'pos_mode' => ['label' => 'شاشة البيع في الصناديق', 'type' => 'choice', 'options' => ['touch' => 'شاشة لمس', 'keys' => 'لوحة مفاتيح وماسح'], 'scope' => 'pos'],
        'discount_cap' => ['label' => 'أعلى نسبة خصم بلا موافقة مدير', 'type' => 'number', 'min' => 0, 'max' => 100, 'scope' => 'pos'],
        'max_tabs' => ['label' => 'أقصى عدد للفواتير المفتوحة في الصندوق', 'type' => 'int', 'min' => 1, 'max' => self::MAX_TABS, 'scope' => 'pos'],
        'card_methods' => ['label' => 'عرض البطاقات (مدى، فيزا، ماستركارد، Apple Pay)', 'type' => 'choice', 'options' => PosPayLinks::CARD_MODES, 'scope' => 'pos'],
        // حجز الكمية لمتجر هذه المنشأة وحده (TAS-2879)، ويتقدم على التثبيت العام في «إعدادات المتاجر»
        'online_reserve' => ['label' => 'حجز كمية طلبات المتجر الإلكتروني', 'type' => 'choice', 'options' => OnlineStore::RESERVE_ON, 'scope' => 'online'],
        // قنوات الفرع (TAS-3866): يجمع الفرع المحل والمتجر والمنيو، أو قناة واحدة لكل فرع. يخص كل منشأة (scope branch)
        'branch_channels' => ['label' => 'قنوات البيع في الفرع', 'type' => 'choice', 'options' => BranchChannels::MODES, 'scope' => 'branch'],
        // مزوّد الرسائل الخاص بالتاجر (TAS-3868): ممنوع يُرجع رسائل المنشأة إلى مزوّد المنصة وحدودها
        'own_sms' => ['label' => 'مزوّد رسائل خاص بالتاجر', 'type' => 'bool', 'scope' => 'branch'],
    ];

    public const BOOL_OPTIONS = ['1' => 'مسموح', '0' => 'ممنوع'];

    /** عنوان القسم في لوحة المنصة حسب القنوات التي تبيع بها المنشأة (BUG-4209) */
    public const TITLES = [
        'pos' => 'ضوابط نقطة البيع',
        'pos+rental' => 'ضوابط نقطة البيع والتأجير',
        'pos+online' => 'ضوابط نقطة البيع والمتجر الإلكتروني',
        'pos+rental+online' => 'ضوابط نقطة البيع والتأجير والمتجر الإلكتروني',
        'rental' => 'ضوابط التأجير',
        'rental+online' => 'ضوابط التأجير والمتجر الإلكتروني',
        'online' => 'ضوابط المتجر الإلكتروني',
    ];

    /**
     * قنوات البيع التي تخص المنشأة فعلًا (BUG-4209، متجر منتجات رقمية ظهرت له ضوابط نقطة البيع والتأجير): التأجير والمتجر
     * بإضافتيهما، ونقطة البيع ما لم تكن المنشأة اختارت المتجر الإلكتروني ولم تبع من صندوق قط. الصندوق الافتراضي يُنشأ مع كل منشأة
     * وقد تُفتح ورديته تجربةً، فالبيع هو الدليل. والمطعم يبيع من الصندوق دائمًا، والمنشأة القديمة (الإضافات null = الكل) كما كانت،
     * ومن اشترك في خدمة نقطة البيع يبيع منها ولو لم يبع بعد.
     *
     * @return list<string>
     */
    public static function scopes(Establishment $est): array
    {
        $online = Addons::on($est, 'online_store');
        // خدمات الاشتراك (TAS-3498) هي ما اختاره التاجر عند التسجيل: «في محل وعبر الإنترنت» يبيع من الصندوق قبل أول فاتورة (TAS-3558)
        // ومن فعّل إضافة تعمل في نقطة البيع يبيع منها، ومنها المنشأة القديمة التي صارت إضافاتها قائمة حين أوقفت إحداها
        // الفحوص التي بلا استعلام أولًا، فلا تكلف المنشأة القديمة شيئًا في كل صفحة
        $pos = ! $online || ! is_array($est->addons) || array_intersect(self::POS_ADDONS, $est->addons)
            || in_array('pos', (array) $est->subscription?->services, true)
            || Activity::query()->where('establishment_id', $est->id)->where('mode', 'restaurant')->where('is_active', true)->exists()
            || Invoice::query()->where('establishment_id', $est->id)->whereNull('online_order_id')->exists();

        return array_keys(array_filter(['pos' => $pos, 'rental' => Addons::on($est, 'rental'), 'online' => $online]));
    }

    /** الضوابط التي تُعرض للمنشأة: ما يخص قنواتها، والمثبّت من قبل دائمًا حتى يُفتح @return array<string, array> */
    public static function applicable(Establishment $est): array
    {
        $scopes = self::scopes($est);
        $locked = self::locks($est);

        return array_filter(self::CONTROLS, fn ($c, $k) => in_array($c['scope'], [...$scopes, 'branch'], true) || isset($locked[$k]), ARRAY_FILTER_USE_BOTH);
    }

    /** عنوان القسم من قنوات الضوابط المعروضة */
    public static function title(array $controls): string
    {
        $scopes = array_values(array_intersect(['pos', 'rental', 'online'], array_unique(array_column($controls, 'scope'))));

        return self::TITLES[implode('+', $scopes)] ?? self::TITLES['pos+rental'];
    }

    /** القفل الحالي لإعداد: {value, reason, by, at} أو null (حسب التاجر) */
    public static function lock(?Establishment $est, string $key): ?array
    {
        $l = $est?->settings['platform_controls'][$key] ?? null;

        return is_array($l) && array_key_exists('value', $l) && isset(self::CONTROLS[$key]) ? ['value' => self::cast($key, $l['value'])] + $l : null;
    }

    /** @return array<string, array> الأقفال الحالية فقط */
    public static function locks(?Establishment $est): array
    {
        return array_filter(array_map(fn ($k) => self::lock($est, $k), array_combine(array_keys(self::CONTROLS), array_keys(self::CONTROLS))));
    }

    /** القيمة المطبَّقة: قيمة المنصة إن ثبّتتها، وإلا قيمة التاجر */
    public static function value(?Establishment $est, string $key, mixed $merchant): mixed
    {
        $l = self::lock($est, $key);

        return $l ? $l['value'] : $merchant;
    }

    /** شاشة البيع الفعلية للصندوق */
    public static function registerMode(CashRegister $register): string
    {
        $register->loadMissing('branch.establishment');

        return (string) self::value($register->branch?->establishment, 'pos_mode', $register->pos_mode ?: 'keys');
    }

    public static function maxTabs(?Establishment $est): int
    {
        return (int) self::value($est, 'max_tabs', self::MAX_TABS);
    }

    public static function cast(string $key, mixed $v): mixed
    {
        return match (self::CONTROLS[$key]['type']) {
            'bool' => (bool) $v,
            'number' => round((float) $v, 2),
            'int' => (int) $v,
            default => (string) $v,
        };
    }

    /** نص القيمة للعرض */
    public static function valueLabel(string $key, mixed $v): string
    {
        $c = self::CONTROLS[$key] ?? null;

        return match ($c['type'] ?? null) {
            'bool' => __(self::BOOL_OPTIONS[$v ? '1' : '0']),
            'choice' => __($c['options'][$v] ?? (string) $v),
            'number' => rtrim(rtrim(number_format((float) $v, 2), '0'), '.').'%',
            'int' => (string) (int) $v,
            default => (string) $v,
        };
    }

    /** حالة في السجل: {locked, value} أو null */
    public static function stateLabel(string $key, ?array $state): string
    {
        return ($state['locked'] ?? false) ? __('مثبّت: :v', ['v' => self::valueLabel($key, $state['value'] ?? null)]) : __('حسب إعداد التاجر');
    }

    /** إعداد التاجر نفسه (بلا قفل) للعرض في لوحة المنصة */
    public static function merchantLabel(Establishment $est, string $key): string
    {
        $p = SalesPolicy::for($est, raw: true);

        return match ($key) {
            'credit', 'bnpl' => self::valueLabel($key, $p['pos'][$key]),
            // رابط الدفع يُضبط في «الدفع الإلكتروني» لا في المتجر (TAS-3233)، فيعم المطعم والمحل بلا متجر (TAS-3558)
            'pay_link' => __('حسب إعداد الدفع الإلكتروني'),
            'contract_payment' => self::valueLabel($key, Rentals::settings($est, raw: true)['contract_payment']),
            'pos_mode' => __('حسب إعداد كل صندوق'),
            'discount_cap' => $p['discount_cap'] === null ? __('بلا حد (حد كل دور فقط)') : self::valueLabel($key, $p['discount_cap']),
            'max_tabs' => (string) self::MAX_TABS,
            'online_reserve' => ($g = OnlineStore::reserveLock()) ? __('مثبّت لكل المتاجر: :v', ['v' => self::valueLabel($key, $g)])
                : (($s = OnlineStore::where('establishment_id', $est->id)->first()) ? self::valueLabel($key, $s->reserveOn()) : __('لا متجر إلكتروني')),
            'card_methods' => __('حسب إعداد المنصة العام: :v', ['v' => self::valueLabel($key, StorePayments::platform()['card_mode'] ?? 'all')]),
            'branch_channels' => __('حسب إعداد المنصة العام: :v', ['v' => self::valueLabel($key, BranchChannels::platformMode())]),
            'own_sms' => __('حسب إعداد المنصة العام: :v', ['v' => self::valueLabel($key, \App\Services\OwnSms::platformAllowed())]).' · '.__(\App\Services\OwnSms::STATES[\App\Services\OwnSms::state($est)]),
            default => '—',
        };
    }

    /**
     * يحفظ ما غيّره فريق المنصة: $wanted = {key: قيمة أو null لإعادته للتاجر}. يُسجَّل كل تغيير فعلي.
     *
     * @return int عدد الإعدادات التي تغيّرت
     */
    public static function set(Establishment $est, array $wanted, string $reason, ?PlatformAdmin $admin): int
    {
        return DB::transaction(function () use ($est, $wanted, $reason, $admin) {
            $est = Establishment::query()->lockForUpdate()->findOrFail($est->id);
            $controls = (array) ($est->settings['platform_controls'] ?? []);
            $changed = 0;
            foreach (self::CONTROLS as $key => $c) {
                if (! array_key_exists($key, $wanted)) {
                    continue;
                }
                $old = self::lock($est, $key);
                $new = $wanted[$key] === null ? null : self::cast($key, $wanted[$key]);
                if (($old === null && $new === null) || ($old !== null && $new !== null && $old['value'] === $new)) {
                    continue;
                }
                if ($new === null) {
                    unset($controls[$key]);
                } else {
                    $controls[$key] = ['value' => $new, 'reason' => $reason, 'by' => $admin?->name, 'at' => now()->toIso8601String()];
                }
                PlatformControlChange::create(['establishment_id' => $est->id, 'platform_admin_id' => $admin?->id, 'control' => $key, 'reason' => $reason,
                    'old_value' => ['locked' => $old !== null, 'value' => $old['value'] ?? null], 'new_value' => ['locked' => $new !== null, 'value' => $new]]);
                $changed++;
            }
            if ($changed) {
                $est->update(['settings' => array_merge($est->settings ?? [], ['platform_controls' => $controls])]);
            }

            return $changed;
        });
    }
}
