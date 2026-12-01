<?php

namespace App\Services;

use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\StorePage;
use App\Support\Addons;
use App\Support\StoreIcons;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * صفحات المتجر بالأقسام (TAS-2837): التاجر يبني الصفحة من أقسام جاهزة يرتبها ويلوّنها بلا كود.
 * كل قسم {type, id, style: {bg, color, align, pad}, ...حقوله}، والنصوص لها نسخة _en.
 * التطبيع هنا هو الحارس الوحيد: ما لا يعرفه يسقط، والنصوص تُقص، والألوان hex فقط، والروابط داخلية أو http(s).
 */
class StorePageBlocks
{
    public const MAX_BLOCKS = 30;

    public const MAX_ITEMS = 12;

    /** النوع => [الاسم، الوصف] بترتيب ظهورها في قائمة «إضافة قسم» */
    public const TYPES = [
        'hero' => ['بنر بعنوان وزر', 'عنوان كبير ونص وزر، فوق صورة أو لون'],
        'rich' => ['نص منسّق', 'فقرات وعناوين وقوائم'],
        'image_text' => ['صورة ونص', 'صورة بجانب عنوان ونص وزر'],
        'features' => ['بطاقات مزايا', 'أيقونة وعنوان ووصف لكل ميزة'],
        'steps' => ['خطوات مرقمة', 'كيف يعمل الشيء خطوة بخطوة'],
        'faq' => ['أسئلة شائعة', 'سؤال وجواب يُفتح بالنقر'],
        'products' => ['منتجات', 'منتجات مختارة أو من قسم أو الأكثر مبيعًا'],
        'cta' => ['زر دعوة', 'عنوان قصير وزر بارز'],
        'stats' => ['شريط أرقام', 'أرقام كبيرة بوصفها'],
        'loyalty' => ['برنامج الولاء', 'النقاط والمستويات من إعداد الولاء نفسه'],
    ];

    /** النصوص المترجمة في كل نوع (الحقل وحقله _en)، وحقول العناصر */
    private const TEXTS = [
        'hero' => ['title' => 200, 'text' => 600, 'button' => 40],
        'rich' => ['title' => 200, 'text' => 8000],
        'image_text' => ['title' => 200, 'text' => 2000, 'button' => 40],
        'features' => ['title' => 200, 'text' => 600],
        'steps' => ['title' => 200, 'text' => 600],
        'faq' => ['title' => 200],
        'products' => ['title' => 200, 'button' => 40],
        'cta' => ['title' => 200, 'text' => 600, 'button' => 40],
        'stats' => ['title' => 200],
        'loyalty' => ['title' => 200, 'text' => 600],
    ];

    private const ITEM_TEXTS = [
        'features' => ['title' => 120, 'text' => 400],
        'steps' => ['title' => 120, 'text' => 400],
        'faq' => ['q' => 300, 'a' => 3000],
        'stats' => ['value' => 20, 'label' => 80],
    ];

    public const BGS = ['' => 'بلا خلفية', 'soft' => 'رمادي فاتح', 'dark' => 'داكن', 'brand' => 'لون المتجر', 'accent' => 'اللون الثانوي', 'custom' => 'لون تختاره'];

    public const ALIGNS = ['start' => 'بداية السطر', 'center' => 'الوسط', 'end' => 'نهاية السطر'];

    public const PADS = ['sm' => 'صغير', 'md' => 'متوسط', 'lg' => 'كبير'];

    public const SOURCES = ['best' => 'الأكثر مبيعًا', 'newest' => 'الأحدث', 'category' => 'من قسم', 'picked' => 'أختارها بنفسي'];

    public const TEMPLATES = ['blank' => 'صفحة فارغة', 'loyalty' => 'برنامج الولاء', 'about' => 'من نحن', 'contact' => 'تواصل معنا'];

    public const SHOW_IN = ['menu' => 'القائمة الجانبية', 'footer' => 'التذييل', 'top' => 'الشريط العلوي'];

    /** @return list<array> الأقسام بعد التطبيع */
    public static function normalize(mixed $blocks): array
    {
        $out = [];
        foreach (array_slice(is_array($blocks) ? $blocks : [], 0, self::MAX_BLOCKS) as $b) {
            if (is_array($b) && isset(self::TYPES[$b['type'] ?? '']) && ($n = self::block($b))) {
                $out[] = $n;
            }
        }

        return $out;
    }

