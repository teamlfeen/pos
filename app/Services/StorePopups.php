<?php

namespace App\Services;

use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\StoreSubscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * النوافذ المنبثقة في المتجر (TAS-2833): يصممها التاجر من «تصميم المتجر» — صورة وعنوان ونص وزر وملاحظة صغيرة —
 * ويحدد متى تظهر (عند الدخول، أو بعد ثوانٍ، أو عند محاولة المغادرة)، وكم مرة (مرة لكل زائر، أو كل X يوم، أو كل زيارة)،
 * وفي أي الصفحات والأجهزة ومدة العرض بتوقيت الرياض. لا تظهر أبدًا في إتمام الطلب أو الدفع.
 * زر «اشتراك» يحفظ جوال الزائر عميلًا بموافقة التسويق (parties.marketing_opt_in_at) وفي قائمة المشتركين.
 */
class StorePopups
{
    public const MAX = 5;

    public const ACTIONS = ['link' => 'زر برابط', 'subscribe' => 'اشتراك برقم الجوال (رسائل واتساب)', 'coupon' => 'كود خصم يُنسخ',
        'signup' => 'سجّل واحصل على كود الخصم', 'none' => 'زر يغلق النافذة'];

    /** شكل النافذة (TAS-2976): في الوسط، أو شريط من أسفل الشاشة لا يغطي الصفحة، أو صفحة كاملة */
    public const SHAPES = ['center' => 'نافذة في الوسط', 'sheet' => 'شريط في أسفل الشاشة', 'full' => 'صفحة كاملة'];

    /** لمن تظهر: كل الزوار، أو من لم يسجّل دخوله فقط */
    public const AUDIENCES = ['all' => 'كل الزوار', 'guests' => 'الزوار غير المسجلين فقط'];

    /** أحداث الإحصاءات: ظهور، ونقرة على الزر، وتحويل (نسخ الكود أو الاشتراك أو التسجيل) */
    public const EVENTS = ['view', 'click', 'convert'];

    public const TRIGGERS = ['enter' => 'عند الدخول', 'delay' => 'بعد ثوانٍ', 'exit' => 'عند محاولة المغادرة'];

    public const REPEATS = ['once' => 'مرة واحدة لكل زائر', 'days' => 'كل عدد من الأيام', 'visit' => 'في كل زيارة'];

    public const PAGES = ['home' => 'الرئيسية', 'listing' => 'الأقسام والبحث', 'product' => 'صفحة المنتج', 'cart' => 'السلة', 'pages' => 'الصفحات التعريفية', 'other' => 'الصفحات الأخرى'];

    public const DEVICES = ['all' => 'كل الأجهزة', 'mobile' => 'الجوال فقط', 'desktop' => 'سطح المكتب فقط'];

    /** قوالب جاهزة تملأ النموذج في «تصميم المتجر» */
    public const TEMPLATES = ['offer' => 'عرض', 'subscribe' => 'اشتراك واتساب', 'welcome' => 'ترحيب'];

    /** أقصى اشتراكات جديدة من عنوان واحد في الساعة */
    public const MAX_PER_IP_HOUR = 10;

    /** الصفحات التي لا تظهر فيها نافذة أبدًا: إتمام الطلب والدفع والدخول */
    private const NEVER = ['store.checkout', 'store.login', 'store.track', 'store.pay*', 'store.link*', 'store.lfeen*'];

    /** النوافذ المحفوظة بعد تنظيفها */
    public static function all(array $list): array
    {
        $str = fn ($v, int $max) => is_string($v) && trim($v) !== '' ? mb_substr(trim($v), 0, $max) : null;

        return array_values(array_slice(array_filter(array_map(function ($p) use ($str) {
            if (! is_array($p) || ! preg_match('/^[a-z0-9]{8}$/', (string) ($p['id'] ?? ''))) {
                return null;
            }
            $action = isset(self::ACTIONS[$p['action'] ?? '']) ? $p['action'] : 'none';

            return [
                'id' => $p['id'], 'on' => (bool) ($p['on'] ?? true), 'name' => $str($p['name'] ?? null, 60),
                'image' => $str($p['image'] ?? null, 200),
                'title' => $str($p['title'] ?? null, 80), 'title_en' => $str($p['title_en'] ?? null, 80),
                'body' => $str($p['body'] ?? null, 300), 'body_en' => $str($p['body_en'] ?? null, 300),
                'note' => $str($p['note'] ?? null, 120), 'note_en' => $str($p['note_en'] ?? null, 120),
                'action' => $action, 'button' => $str($p['button'] ?? null, 30), 'button_en' => $str($p['button_en'] ?? null, 30),
                'link' => $action === 'link' ? $str($p['link'] ?? null, 300) : null,
                'coupon' => in_array($action, ['coupon', 'signup'], true) ? $str(mb_strtoupper((string) ($p['coupon'] ?? '')), 30) : null,
                'shape' => isset(self::SHAPES[$p['shape'] ?? '']) ? $p['shape'] : 'center',
                'audience' => isset(self::AUDIENCES[$p['audience'] ?? '']) ? $p['audience'] : 'all',
                'trigger' => isset(self::TRIGGERS[$p['trigger'] ?? '']) ? $p['trigger'] : 'delay',
                'delay' => max(1, min(120, (int) ($p['delay'] ?? 5))),
                'repeat' => isset(self::REPEATS[$p['repeat'] ?? '']) ? $p['repeat'] : 'once',
                'days' => max(1, min(90, (int) ($p['days'] ?? 7))),
                'pages' => array_values(array_intersect(array_keys(self::PAGES), (array) ($p['pages'] ?? []))),
                'devices' => isset(self::DEVICES[$p['devices'] ?? '']) ? $p['devices'] : 'all',
                'starts_at' => $str($p['starts_at'] ?? null, 16), 'ends_at' => $str($p['ends_at'] ?? null, 16),
                'reopen' => $str($p['reopen'] ?? null, 40), 'reopen_en' => $str($p['reopen_en'] ?? null, 40),
            ];
        }, $list)), 0, self::MAX));
    }

