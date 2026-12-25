<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Route;

/**
 * تفضيلات المستخدم (TAS-2768): تُحفظ في users.ui_prefs['p'] فتتبعه على كل أجهزته.
 * اللغة في ui_prefs['locale'] (SetLocale)، وأعمدة الجداول في ui_prefs['cols'].
 */
class UserPrefs
{
    public const DEFAULTS = [
        'nav_collapsed' => false,        // القائمة الجانبية مطوية افتراضيًا (الشاشات من 1280)
        'nav_expand' => 'hover',         // hover | click: توسّع المطوية بالمرور أو بالنقر فقط
        'nav_pos_collapse' => true,      // طيّها تلقائيًا في نقطة البيع
        'theme' => 'light',              // system | light | dark — الفاتح افتراضيًا لا الجهاز (طلب حسن #41)
        'font_size' => 'md',             // sm | md | lg
        'density' => 'comfortable',      // comfortable | compact
        'date_format' => 'ymd',          // ymd 2026-11-30 | dmy 30/11/2026 | long 30 نوفمبر 2026
        'time_format' => '12',           // 12 (02:30 م) | 24 (14:30) في حقول الوقت
        'digits' => 'latn',              // latn 123 | arab ١٢٣ (في الواجهة العربية)
        'pos_mode' => 'register',        // register (إعداد الصندوق) | touch | keys
        'pos_sounds' => true,
        'pos_auto_print' => 'register',  // register | on | off
        'bell_hide' => [],               // مجموعات التنبيهات المخفية من الجرس (BELL_GROUPS)
        'bell_sound' => false,           // صوت عند زيادة التنبيهات
        'home' => 'dashboard',           // الصفحة بعد الدخول (HOMES)
        'help_fab' => true,              // زر «تحتاج مساعدة؟» العائم (TAS-3634)
        'order_alarm' => true,           // نغمة الطلب الجديد تتكرر حتى يفتح الموظف الطلبات (TAS-3945، OrderAlarm)
        'order_tone' => 'pager',         // OrderAlarm::TONES
    ];

    public const CHOICES = [
        'nav_expand' => ['hover', 'click'],
        'theme' => ['system', 'light', 'dark'],
        'font_size' => ['sm', 'md', 'lg'],
        'density' => ['comfortable', 'compact'],
        'date_format' => ['ymd', 'dmy', 'long'],
        'time_format' => ['12', '24'],
        'digits' => ['latn', 'arab'],
        'pos_mode' => ['register', 'touch', 'keys'],
        'pos_auto_print' => ['register', 'on', 'off'],
        'order_tone' => ['pager', 'message', 'bell'],
    ];

    public const BOOLS = ['nav_collapsed', 'nav_pos_collapse', 'pos_sounds', 'bell_sound', 'help_fab', 'order_alarm'];

    /** مجموعات تنبيهات الجرس: [التسمية، مفاتيح Alerts] */
    public const BELL_GROUPS = [
        'sales' => ['المبيعات والطلبات', ['orders_late', 'orders_due', 'quotes_accepted', 'quotes_expiring', 'requests', 'online_new', 'online_ready']],
        'customers' => ['العملاء', ['birthdays', 'recall_pending', 'deposits_expired', 'cashouts_pending']],
        'stock' => ['المخزون والمشتريات', ['batches_expired', 'batches_soon', 'low_stock', 'stock_runout', 'pr_pending', 'po_late']],
        'finance' => ['المالية والزكاة', ['zatca_rejected', 'custody_over_limit', 'custody_stale', 'cheques_in_due', 'cheques_with_collector', 'cheque_book_low', 'cheques_out_due', 'ledger_audit', 'prepaid_ending']],
        'team' => ['الفريق والمنشأة', ['sessions_long', 'leaves', 'org_docs_expired', 'org_docs_soon']],
    ];

    /** الصفحات المتاحة بعد الدخول (تُعرض حسب صلاحية المستخدم وإضافات منشأته) */
    public const HOMES = [
        'dashboard' => 'لوحة التحكم',
        'pos' => 'نقطة البيع',
        'invoices.index' => 'الفواتير',
        'online-orders.index' => 'الطلبات الإلكترونية',
        'quotations.index' => 'عروض الأسعار',
        'products' => 'الأصناف',
        'kitchen.index' => 'شاشة المطبخ',
        'reports.index' => 'التقارير',
    ];

    public static function get(?User $u): array
    {
        $saved = $u?->ui_prefs['p'] ?? [];

        return array_replace(self::DEFAULTS, array_intersect_key(is_array($saved) ? $saved : [], self::DEFAULTS));
    }

    /** هل اختار المستخدم الوضع (فاتح/داكن/حسب الجهاز) من الحساب، لا من متصفح قبل التفضيلات */
    public static function themeSet(?User $u): bool
    {
        return ! empty($u?->ui_prefs['theme_set']) || isset($u?->ui_prefs['p']['theme']);
    }

    public static function value(?User $u, string $key): mixed
    {
        return self::get($u)[$key];
    }

    /** يحفظ ما تغيّر فقط (المساوي للافتراضي لا يُخزَّن) */
    public static function save(User $u, array $changes): void
    {
        $p = array_replace(self::get($u), array_intersect_key($changes, self::DEFAULTS));
        $diff = array_filter($p, fn ($v, $k) => $v !== self::DEFAULTS[$k], ARRAY_FILTER_USE_BOTH);
        $prefs = $u->ui_prefs ?? [];
        // اختار الوضع بنفسه (ولو «حسب الجهاز» الافتراضي): لا يُعتمد بعده اختيار قديم محفوظ في المتصفح
        if (array_key_exists('theme', $changes)) {
            $prefs['theme_set'] = true;
        }
        if ($diff) {
            $prefs['p'] = $diff;
        } else {
            unset($prefs['p']);
        }
        $u->forceFill(['ui_prefs' => $prefs ?: null])->save();
    }

    /** @return array<string, string> route => التسمية */
    public static function homes(User $u): array
    {
        return array_filter(self::HOMES, fn ($label, $route) => Route::has($route)
            && ($route === 'dashboard' || ($u->canRoute($route) && Addons::routeOn($u->establishment, $route))), ARRAY_FILTER_USE_BOTH);
    }

    public static function homeUrl(User $u): string
    {
        $home = self::value($u, 'home');

        return route(array_key_exists($home, self::homes($u)) ? $home : 'dashboard');
    }

    /** تنبيهات الجرس بعد إخفاء المجموعات التي اختار المستخدم إخفاءها */
    public static function bellAlerts(User $u, array $alerts): array
    {
        $hidden = collect(self::BELL_GROUPS)->only(self::value($u, 'bell_hide'))->flatMap(fn ($g) => $g[1])->all();

        return $hidden ? array_values(array_filter($alerts, fn ($a) => ! in_array($a['key'], $hidden, true))) : $alerts;
    }

    /** فئات <html> التي تطبّق التفضيلات قبل الرسم */
    public static function htmlClasses(?User $u, bool $pos = false): string
    {
        $p = self::get($u);

        return implode(' ', array_filter([
            ($p['nav_collapsed'] || ($pos && $p['nav_pos_collapse'])) ? 'nav-rail' : null,
            $p['nav_expand'] === 'click' ? 'nav-click' : null,
            $p['font_size'] !== 'md' ? 'fs-'.$p['font_size'] : null,
            $p['density'] === 'compact' ? 'density-compact' : null,
        ]));
    }
}