    private static function block(array $b): ?array
    {
        $type = $b['type'];
        $s = (array) ($b['style'] ?? []);
        $bg = (string) ($s['bg'] ?? '');
        $bg = isset(self::BGS[$bg]) ? $bg : '';
        $out = [
            'type' => $type,
            'id' => preg_match('/^[a-z0-9]{6,12}$/', (string) ($b['id'] ?? '')) ? $b['id'] : Str::lower(Str::random(8)),
            'style' => [
                'bg' => $bg,
                'bg_color' => $bg === 'custom' ? self::hex($s['bg_color'] ?? null) ?? '#f1f5f9' : null,
                'color' => self::hex($s['color'] ?? null),
                'align' => isset(self::ALIGNS[$s['align'] ?? '']) ? $s['align'] : ($type === 'hero' || $type === 'cta' ? 'center' : 'start'),
                'pad' => isset(self::PADS[$s['pad'] ?? '']) ? $s['pad'] : 'md',
            ],
        ];
        foreach (self::TEXTS[$type] as $k => $max) {
            $out[$k] = self::str($b[$k] ?? null, $max);
            $out[$k.'_en'] = self::str($b[$k.'_en'] ?? null, $max);
        }
        if (isset(self::ITEM_TEXTS[$type])) {
            $items = [];
            foreach (array_slice((array) ($b['items'] ?? []), 0, self::MAX_ITEMS) as $it) {
                $it = (array) $it;
                $row = [];
                foreach (self::ITEM_TEXTS[$type] as $k => $max) {
                    $row[$k] = self::str($it[$k] ?? null, $max);
                    $row[$k.'_en'] = self::str($it[$k.'_en'] ?? null, $max);
                }
                if ($type === 'features') {
                    $row['icon'] = StoreIcons::has($it['icon'] ?? null) ? $it['icon'] : null;
                }
                // عنصر بلا أي نص عربي يسقط
                if (array_filter(array_intersect_key($row, self::ITEM_TEXTS[$type]))) {
                    $items[] = $row;
                }
            }
            $out['items'] = $items;
        }
        if (in_array($type, ['hero', 'image_text', 'cta', 'products'], true)) {
            $out['link'] = self::link($b['link'] ?? null);
        }
        if (in_array($type, ['hero', 'image_text'], true)) {
            $out['image'] = self::image($b['image'] ?? null);
        }
        if ($type === 'hero') {
            $out['height'] = isset(self::PADS[$b['height'] ?? '']) ? $b['height'] : 'md';
        }
        if ($type === 'image_text') {
            $out['side'] = ($b['side'] ?? '') === 'end' ? 'end' : 'start';
        }
        if ($type === 'features') {
            $cols = (int) ($b['cols'] ?? 3);
            $out['cols'] = in_array($cols, [2, 3, 4], true) ? $cols : 3;
        }
        if ($type === 'products') {
            $out['source'] = isset(self::SOURCES[$b['source'] ?? '']) ? $b['source'] : 'best';
            $out['category'] = preg_match('/^[A-Za-z0-9]{6,40}$/', (string) ($b['category'] ?? '')) ? $b['category'] : null;
            $out['products'] = array_values(array_slice(array_filter((array) ($b['products'] ?? []), fn ($v) => is_string($v) && preg_match('/^[A-Za-z0-9]{6,40}$/', $v)), 0, self::MAX_ITEMS));
            $limit = (int) ($b['limit'] ?? 4);
            $out['limit'] = in_array($limit, [4, 8, 12], true) ? $limit : 4;
        }
        if ($type === 'loyalty') {
            $out['tiers'] = (bool) ($b['tiers'] ?? true);
        }

        return $out;
    }

