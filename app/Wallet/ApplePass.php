<?php

namespace App\Wallet;

use App\Models\WalletPass;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet: ملف ‎.pkpass (storeCard) موقّع بشهادة Pass Type ID، وخدمة التحديث (webServiceURL)
 * التي يسأل عنها الجهاز بعد إشعار APNs فارغ يرسله push عند تغيّر الرصيد.
 */
class ApplePass
{
    /** أقصى عدد لأزرار الإجراءات في وجه البطاقة (Apple) */
    public const MAX_ACTIONS = 2;

    public static function enabled(): bool
    {
        $c = config('wallet.apple');

        return filled($c['pass_type_id']) && filled($c['team_id']) && filled($c['certificate']) && is_file((string) $c['certificate'])
            && filled($c['wwdr']) && is_file((string) $c['wwdr']);
    }

    /** محتوى pass.json */
    public static function json(WalletPass $pass): array
    {
        $c = $pass->content();
        $colors = $pass->colors();
        if ($c['kind'] === 'order') {
            return self::orderJson($pass, $c, $colors);
        }
        if ($c['kind'] === 'staff') {
            return self::staffJson($pass, $c, $colors);
        }
        $money = fn (float $v) => ['value' => $v, 'currencyCode' => 'SAR'];
        if ($c['kind'] === 'gift') {
            // بطاقة الهدية: الرصيد مرسوم في الشريط العلوي برمز الريال (Strip)، فلا حقل رئيسي فوقه
            [$header, $primary] = [[], []];
            $secondary = array_values(array_filter([
                ['key' => 'title', 'label' => __('البطاقة'), 'value' => $c['title']],
                $c['holder'] ? ['key' => 'holder', 'label' => __('المستلم'), 'value' => $c['holder']] : null,
            ]));
            // حقل التاريخ مع dateStyle يجب أن يكون تاريخًا ووقتًا كاملين (ISO 8601)، وإلا رفض الآيفون البطاقة كلها
            $auxiliary = array_values(array_filter([
                ['key' => 'number', 'label' => __('رقم البطاقة'), 'value' => $c['display_code']],
                $c['expires'] ? ['key' => 'expires', 'label' => __('صالحة حتى'), 'value' => $c['expires']->copy()->startOfDay()->toIso8601String(), 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleNone', 'ignoresTimeZone' => true] : null,
                $c['status'] ? ['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status']] : null,
            ]));
        } elseif ($c['kind'] === 'gym') {
            // عضوية النادي (TAS-3615): اسم النادي في الرأس، والباقة والمشترك، والرقم والنهاية والحالة
            [$header, $primary] = [[], []];
            $secondary = array_values(array_filter([
                ['key' => 'title', 'label' => __('العضوية'), 'value' => $c['title']],
                $c['holder'] ? ['key' => 'holder', 'label' => __('المشترك'), 'value' => $c['holder']] : null,
            ]));
            $auxiliary = array_values(array_filter([
                ['key' => 'number', 'label' => __('رقم العضوية'), 'value' => $c['display_code']],
                ['key' => 'expires', 'label' => __('تنتهي في'), 'changeMessage' => __('تنتهي عضويتك الآن في %@'), 'value' => $c['expires']->copy()->startOfDay()->toIso8601String(), 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleNone', 'ignoresTimeZone' => true],
                $c['status'] ? ['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status']] : null,
            ]));
        } elseif ($c['kind'] === 'discount') {
            // بطاقة الخصم (TAS-2984): اسم الشبكة في الرأس، والخطة والحامل، والرقم والصلاحية والحالة
            [$header, $primary] = [[], []];
            $secondary = array_values(array_filter([
                ['key' => 'title', 'label' => __('العضوية'), 'value' => $c['title']],
                $c['holder'] ? ['key' => 'holder', 'label' => __('حامل البطاقة'), 'value' => $c['holder']] : null,
            ]));
            $auxiliary = array_values(array_filter([
                ['key' => 'number', 'label' => __('رقم البطاقة'), 'value' => $c['display_code']],
                ['key' => 'expires', 'label' => __('صالحة حتى'), 'value' => $c['expires']->copy()->startOfDay()->toIso8601String(), 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleNone', 'ignoresTimeZone' => true],
                $c['status'] ? ['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status']] : null,
            ]));
        } else {
            [$header, $primary, $secondary, $auxiliary] = self::memberFields($c, $money);
        }
        // بلا حقول رأس في تصميم بطاقة العميل: القيمة الرئيسية (كالنقاط) في الجهة المقابلة للشعار والاسم بدل الشريط،
        // ما لم يكتب التاجر نصًّا للشريط أو كان الرئيسي بيانات العميل (مكانها أسفل البطاقة). وPoster بحقوله كما هي (الرأس فيه للاسم)
        [$face, $main] = $c['kind'] === 'member' && ! $header && $primary && ! $c['strip_text'] && ! in_array($primary[0]['key'], ['code', 'holder'], true)
            ? [[['textAlignment' => 'PKTextAlignmentRight'] + $primary[0]], array_slice($primary, 1)] : [$header, $primary];
        // الخلف بترتيب ثابت (TAS-3218): البطاقة، ثم طريقة الاستخدام، ثم المتجر وفروعه، ثم المتجر الإلكتروني والتواصل، ثم رابط التفاصيل
        $info = StoreInfo::for($pass->establishment, $pass->design());
        $back = array_values(array_filter([
            ...($c['kind'] === 'member' ? self::memberBack($c, $money) : []),
            $c['kind'] === 'gift' ? ['key' => 'balance', 'label' => __('الرصيد'), 'changeMessage' => __('رصيد البطاقة الآن %@'), ...$money($c['balance'])] : null,
            $c['message'] ? ['key' => 'message', 'label' => __('الرسالة'), 'value' => $c['message']] : null,
            ! empty($c['footer']) ? ['key' => 'footer', 'label' => $c['title'], 'value' => $c['footer']] : null,
            ['key' => 'how', 'label' => __('طريقة الاستخدام'), 'value' => match ($c['kind']) {
                'gift' => __('اعرض الرمز عند الدفع ليُخصم المبلغ من رصيد البطاقة.'),
                'discount' => __('اعرض الرمز عند الشريك قبل الدفع ليمسحه ويطبق خصمك.'),
                'gym' => __('اعرض الرمز عند الاستقبال للدخول. والرمز المتجدد في بوابة المشتركين.'),
                default => __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.'),
            }],
            ['key' => 'store', 'label' => __('المتجر'), 'value' => $c['store']],
            ...self::storeBack($info),
            self::link('link', __('تفاصيل البطاقة'), $pass->publicUrl(), __('عرض البطاقة ورصيدها')),
        ]));

        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => config('wallet.apple.pass_type_id'),
            'teamIdentifier' => config('wallet.apple.team_id'),
            'serialNumber' => $pass->serial,
            'organizationName' => $c['store'],
            'description' => $c['title'].' — '.$c['store'],
            // اسم المتجر مرسوم بخط Cairo Bold بجانب الشعار في logo.png (Images::apple)، والرأس في الجهة المقابلة لقيمة البطاقة
            'backgroundColor' => self::rgb($colors['bg']),
            'foregroundColor' => self::rgb($colors['fg']),
            'labelColor' => self::rgb($colors['label']),
            'webServiceURL' => url('/api/wallet/apple'),
            'authenticationToken' => $pass->auth_token,
            // بطاقة الرصيد المستنفدة أو الملغاة تنتهي وقت تحديثها الأخير (TAS-3364)، فينقلها iOS إلى «البطاقات المنتهية» مع voided
            'expirationDate' => ($c['kind'] === 'gift' && $c['voided'] && ! $c['expires']?->isPast() ? $pass->updated_at : $c['expires']?->copy()->endOfDay())?->toIso8601String(),
            'voided' => $c['voided'] ?: null,
            'barcodes' => self::barcodes($c),
            // الفروع ذات الإحداثيات: تظهر البطاقة على شاشة القفل قرب الفرع
            'locations' => array_map(fn ($l) => ['latitude' => $l['latitude'], 'longitude' => $l['longitude'],
                'relevantText' => __(':branch قريب منك، اعرض البطاقة عند الدفع.', ['branch' => $l['name']])], StoreInfo::locations($info['branches'])) ?: null,
            'storeCard' => ['headerFields' => $face, 'primaryFields' => $main, 'secondaryFields' => $secondary, 'auxiliaryFields' => $auxiliary, 'backFields' => $back],
            // iOS 27 (TAS-3368): يفضّل Wallet نمط Poster Generic عند وجوده، والأجهزة الأقدم تعرض storeCard كما هو
            'posterGeneric' => self::posterOn() ? self::poster($c, $money, $header, $primary, $secondary, $auxiliary, $back) : null,
            // أزرار وجه البطاقة في iOS 27 بصيغة Apple {identifier,type,url}، وتُوقف بالإعداد عند الحاجة (docs/WALLET.md)
            'featuredActions' => config('wallet.apple.featured_actions') ? (self::featuredActions($pass, $c, $info) ?: null) : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * بطاقة الطلب بدل البيجر (TAS-3936): بلا رمز ولا شريط، تنتهي بعد يوم من الطلب أو عند تسليمه.
     * وتبقى على شاشة القفل من الطلب حتى التسليم (طلب حسن، TAS-3940): نمط generic لأن Wallet لا يأخذ بتاريخ الصلة
     * في storeCard، وrelevantDates من وقت الطلب إلى انتهائه (iOS 18+، وrelevantDate للأقدم). والتسليم يلغي البطاقة فتختفي،
     * وتغيّر الحالة يصل إشعارًا بـ changeMessage. وقرب الفرع أيضًا إن كانت له إحداثيات.
     */
    private static function orderJson(WalletPass $pass, array $c, array $colors): array
    {
        [$header, $primary, $secondary, $auxiliary, $back] = OrderPass::appleFields($c);
        $b = $c['branch_model'];
        $placed = ($c['placed'] ?? $pass->created_at)->copy();
        $until = $placed->copy()->addDay();

        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => config('wallet.apple.pass_type_id'),
            'teamIdentifier' => config('wallet.apple.team_id'),
            'serialNumber' => $pass->serial,
            'organizationName' => $c['store'],
            'description' => __('طلبك لدى :store', ['store' => $c['store']]),
            'backgroundColor' => self::rgb($colors['bg']),
            'foregroundColor' => self::rgb($colors['fg']),
            'labelColor' => self::rgb($colors['label']),
            'webServiceURL' => url('/api/wallet/apple'),
            'authenticationToken' => $pass->auth_token,
            'expirationDate' => $until->toIso8601String(),
            'voided' => $c['voided'] ?: null,
            'relevantDate' => $c['voided'] ? null : $placed->toIso8601String(),
            'relevantDates' => $c['voided'] ? null : [['startDate' => $placed->toIso8601String(), 'endDate' => $until->toIso8601String()]],
            'locations' => $b?->lat !== null && $b?->lng !== null ? [['latitude' => $b->lat, 'longitude' => $b->lng, 'relevantText' => $c['status']]] : null,
            'generic' => ['headerFields' => $header, 'primaryFields' => $primary, 'secondaryFields' => $secondary, 'auxiliaryFields' => $auxiliary, 'backFields' => $back],
        ] + self::smart($pass, $c, [$header, $primary, $secondary, $auxiliary, $back]), fn ($v) => $v !== null);
    }

    /** بطاقة الموظف (TAS-3938): storeCard بلا رمز ولا انتهاء، وشريطها الشعار كبيرًا في الوسط (BUG-5124)، وتغيّر «آخر طلب» يُظهر الإشعار على شاشة القفل */
    private static function staffJson(WalletPass $pass, array $c, array $colors): array
    {
        [$header, $primary, $secondary, $auxiliary, $back] = StaffPass::appleFields($c);

        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => config('wallet.apple.pass_type_id'),
            'teamIdentifier' => config('wallet.apple.team_id'),
            'serialNumber' => $pass->serial,
            'organizationName' => $c['store'],
            'description' => __('بطاقة الموظف لدى :store', ['store' => $c['store']]),
            'backgroundColor' => self::rgb($colors['bg']),
            'foregroundColor' => self::rgb($colors['fg']),
            'labelColor' => self::rgb($colors['label']),
            'webServiceURL' => url('/api/wallet/apple'),
            'authenticationToken' => $pass->auth_token,
            'voided' => $c['voided'] ?: null,
            'storeCard' => ['headerFields' => $header, 'primaryFields' => $primary, 'secondaryFields' => $secondary, 'auxiliaryFields' => $auxiliary, 'backFields' => $back],
        ] + self::smart($pass, $c, [$header, $primary, $secondary, $auxiliary, $back]), fn ($v) => $v !== null);
    }

    /**
     * البطاقة الذكية في iOS 27 لبطاقة الطلب وبطاقة الموظف (TAS-3940): نمط Poster Generic من حقول storeCard نفسها
     * (والأجهزة الأقدم تعرض storeCard)، وزر الوجه order. وتغيّر الحقل ذي changeMessage يُظهر الإشعار في النمطين.
     */
    private static function smart(WalletPass $pass, array $c, array $fields): array
    {
        [$header, $primary, $secondary, $auxiliary, $back] = $fields;
        $money = fn (float $v) => ['value' => $v, 'currencyCode' => 'SAR'];

        return [
            'posterGeneric' => self::posterOn() ? self::poster($c, $money, $header, $primary, $secondary, $auxiliary, $back) : null,
            'featuredActions' => config('wallet.apple.featured_actions') ? (self::featuredActions($pass, $c) ?: null) : null,
        ];
    }

    /**
     * نمط Poster في iOS 27 موقوف افتراضيًا (بلاغ حسن 25/12، IMG_6722): يضع الرأس تحت مستوى الشعار، ويكتب الحقول بخط أحادي
     * يباعد بين الحروف فتنفصل العربية، ولا يقبل الاسم بجانب الشعار. وstoreCard على iOS 27 نفسه يعرض الشعار والاسم في سطر،
     * والقيمة مقابلهما، والحقول ثم الرمز (مرجعه IMG_6723). يعود بـ WALLET_APPLE_POSTER=true.
     */
    public static function posterOn(): bool
    {
        return (bool) config('wallet.apple.poster');
    }

    /** اسم المتجر المرسوم بجانب الشعار (Images::apple): اسم العلامة في بطاقة العميل إن كان ظاهرًا، واسم المتجر في غيرها */
    public static function brandName(array $c): ?string
    {
        return $c['kind'] === 'member' ? $c['brand'] : $c['store'];
    }

    /**
     * وجه Poster Generic من حقول storeCard: الرأس الأول، وحتى 4 رئيسية (رصيد بطاقة الهدية أولًا لأن الشريط لا يظهر فيه)،
     * والتذييل حقلان (بقية الرأس كالطلب، ثم حقول الهدية والخصم المساعدة، ثم ما زاد عن الرئيسية)، والخلف نفسه.
     */
    private static function poster(array $c, \Closure $money, array $header, array $primary, array $secondary, array $auxiliary, array $back): array
    {
        // بطاقة العميل: كل حقولها رئيسية. الهدية والخصم: الرقم والصلاحية في التذييل، والحالة (ملغاة، منتهية) أولها
        $member = $c['kind'] === 'member';
        $main = [
            ...($c['kind'] === 'gift' ? [['key' => 'p_balance', 'label' => __('الرصيد'), ...$money($c['balance'])]] : []),
            ...$primary, ...$secondary, ...($member ? $auxiliary : []),
        ];
        // اسم المتجر رأس Poster (لا يُرسم بجانب primaryLogo)، وبقية الرأس في التذييل، وعدد الأختام رئيسي
        $name = self::brandName($c);
        $visits = array_values(array_filter($header, fn ($f) => $f['key'] === 'visits'));
        $header = array_values(array_filter($header, fn ($f) => $f['key'] !== 'visits'));
        $header = $name !== null ? [['key' => 'brand', 'value' => $name, 'textAlignment' => 'PKTextAlignmentRight'], ...$header] : $header;
        $main = [...$visits, ...$main];
        // بطاقة الأختام: عدد الأختام أول حقل، فيظهر في شريط الوجه تحت الأختام المرسومة
        if (! empty($c['stamps'])) {
            usort($main, fn ($a, $b) => ($b['key'] === 'visits') <=> ($a['key'] === 'visits'));
        }
        $foot = $member ? [] : [...array_filter($auxiliary, fn ($f) => $f['key'] === 'status'), ...array_filter($auxiliary, fn ($f) => $f['key'] !== 'status')];

        return [
            // الرأس بلا تسمية: Wallet يكتب التسميات بتباعد بين الحروف يفصل حروف العربية (بلاغ حسن 22/12)، والشعار والعلامة يكفيان.
            // والمفتاح محذوف لا فارغ: التسمية الفارغة تحجز سطرًا فينزل الاسم عن مستوى الشعار (بلاغ حسن 25/12)
            'headerFields' => array_map(fn ($f) => array_diff_key($f, ['label' => true]), array_slice($header, 0, 1)),
            'primaryFields' => array_slice($main, 0, 4),
            'footerFields' => array_values(array_slice([...array_slice($header, 1), ...$foot, ...array_slice($main, 4)], 0, 2)),
            'backFields' => $back,
        ];
    }

    /**
     * أزرار الإجراءات المميزة (Featured Actions، iOS 27) بالأولوية: تتبّع الطلب المفتوح (order)،
     * ثم شحن الرصيد (addToBalance)، ثم المتجر الإلكتروني (shop)، ثم مزايا الولاء أو العضوية في صفحة البطاقة (membershipBenefits). زران على الأكثر.
     * الصيغة من Apple (WWDC26، الجلسة 209): identifier فريد وtype وurl، والنص والأيقونة يضعهما Wallet حسب النوع.
     * لا زر place: يفتح الخرائط على موقع واحد بمعرّف مكان لم تنشر Apple مفتاحه، والفروع في ظهر البطاقة.
     * زر الشحن لا يظهر إلا مع رابط شحن ذاتي في محتوى البطاقة (topup_url): حين يفعّل المتجر الرصيد المدفوع مسبقًا (TAS-3372).
     * ولا أزرار للبطاقة الموقوفة.
     *
     * @return list<array{identifier: string, type: string, url: string}>
     */
    public static function featuredActions(WalletPass $pass, array $c, ?array $info = null): array
    {
        if ($c['voided']) {
            return [];
        }
        // بطاقة الطلب: «تتبّع الطلب» يفتح صفحة متابعته، وبطاقة الموظف: يفتح طلباته المنتظرة فيقبلها أو يجهزها (TAS-3940)
        if (in_array($c['kind'], ['order', 'staff'], true)) {
            return [['identifier' => 'order', 'type' => 'order', 'url' => $c['url']]];
        }
        $info ??= StoreInfo::for($pass->establishment, $pass->design());
        $order = $c['order'] ?? null;

        $action = fn (string $type, string $url) => ['identifier' => $type, 'type' => $type, 'url' => $url];

        return array_slice(array_values(array_filter([
            $c['kind'] === 'member' && $order && $order['open'] && $order['url'] ? $action('order', $order['url']) : null,
            ! empty($c['topup_url']) ? $action('addToBalance', $c['topup_url']) : null,
            $info['store_url'] ? $action('shop', $info['store_url']) : null,
            ($c['kind'] === 'member' && $c['points'] !== null) || in_array($c['kind'], ['discount', 'gym'], true) ? $action('membershipBenefits', $pass->publicUrl()) : null,
        ])), 0, self::MAX_ACTIONS);
    }

    /**
     * حقول بطاقة العميل حسب تصميمها (TAS-2966): الرأس (العنوان فوق اسم العلامة، ثم حقول الرأس)، والرئيسي على الشريط
     * (وتسميته نص الشريط إن كُتب، أو نص الشريط وحده بلا حقل رئيسي)، ثم الحقول الثانوية في صفين (أربعة معًا على الأكثر، والحالة أولًا).
     */
    private static function memberFields(array $c, \Closure $money): array
    {
        $e = $c['entries'];
        $field = function (array $x, string $place) use ($money, $c) {
            $key = ['balance' => 'credit', 'name' => 'holder', 'code' => $place === 'primary' ? 'code' : 'number'][$x['field']] ?? $x['field'];
            $f = ['key' => $key, 'label' => $x['label']] + ($x['type'] === 'money' ? $money((float) $x['value']) : ['value' => $x['value']]);
            $change = ['points' => __('رصيد نقاطك الآن %@'), 'tier' => __('مستواك الآن %@'), 'balance' => __('رصيدك الآن %@'),
                'order' => __('طلبك %@'), 'cards' => __('رصيد بطاقاتك الآن %@')][$x['field']] ?? null;
            // إشعار شاشة القفل يتبع إعداد التاجر (TAS-3364)
            $change = ($c['notify'] ?? true) ? $change : null;

            return $change ? $f + ['changeMessage' => $change] : $f;
        };
        // العلامة مرسومة بجانب الشعار، فالرأس لحقول الرأس في التصميم. وإن أخفى التاجر العلامة: عنوان البطاقة في الرأس
        $header = $c['brand'] !== null ? [] : [['key' => 'brand', 'value' => $c['title'], 'textAlignment' => 'PKTextAlignmentRight']];
        foreach ($e['header'] as $x) {
            $header[] = $field($x, 'header');
        }
        $primary = array_map(fn ($x) => $field($x, 'primary'), $e['primary']);
        if ($c['strip_text']) {
            $primary = $primary ? [['label' => $c['strip_text']] + $primary[0]] : [['key' => 'strip', 'label' => '', 'value' => $c['strip_text']]];
        }
        $rest = [...($c['status'] ? [['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status']]] : []), ...array_map(fn ($x) => $field($x, 'secondary'), $e['secondary'])];
        // بطاقة الأختام (TAS-3805): الأختام مرسومة في الشريط، فلا حقل رئيسي يكتب فوقها
        if (! empty($c['stamps'])) {
            [$rest, $primary] = [[...$primary, ...$rest], []];
            // عدد الأختام في الرأس مقابل الشعار والاسم، كبطاقات الأختام المعروفة (مرجع حسن IMG_6723)
            // مختصرًا «الأختام 4/6» ليتسع بجانب الاسم، ورسالة التغيّر نفسها
            $visits = array_map(fn ($f) => ['label' => __('الأختام'), 'value' => min($c['stamps']['have'], $c['stamps']['of']).'/'.$c['stamps']['of'], 'textAlignment' => 'PKTextAlignmentRight'] + $f,
                array_values(array_filter($rest, fn ($f) => $f['key'] === 'visits')));
            [$header, $rest] = [[...$visits, ...$header], array_values(array_filter($rest, fn ($f) => $f['key'] !== 'visits'))];
            // القسائم المجانية المكتسبة أول الحقول بدل خانة الهدية في الرسم (مرجع حسن IMG_6727)
            array_unshift($rest, ['key' => 'free', 'label' => __('قسائم مجانية'), 'value' => (int) ($c['stamps']['free'] ?? 0)]
                + (($c['notify'] ?? true) ? ['changeMessage' => __('قسائمك المجانية الآن %@')] : []));
        }
        $rest = array_slice($rest, 0, 4);
        // بيانات العميل (الاسم والرقم) في الصف الأخير قبل الرمز، والقيم فوقها (بلاغ حسن IMG_6723)
        $who = fn ($f) => in_array($f['key'], ['holder', 'number'], true);
        [$values, $ids] = [array_values(array_filter($rest, fn ($f) => ! $who($f))), array_values(array_filter($rest, $who))];
        if ($ids && count($values) <= 2) {
            return [$header, $primary, $values, $ids];
        }

        return [$header, $primary, array_slice([...$values, ...$ids], 0, 2), array_slice([...$values, ...$ids], 2)];
    }

    /** حقول خلف بطاقة العميل المنقولة إليه من تصميمها */
    private static function memberBack(array $c, \Closure $money): array
    {
        // اسم البطاقة (البرنامج) في الخلف: الوجه للعلامة بجانب الشعار وقيمة البطاقة مقابلها
        $back = $c['brand'] !== null ? [['key' => 'title', 'label' => __('البطاقة'), 'value' => $c['title']]] : [];
        foreach ($c['entries']['back'] as $x) {
            $back[] = ['key' => 'b_'.$x['field'], 'label' => $x['label']] + ($x['type'] === 'money' ? $money((float) $x['value']) : ['value' => $x['value']]);
        }
        // روابط الخدمة (TAS-3364): تتبّع الطلب، والتواصل، وطلباتي، وآخر فاتورة، وبطاقات الرصيد
        foreach ($c['links'] ?? [] as $l) {
            $back[] = self::link('l_'.$l['key'], $l['label'], $l['url'], $l['text']);
        }

        return $back;
    }

    /**
     * بيانات المتجر في الخلف: عدد الفروع ورابط صفحتها، ثم حقل لكل فرع (العنوان والهاتف والدوام والاتجاهات)،
     * ثم المتجر الإلكتروني، ثم التواصل والحسابات. الروابط نص قصير قابل للمس (attributedValue) والقيمة الخام بديل.
     */
    private static function storeBack(array $info): array
    {
        $back = [];
        $count = $info['total'];
        if ($count > 1 || $info['branches_url']) {
            $summary = app()->isLocale('en') ? $count.' '.($count === 1 ? 'branch' : 'branches') : ($count === 1 ? 'فرع واحد' : ($count === 2 ? 'فرعان' : $count.' '.($count <= 10 ? 'فروع' : 'فرعًا')));
            if ($count > count($info['branches'])) {
                $summary .= ' — '.__('أول :n منها هنا', ['n' => count($info['branches'])]);
            }
            $back[] = $info['branches_url']
                ? self::link('branches', __('الفروع'), $info['branches_url'], __('كل الفروع على الخريطة'), $count ? $summary : null)
                : ['key' => 'branches', 'label' => __('الفروع'), 'value' => $summary];
        }
        $e = fn (string $s) => htmlspecialchars($s, ENT_NOQUOTES);
        foreach ($info['branches'] as $b) {
            $lines = StoreInfo::branchLines($b);
            if (! $lines && ! $b['map']) {
                continue;
            }
            $plain = [...$lines, ...($b['map'] ? [__('الاتجاهات').': '.$b['map']] : [])];
            $rich = array_map(fn ($l) => $e($l), array_filter([$b['address'], $b['hours'] ? __('الدوام').': '.$b['hours'] : null]));
            if ($b['phone']) {
                array_splice($rich, $b['address'] ? 1 : 0, 0, $e(__('الهاتف')).': <a href="tel:'.$e(preg_replace('/[^\d+]/', '', $b['phone'])).'">'.$e($b['phone']).'</a>');
            }
            if ($b['map']) {
                $rich[] = '<a href="'.htmlspecialchars($b['map']).'">'.$e(__('الاتجاهات على الخريطة')).'</a>';
            }
            $back[] = ['key' => 'br_'.$b['id'], 'label' => $b['name'], 'value' => implode("\n", $plain), 'attributedValue' => implode("\n", $rich)];
        }
        if ($info['store_url']) {
            $back[] = self::link('online', __('المتجر الإلكتروني'), $info['store_url'], __('تسوّق أونلاين'));
        }
        foreach ($info['contacts'] as $l) {
            $back[] = $l['url'] ? self::link('c_'.$l['key'], $l['label'], $l['url'], $l['value']) : ['key' => 'c_'.$l['key'], 'label' => $l['label'], 'value' => $l['value']];
        }

        return $back;
    }

    /** حقل رابط: نص قصير قابل للمس، والرابط الكامل قيمة بديلة (وقبله سطر اختياري) */
    private static function link(string $key, string $label, string $url, string $text, ?string $before = null): array
    {
        $e = fn (string $s) => htmlspecialchars($s, ENT_NOQUOTES);
        $plain = in_array(parse_url($url, PHP_URL_SCHEME), ['tel', 'mailto'], true) ? $text : $url;

        return ['key' => $key, 'label' => $label, 'value' => ($before ? $before."\n" : '').$plain,
            'attributedValue' => ($before ? $e($before)."\n" : '').'<a href="'.htmlspecialchars($url).'">'.$e($text).'</a>'];
    }

    /**
     * الرمز: QR أو باركود Code 128 أو Code 39 أو بلا رمز (بطاقة العميل)، ونص تحته من التصميم.
     * Code 39 من iOS 27 (TAS-3368)، فيتبعه Code 128 بديلًا: يعرض الجهاز أول رمز يدعمه بترتيب القائمة.
     */
    private static function barcodes(array $c): ?array
    {
        $kind = $c['barcode'] ?? 'qr';
        if ($kind === 'code39' && ! CardDesign::code39Ok($c['code'])) {
            $kind = 'code128';
        }
        $formats = ['qr' => ['PKBarcodeFormatQR'], 'code128' => ['PKBarcodeFormatCode128'], 'code39' => ['PKBarcodeFormatCode39', 'PKBarcodeFormatCode128']][$kind] ?? [];
        if (! $formats) {
            return null;
        }
        $alt = array_key_exists('barcode_text', $c) ? $c['barcode_text'] : $c['display_code'];

        return array_map(fn ($f) => array_filter(['format' => $f, 'message' => $c['code'], 'messageEncoding' => 'iso-8859-1', 'altText' => $alt], fn ($v) => $v !== null), $formats);
    }

    /** ملف ‎.pkpass: الملفات، وmanifest.json ببصمات SHA-1، وsignature (CMS منفصل بصيغة DER) */
    private static function rgb(string $hex): string
    {
        return 'rgb('.implode(',', array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5])).')';
    }

    public static function build(WalletPass $pass): string
    {
        if (! self::enabled()) {
            throw new RuntimeException('Apple Wallet is not configured.');
        }
        [$c, $design, $colors, $logo] = [$pass->content(), $pass->design(), $pass->colors(), $pass->logoPath()];
        $files = ['pass.json' => json_encode(self::json($pass), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        // بطاقة الطلب (TAS-3936) وبطاقة الموظف (TAS-3938): الشعار والأيقونة بلا شريط، وصور Poster (TAS-3940)
        $smart = in_array($c['kind'], ['order', 'staff'], true);
        $plate = $pass->logoPlate();
        $files += Images::apple($pass->establishment, $logo, self::brandName($c), $colors['fg'], $plate)
            // بطاقة الموظف: شعار المتجر كبيرًا في الوسط (BUG-5124)
            + ($c['kind'] === 'staff' ? Strip::staff($pass->establishment, $logo, $colors, $plate) : [])
            + ($smart ? [] : Strip::apple($c, $design, $colors, Stamps::usesLogo(Stamps::shapeOf($design)) ? Images::onDark($pass->establishment, $logo)[0] ?? null : null))
            // نمط Poster في iOS 27 إن فُعّل (TAS-3805): الشعار في primaryLogo ووجه البطاقة في artwork، ولا يرسم فيه logo ولا strip
            + (self::posterOn() ? Images::primaryLogo($pass->establishment, $logo, $plate) + Poster::apple($pass->establishment, $c, $smart ? null : $design, $colors, $logo) : []);
        $manifest = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES);
        $files['manifest.json'] = $manifest;
        $files['signature'] = self::sign($manifest);

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($files as $name => $data) {
            $zip->addFromString($name, $data);
        }
        $zip->close();
        $out = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $out;
    }

    /** إشعار فارغ لكل جهاز سجّل البطاقة، فيطلب الجهاز النسخة الجديدة. الرمز المرفوض (410) يُحذف */
    public static function push(WalletPass $pass): int
    {
        if (! self::enabled() || $pass->devices()->doesntExist()) {
            return 0;
        }
        [$cert, $key] = self::credentials();
        $pem = tempnam(sys_get_temp_dir(), 'apns');
        file_put_contents($pem, $cert.$key);
        $sent = 0;
        try {
            foreach ($pass->devices as $device) {
                $r = Http::withOptions(['cert' => $pem, 'version' => 2.0])->withHeaders(['apns-topic' => config('wallet.apple.pass_type_id')])
                    ->timeout(10)->withBody('{}', 'application/json')->post(rtrim(config('wallet.apple.push_url'), '/').'/3/device/'.$device->push_token);
                if ($r->status() === 410) {
                    $device->delete();
                } elseif ($r->successful()) {
                    $sent++;
                }
            }
        } finally {
            @unlink($pem);
        }

        return $sent;
    }

    private static function sign(string $manifest): string
    {
        [$cert, $key] = self::credentials();
        $dir = sys_get_temp_dir();
        [$in, $out] = [tempnam($dir, 'mf'), tempnam($dir, 'sig')];
        file_put_contents($in, $manifest);
        try {
            if (! openssl_cms_sign($in, $out, $cert, $key, [], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, (string) config('wallet.apple.wwdr'))) {
                throw new RuntimeException('Apple Wallet signing failed: '.openssl_error_string());
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    /** الشهادة والمفتاح بصيغة PEM من ملف ‎.p12 أو PEM */
    private static function credentials(): array
    {
        $file = (string) config('wallet.apple.certificate');
        $password = (string) config('wallet.apple.password');
        $raw = (string) file_get_contents($file);
        if (str_contains($raw, '-----BEGIN')) {
            $key = openssl_pkey_get_private($raw, $password);
            if (! $key || ! openssl_pkey_export($key, $keyPem) || ! openssl_x509_export($raw, $certPem)) {
                throw new RuntimeException('Apple Wallet certificate (PEM) could not be read.');
            }

            return [$certPem, $keyPem];
        }
        if (! openssl_pkcs12_read($raw, $p12, $password)) {
            throw new RuntimeException('Apple Wallet certificate (.p12) could not be read: convert it to PEM (docs/WALLET.md).');
        }

        return [$p12['cert'], $p12['pkey']];
    }
}
