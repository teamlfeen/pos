<?php

namespace App\Platform;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\PlatformControlChange;
use App\Services\Rentals;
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

    /** type: bool | choice | number (نسبة 0–100) | int (min–max) */
    public const CONTROLS = [
        'credit' => ['label' => '«على الحساب» (البيع الآجل لعميل)', 'type' => 'bool'],
        'bnpl' => ['label' => '«اشترِ الآن وادفع لاحقًا» (تابي وتمارا)', 'type' => 'bool'],
        'pay_link' => ['label' => 'رابط الدفع من الصندوق', 'type' => 'bool'],
        'contract_payment' => ['label' => 'الدفع عند إصدار عقد الإيجار', 'type' => 'choice', 'options' => Rentals::CONTRACT_PAYMENT],
        'pos_mode' => ['label' => 'شاشة البيع في الصناديق', 'type' => 'choice', 'options' => ['touch' => 'شاشة لمس', 'keys' => 'لوحة مفاتيح وماسح']],
        'discount_cap' => ['label' => 'أعلى نسبة خصم بلا موافقة مدير', 'type' => 'number', 'min' => 0, 'max' => 100],
        'max_tabs' => ['label' => 'أقصى عدد للفواتير المفتوحة في الصندوق', 'type' => 'int', 'min' => 1, 'max' => self::MAX_TABS],
        'card_methods' => ['label' => 'عرض البطاقات (مدى وفيزا وماستركارد وApple Pay)', 'type' => 'choice', 'options' => \App\Services\PosPayLinks::CARD_MODES],
        // حجز الكمية لمتجر هذه المنشأة وحده (TAS-2879)، ويتقدم على التثبيت العام في «إعدادات المتاجر»
        'online_reserve' => ['label' => 'حجز كمية طلبات المتجر الإلكتروني', 'type' => 'choice', 'options' => \App\Models\OnlineStore::RESERVE_ON],
    ];

    public const BOOL_OPTIONS = ['1' => 'مسموح', '0' => 'ممنوع'];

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
            'pay_link' => __('حسب إعداد المتجر الإلكتروني'),
            'contract_payment' => self::valueLabel($key, Rentals::settings($est, raw: true)['contract_payment']),
            'pos_mode' => __('حسب إعداد كل صندوق'),
            'discount_cap' => $p['discount_cap'] === null ? __('بلا حد (حد كل دور فقط)') : self::valueLabel($key, $p['discount_cap']),
            'max_tabs' => (string) self::MAX_TABS,
            'online_reserve' => ($g = \App\Models\OnlineStore::reserveLock()) ? __('مثبّت لكل المتاجر: :v', ['v' => self::valueLabel($key, $g)])
                : (($s = \App\Models\OnlineStore::where('establishment_id', $est->id)->first()) ? self::valueLabel($key, $s->reserveOn()) : __('لا متجر إلكتروني')),
            'card_methods' => __('حسب إعداد المنصة العام: :v', ['v' => self::valueLabel($key, \App\Services\StorePayments::platform()['card_mode'] ?? 'all')]),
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