    private static function str(mixed $v, int $max): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : Str::limit($v, $max, '');
    }

    private static function hex(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : null;
    }

    /** رابط داخلي (/…) أو http(s) أو tel/mailto/واتساب؛ غيره يسقط (لا javascript:) */
    public static function link(mixed $v): ?string
    {
        $v = is_string($v) ? trim($v) : '';
        if ($v === '' || strlen($v) > 500) {
            return null;
        }

        return preg_match('~^(https?://[^\s]+|/(?!/)[^\s]*|#[\w-]*|tel:\+?[0-9 ]{3,20}|mailto:[^\s@]+@[^\s@]+)$~i', $v) ? $v : null;
    }

    /** صورة رفعها التاجر في مجلد صفحات المتجر فقط */
    private static function image(mixed $v): ?string
    {
        return is_string($v) && preg_match('~^store-pages/\d+/[a-z0-9]{16}\.webp$~', $v) ? $v : null;
    }

    /** النص بلغة الزائر: الإنجليزي إن وُجد في /en، وإلا العربي */
    public static function t(array $b, string $key): ?string
    {
        return app()->isLocale('en') && filled($b[$key.'_en'] ?? null) ? $b[$key.'_en'] : ($b[$key] ?? null);
    }

    /** نص منسّق آمن: Markdown بلا HTML ولا روابط خطرة، وكل سطر جديد يبقى سطرًا */
    public static function rich(?string $text): string
    {
        return $text ? Str::markdown($text, ['html_input' => 'strip', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]) : '';
    }

    public static function imageUrl(OnlineStore $store, ?string $path): ?string
    {
        return $path ? \App\Support\StoreDomain::route('store.page-image', [$store->slug, basename($path)]) : null;
    }

    /** صور الصفحات المحفوظة لكل متاجر المنشأة: لحذف ما لم يعد مستخدمًا */
    public static function usedImages(int $establishmentId): array
    {
        return StorePage::whereIn('online_store_id', OnlineStore::where('establishment_id', $establishmentId)->select('id'))->whereNotNull('blocks')->pluck('blocks')
            ->flatMap(fn ($blocks) => collect((array) $blocks)->pluck('image')->filter())->unique()->values()->all();
    }

    /** يحذف صور المجلد غير المستخدمة الأقدم من يوم (ما رُفع للتو قد يكون في مسودة لم تُحفظ بعد) */
    public static function pruneImages(int $establishmentId): void
    {
        $used = array_flip(self::usedImages($establishmentId));
        $disk = Storage::disk('local');
        foreach ($disk->files('store-pages/'.$establishmentId) as $file) {
            if (! isset($used[$file]) && $disk->lastModified($file) < now()->subDay()->timestamp) {
                $disk->delete($file);
            }
        }
    }

    /** بيانات قسم الولاء من إعداد الولاء الحالي، أو null حين يكون البرنامج موقوفًا */
    public static function loyalty(OnlineStore $store): ?array
    {
        $est = $store->establishment;
        if (! Loyalty::enabled($est)) {
            return null;
        }
        $s = Loyalty::settings($est);

        return [
            'earn_rate' => $s['earn_rate'], 'point_value' => $s['point_value'], 'min_redeem' => $s['min_redeem'],
            'max_redeem_pct' => $s['max_redeem_pct'], 'expiry_months' => $s['expiry_months'], 'birthday_points' => $s['birthday_points'],
            // قيمة الريال الواحد من المشتريات بعد تحويلها نقاطًا (نسبة الاسترجاع)
            'back_pct' => round($s['earn_rate'] * $s['point_value'] * 100, 2),
            'tiers' => Loyalty::tiers($est),
        ];
    }

    /** خيارات المحرر: الأقسام وقيم الحقول وأيقونات المزايا ووجهات الروابط */
    public static function editorOptions(OnlineStore $store): array
    {
        $tr = fn (array $a) => array_map(fn ($v) => is_array($v) ? array_map('__', $v) : __($v), $a);
        $route = fn ($name, $params = []) => \App\Support\StoreDomain::route('store.'.$name, [$store->slug, ...$params]);
        $base = rtrim($route('show'), '/');
        $path = fn (string $url) => '/'.ltrim(Str::after($url, $base), '/');
        $links = [['/', __('الرئيسية')], [$path($route('products')), __('كل المنتجات')]];
        foreach ($store->pages()->where('is_active', true)->orderBy('sort')->get() as $p) {
            $links[] = [$path($p->url($store)), $p->title];
        }
        $cats = Category::where('establishment_id', $store->establishment_id)->orderBy('name')->limit(300)->get(['public_id', 'name']);
        foreach ($cats as $c) {
            $links[] = [$path($route('products')).'?cat='.$c->public_id, $c->name];
        }

        return [
            'types' => $tr(self::TYPES), 'bgs' => $tr(self::BGS), 'aligns' => $tr(self::ALIGNS), 'pads' => $tr(self::PADS), 'sources' => $tr(self::SOURCES),
            'icons' => collect(StoreIcons::ALL)->map(fn ($i, $k) => ['key' => $k, 'label' => __($i[1]), 'svg' => $i[2]])->values()->all(),
            'cats' => $cats->map(fn ($c) => ['id' => $c->public_id, 'name' => $c->name])->all(),
            'products' => OnlineOrderService::catalogQuery($store)->whereNull('parent_id')->orderBy('name')->limit(500)->get(['public_id', 'name'])->map(fn ($p) => ['id' => $p->public_id, 'name' => $p->name])->all(),
            'links' => $links, 'base' => $base,
            'loyalty' => (bool) self::loyalty($store), 'loyaltyAddon' => Addons::on($store->establishment, 'loyalty'),
        ];
    }

    /** أقسام القالب الجاهز بنصوص عربية وإنجليزية، وبيانات المتجر (التواصل، والولاء) حيث تلزم */
    public static function template(string $key, OnlineStore $store): array
    {
        $id = fn () => Str::lower(Str::random(8));
        $c = $store->designed()['footer']['contact'] ?? [];
        $wa = OnlineStore::waLink($c['whatsapp'] ?? null);
        $shop = ['link' => '/', 'button' => 'تسوّق الآن', 'button_en' => 'Shop now'];
        $blocks = match ($key) {
            'loyalty' => [
                ['type' => 'hero', 'title' => 'برنامج الولاء', 'title_en' => 'Loyalty program', 'text' => 'كل ريال تنفقه يعود عليك نقاطًا تستبدلها بخصومات في مشترياتك القادمة.', 'text_en' => 'Every riyal you spend earns points you can redeem on your next orders.', 'style' => ['bg' => 'brand', 'pad' => 'lg']] + $shop,
                ['type' => 'steps', 'title' => 'كيف يعمل؟', 'title_en' => 'How it works', 'items' => [
                    ['title' => 'سجّل حسابك', 'title_en' => 'Sign up', 'text' => 'سجّل برقم جوالك عند أول طلب.', 'text_en' => 'Sign in with your mobile number on your first order.'],
                    ['title' => 'تسوّق واكسب', 'title_en' => 'Shop and earn', 'text' => 'تُضاف النقاط إلى رصيدك مع كل طلب.', 'text_en' => 'Points are added to your balance with every order.'],
                    ['title' => 'استبدل نقاطك', 'title_en' => 'Redeem', 'text' => 'استخدم رصيدك خصمًا عند الدفع.', 'text_en' => 'Use your balance as a discount at checkout.'],
                ]],
                ['type' => 'loyalty', 'title' => 'النقاط والمستويات', 'title_en' => 'Points and tiers', 'tiers' => true, 'style' => ['bg' => 'soft']],
                ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
                    ['q' => 'هل تنتهي النقاط؟', 'q_en' => 'Do points expire?', 'a' => 'تنتهي النقاط بعد المدة المذكورة أعلاه من تاريخ كسبها.', 'a_en' => 'Points expire after the period shown above from the date they were earned.'],
                    ['q' => 'هل أكسب نقاطًا على الطلبات المرتجعة؟', 'q_en' => 'Do returned orders earn points?', 'a' => 'لا، تُلغى نقاط الجزء المرتجع من الطلب.', 'a_en' => 'No, points for the returned part of an order are cancelled.'],
                ]],
                ['type' => 'cta', 'title' => 'ابدأ بجمع نقاطك اليوم', 'title_en' => 'Start earning today', 'style' => ['bg' => 'accent']] + $shop,
            ],
            'about' => [
                ['type' => 'hero', 'title' => 'من نحن', 'title_en' => 'About us', 'text' => $store->tagline ?: 'قصتنا، وما نقدمه لعملائنا.', 'text_en' => 'Our story and what we offer our customers.', 'style' => ['bg' => 'soft', 'pad' => 'lg']],
                ['type' => 'image_text', 'title' => 'قصتنا', 'title_en' => 'Our story', 'text' => 'اكتب هنا كيف بدأ متجرك، وما الذي يميز منتجاتك.', 'text_en' => 'Tell your customers how your store started and what makes your products special.'],
                ['type' => 'stats', 'items' => [
                    ['value' => '+1000', 'label' => 'عميل سعيد', 'label_en' => 'Happy customers'],
                    ['value' => '+200', 'label' => 'منتج', 'label_en' => 'Products'],
                    ['value' => '24/7', 'label' => 'دعم', 'label_en' => 'Support'],
                ], 'style' => ['bg' => 'dark', 'align' => 'center']],
                ['type' => 'features', 'title' => 'لماذا نحن؟', 'title_en' => 'Why us?', 'cols' => 3, 'items' => [
                    ['icon' => 'star', 'title' => 'جودة مضمونة', 'title_en' => 'Guaranteed quality', 'text' => 'نختار منتجاتنا بعناية.', 'text_en' => 'We choose our products carefully.'],
                    ['icon' => 'truck', 'title' => 'توصيل سريع', 'title_en' => 'Fast delivery', 'text' => 'يصلك طلبك في أسرع وقت.', 'text_en' => 'Your order arrives quickly.'],
                    ['icon' => 'heart', 'title' => 'خدمة تهتم بك', 'title_en' => 'Caring service', 'text' => 'فريقنا جاهز لمساعدتك.', 'text_en' => 'Our team is ready to help.'],
                ]],
                ['type' => 'products', 'title' => 'الأكثر مبيعًا', 'title_en' => 'Best sellers', 'source' => 'best', 'limit' => 4],
                ['type' => 'cta', 'title' => 'اكتشف منتجاتنا', 'title_en' => 'Discover our products', 'style' => ['bg' => 'brand']] + $shop,
            ],
            'contact' => [
                ['type' => 'hero', 'title' => 'تواصل معنا', 'title_en' => 'Contact us', 'text' => 'يسعدنا سماعك، واختر الطريقة الأنسب لك.', 'text_en' => 'We are happy to hear from you — pick the way that suits you.', 'style' => ['bg' => 'soft']],
                ['type' => 'features', 'cols' => 3, 'items' => array_values(array_filter([
                    $wa ? ['icon' => 'chat', 'title' => 'واتساب', 'title_en' => 'WhatsApp', 'text' => $c['whatsapp'], 'text_en' => $c['whatsapp']] : null,
                    filled($c['phone'] ?? null) ? ['icon' => 'phone', 'title' => 'الهاتف', 'title_en' => 'Phone', 'text' => $c['phone'], 'text_en' => $c['phone']] : null,
                    filled($c['email'] ?? null) ? ['icon' => 'mail', 'title' => 'البريد الإلكتروني', 'title_en' => 'Email', 'text' => $c['email'], 'text_en' => $c['email']] : null,
                    ['icon' => 'clock', 'title' => 'أوقات العمل', 'title_en' => 'Working hours', 'text' => 'من الأحد إلى الخميس، 9 صباحًا إلى 10 مساءً', 'text_en' => 'Sunday to Thursday, 9 am to 10 pm'],
                ]))],
                ['type' => 'faq', 'title' => 'أسئلة شائعة', 'title_en' => 'FAQ', 'items' => [
                    ['q' => 'كم يستغرق التوصيل؟', 'q_en' => 'How long does delivery take?', 'a' => 'من يوم إلى ثلاثة أيام عمل حسب مدينتك.', 'a_en' => 'One to three working days depending on your city.'],
                    ['q' => 'كيف أتابع طلبي؟', 'q_en' => 'How do I track my order?', 'a' => 'يصلك رابط المتابعة برسالة بعد تأكيد الطلب.', 'a_en' => 'You receive a tracking link by message once the order is confirmed.'],
                ]],
                $wa ? ['type' => 'cta', 'title' => 'نرد عليك خلال دقائق', 'title_en' => 'We reply within minutes', 'button' => 'راسلنا على واتساب', 'button_en' => 'Message us on WhatsApp', 'link' => $wa, 'style' => ['bg' => 'brand']] : null,
            ],
            default => [['type' => 'rich', 'title' => null, 'text' => null]],
        };

        return self::normalize(array_values(array_filter($blocks)));
    }
}