    /** نوع الصفحة الحالية، أو null حيث لا تظهر النوافذ */
    public static function pageKind(): ?string
    {
        $route = request()->route()?->getName() ?? '';
        if (request()->routeIs(...self::NEVER)) {
            return null;
        }

        return match (true) {
            $route === 'store.show' => 'home',
            in_array($route, ['store.products', 'store.search'], true) => 'listing',
            $route === 'store.product' => 'product',
            $route === 'store.cart' => 'cart',
            $route === 'store.page' => 'pages',
            default => 'other',
        };
    }

    /**
     * النوافذ التي تظهر في هذه الصفحة الآن بالنص المناسب للغة: [{id, ver, image, title, body, note, action, button, link, coupon,
     * trigger, delay, repeat, days, devices, reopen}]. الجهاز والتكرار يُفحصان في المتصفح.
     */
    public static function live(OnlineStore $store, ?string $page = null): array
    {
        $page ??= self::pageKind();
        if ($page === null) {
            return [];
        }
        $en = app()->getLocale() === 'en';
        $pick = fn ($p, $k) => $en && filled($p[$k.'_en'] ?? null) ? $p[$k.'_en'] : $p[$k];
        // «سجّل واحصل على الكود»: الزائر يرى زر الدخول، وبعد دخوله تظهر النافذة مرة أخرى بالكود (نسخة أخرى)، وبلا دخول العملاء: الكود مباشرة
        $loginOn = StoreCustomers::enabled();
        $customer = StoreCustomers::current($store->establishment_id);
        $act = fn ($p) => $p['action'] === 'signup' && ($customer || ! $loginOn) ? 'coupon' : $p['action'];

        return array_values(array_map(fn ($p) => [
            'id' => $p['id'], 'ver' => substr(md5(json_encode([$p['title'], $p['body'], $act($p), $p['coupon'], $p['image']])), 0, 8),
            'shape' => $p['shape'],
            'image' => $p['image'] ? \App\Support\StoreDomain::route('store.banner', [$store->slug, basename($p['image'])]) : null,
            // بالإنجليزية: الزر بلا ترجمة يأخذ النص الافتراضي، والملاحظة بلا ترجمة تُخفى، والعنوان والنص يبقيان بالعربية
            'title' => $pick($p, 'title'), 'body' => $pick($p, 'body'), 'note' => $en ? $p['note_en'] : $p['note'],
            'action' => $act($p), 'button' => ($p['action'] !== $act($p) ? null : ($en ? $p['button_en'] : $p['button'])) ?: self::defaultButton($act($p)), 'link' => $p['link'], 'coupon' => $act($p) === 'signup' ? null : $p['coupon'],
            'trigger' => $p['trigger'], 'delay' => $p['delay'], 'repeat' => $p['repeat'], 'days' => $p['days'], 'devices' => $p['devices'],
            'reopen' => $pick($p, 'reopen'),
        ], array_filter($store->designed()['popups'], fn ($p) => $p['on'] && ($p['title'] || $p['body'] || $p['image']) && ! ($p['audience'] === 'guests' && $customer)
            && (! $p['pages'] || in_array($page, $p['pages'], true)) && OnlineStore::isLive($p))));
    }

    /** حدث من المتجر: يزيد عدّاد اليوم (بتوقيت الرياض) لنافذة موجودة فقط */
    public static function record(OnlineStore $store, string $popup, string $event): void
    {
        if (! in_array($event, self::EVENTS, true) || ! collect($store->designed()['popups'])->contains('id', $popup)) {
            return;
        }
        $key = ['online_store_id' => $store->id, 'popup' => $popup, 'day' => now('Asia/Riyadh')->toDateString()];
        DB::table('store_popup_stats')->insertOrIgnore($key);
        DB::table('store_popup_stats')->where($key)->increment(['view' => 'views', 'click' => 'clicks', 'convert' => 'converts'][$event]);
    }

    /**
     * إحصاءات كل نافذة في آخر $days يومًا: [id => {views, clicks, converts, orders}]، وorders = الطلبات الإلكترونية بكود النافذة
     */
    public static function stats(OnlineStore $store, int $days = 30): array
    {
        $from = now('Asia/Riyadh')->subDays($days - 1)->toDateString();
        $rows = DB::table('store_popup_stats')->where('online_store_id', $store->id)->where('day', '>=', $from)
            ->groupBy('popup')->selectRaw('popup, SUM(views) AS views, SUM(clicks) AS clicks, SUM(converts) AS converts')->get()->keyBy('popup');
        $out = [];
        foreach ($store->designed()['popups'] as $p) {
            $r = $rows[$p['id']] ?? null;
            $out[$p['id']] = ['views' => (int) ($r->views ?? 0), 'clicks' => (int) ($r->clicks ?? 0), 'converts' => (int) ($r->converts ?? 0),
                'orders' => $p['coupon'] ? DB::table('online_orders')->where('online_store_id', $store->id)->where('promo_code', $p['coupon'])->where('created_at', '>=', now()->subDays($days))->count() : null];
        }

        return $out;
    }

    public static function defaultButton(string $action): string
    {
        return match ($action) {
            'subscribe' => __('اشترك'),
            'coupon' => __('انسخ الكود'),
            'link' => __('تسوّق الآن'),
            'signup' => __('سجّل واحصل على الكود'),
            default => __('حسنًا'),
        };
    }

    /**
     * اشتراك الزائر من نافذة: الجوال يُحفظ عميلًا (الموجود بالرقم نفسه أو جديد) بموافقة التسويق، وسطرًا في قائمة المشتركين.
     * الاشتراك المكرر يُحدّث السطر نفسه ويعيد تفعيله إن كان أُلغي.
     *
     * @return array{0: StoreSubscriber, 1: bool} المشترك، وهل كان مشتركًا من قبل
     */
    public static function subscribe(OnlineStore $store, string $popupId, string $rawPhone, ?Party $customer = null, ?string $ip = null): array
    {
        $popup = collect($store->designed()['popups'])->first(fn ($p) => $p['id'] === $popupId && $p['on'] && $p['action'] === 'subscribe');
        if (! $popup) {
            throw ValidationException::withMessages(['popup' => __('هذا الاشتراك لم يعد متاحًا.')]);
        }

        return self::addSubscriber($store, $popup['id'], $popup['name'] ?: $popup['title'], $rawPhone, $customer, $ip);
    }

    /**
     * يضيف مشتركًا من مصدر (نافذة، أو صفحة هبوط TAS-2977) بعنوانه
     *
     * @return array{0: StoreSubscriber, 1: bool}
     */
    public static function addSubscriber(OnlineStore $store, string $source, ?string $sourceTitle, string $rawPhone, ?Party $customer = null, ?string $ip = null): array
    {
        $phone = OnlineOrderService::phone($rawPhone) ?? throw ValidationException::withMessages(['phone' => \App\Support\Countries::invalidMessage()]);

        return DB::transaction(function () use ($store, $source, $sourceTitle, $phone, $customer, $ip) {
            $row = StoreSubscriber::where('online_store_id', $store->id)->where('phone', $phone)->lockForUpdate()->first();
            if (! $row && $ip && StoreSubscriber::where('ip', $ip)->where('created_at', '>=', now()->subHour())->count() >= self::MAX_PER_IP_HOUR) {
                throw ValidationException::withMessages(['phone' => __('طلبات كثيرة — حاول بعد ساعة.')]);
            }
            $already = $row && ! $row->unsubscribed_at;
            $party = $customer && $customer->phone === $phone ? $customer
                : Party::where('establishment_id', $store->establishment_id)->where('is_customer', true)->where('phone', $phone)->orderBy('id')->first();
            $party ??= Party::create([
                'establishment_id' => $store->establishment_id, 'kind' => 'individual', 'is_customer' => true,
                'name' => $phone, 'phone' => $phone, 'notes' => 'مشترك في عروض المتجر الإلكتروني',
            ]);
            $party->marketing_opt_in_at ??= now();
            $party->save();

            $data = ['party_id' => $party->id, 'source' => $source, 'source_title' => \Illuminate\Support\Str::limit((string) $sourceTitle, 120, ''), 'locale' => app()->getLocale() === 'en' ? 'en' : 'ar', 'ip' => $ip, 'unsubscribed_at' => null];
            $row ? $row->update($data) : $row = StoreSubscriber::create($data + ['online_store_id' => $store->id, 'phone' => $phone]);

            return [$row, $already];
        });
    }

    /** إلغاء اشتراك من قائمة المشتركين: يبقى السطر للتاريخ، وتُسحب موافقة التسويق من العميل */
    public static function unsubscribe(StoreSubscriber $row): void
    {
        DB::transaction(function () use ($row) {
            $row->update(['unsubscribed_at' => now()]);
            $row->party && ! StoreSubscriber::where('party_id', $row->party_id)->whereKeyNot($row->id)->whereNull('unsubscribed_at')->exists()
                && $row->party->forceFill(['marketing_opt_in_at' => null])->save();
        });
    }
}
