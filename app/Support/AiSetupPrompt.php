<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Platform\Onboarding;

/**
 * برومبت الإعداد بالذكاء الاصطناعي (TAS-3049): نص جاهز يلصقه التاجر في Claude أو ChatGPT بعد ربط الموصل.
 * يُبنى من بيانات المنشأة الفعلية (الاسم، ونشاط كل فرع، والإضافات، وما ينقص الإعداد)،
 * وخطواته وأسماء أدواته حسب النشاط: مطعم، أغذية، خياطة، تأجير، ورد وهدايا، معرض سيارات، تجزئة.
 */
class AiSetupPrompt
{
    /** الإضافات التي تغيّر خطوات الإعداد (تُذكر في البرومبت إن كانت مفعّلة) */
    public const SETUP_ADDONS = ['online_store', 'restaurant', 'digital_menu', 'loyalty', 'promotions', 'gift_cards', 'deposits', 'gifting', 'rental', 'vehicles', 'workshop'];

    public const PROFILES = ['restaurant', 'grocery', 'tailoring', 'rental', 'gifting', 'vehicles', 'retail'];

    private string $lang;

    public function __construct(private Establishment $est) {}

    public static function for(Establishment $est): self
    {
        return new self($est);
    }

    /** النص بالعربية والإنجليزية */
    public function both(): array
    {
        return ['ar' => $this->build('ar'), 'en' => $this->build('en')];
    }

    /** نوع الإعداد: من أنشطة المنشأة الفعّالة والإضافات (الأدق أولًا) */
    public function profile(): string
    {
        $kinds = $this->kinds();
        $sectors = array_map(fn ($k) => ActivityCatalog::sectorOf($k), $kinds);
        return match (true) {
            Activity::where(['establishment_id' => $this->est->id, 'is_active' => true, 'mode' => 'restaurant'])->exists() => 'restaurant',
            in_array('tailoring', $kinds, true) => 'tailoring',
            in_array('rental', $sectors, true) => 'rental',
            in_array('car_dealer', $kinds, true) => 'vehicles',
            in_array('flowers', $kinds, true) || in_array('gifts', $sectors, true) => 'gifting',
            in_array('food', $sectors, true) || array_intersect($kinds, ProductSections::FOOD_KINDS) !== [] => 'grocery',
            default => 'retail',
        };
    }

    public function build(string $lang): string
    {
        $this->lang = $lang === 'en' ? 'en' : 'ar';
        $profile = $this->profile();
        $out = [$this->t(
            'أنت مساعدي في إعداد منشأتي «:name» على نظام الكاشير، ومتصل بأدواته عبر الموصل. نفّذ الخطوات أدناه بالترتيب، وابدأ كل خطوة بقراءة الوضع الحالي بأداة القراءة، واعرض عليّ ما ستفعله وانتظر موافقتي قبل الحفظ، وجرّب التعديلات الكبيرة بـ dry_run أولًا.',
            'You are my assistant for setting up my business “:name” on the cashier system, connected to its tools through the connector. Follow the steps below in order, start each step by reading the current state with the read tool, show me what you will do and wait for my approval before saving, and try big changes with dry_run first.',
            ['name' => $this->name()],
        ), '', '## '.$this->t('بيانات منشأتي', 'My business'), ...$this->facts(), '', '## '.$this->t('الخطوات', 'Steps')];

        foreach ($this->steps($profile) as $i => $step) {
            $out[] = ($i + 1).'. '.$step;
        }

        $out = [...$out, '', '## '.$this->t('قواعد العمل', 'Rules'),
            '- '.$this->t('اكتب النصوص بعربية فصحى واضحة، وضع ترجمتها الإنجليزية في حقول _en.', 'Write texts in clear Modern Standard Arabic with the English translation in the _en fields.'),
            '- '.$this->t('الأسعار بالريال السعودي وواقعية لسوقنا، واسألني عن السعر حين لا تعرفه.', 'Prices are in Saudi riyals and realistic for our market; ask me when you do not know a price.'),
            '- '.$this->t('لا تخترع صورًا: اطلب مني صور المنتجات وارفعها بـ `upload_product_images`، أو اترك الصنف بلا صورة.', 'Do not invent photos: ask me for product photos and upload them with `upload_product_images`, or leave the item without a photo.'),
            '- '.$this->t('بعض التعديلات تنتظر موافقتي قبل ظهورها للعملاء، وتجدها في `list_changes`. والقيم «[محجوب]» بيانات أقفلتها فلا تطلبها.', 'Some changes wait for my approval before customers see them; find them with `list_changes`. Values shown as “[locked]” are data I locked, so do not ask for them.'),
            '- '.$this->t('إن لم تجد أداة فأخبرني بالقسم الذي أفتحه لك من «الإعدادات ← المساعدات الذكية».', 'If a tool is missing, tell me which section to enable in “Settings → AI assistants”.'),
            '- '.$this->t('في النهاية لخّص ما أنجزت، وما ينتظر موافقتي، وما بقي عليّ.', 'At the end, summarise what you did, what waits for my approval and what is left for me.'),
        ];

        $brief = trim((string) ($this->est->settings['onboarding']['brief'] ?? ''));
        if ($brief !== '') {
            $out = [...$out, '', '## '.$this->t('من وصفي لنشاطي عند التسجيل', 'From my business description at signup'), $brief];
        }

        return implode("\n", $out);
    }

    /** الحقائق من البيانات: الفروع ونشاطها، والإضافات، والأعداد، وما ينقص الإعداد */
    private function facts(): array
    {
        $est = $this->est;
        $sep = $this->t('، ', ', ');
        $branches = Branch::with('activity')->where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get()
            ->map(fn (Branch $b) => $b->name.' — '.collect([$b->activity ? $this->kind($b->activity) : null, $this->tr(Branch::SITE_TYPES[$b->site_type ?? 'store'] ?? '')])->filter()->join(' · '))
            ->all();
        $acts = Activity::where(['establishment_id' => $est->id, 'is_active' => true])->get()->map(fn ($a) => $this->kind($a))->unique()->join($sep);
        $addons = collect(self::SETUP_ADDONS)->filter(fn ($k) => Addons::on($est, $k))->map(fn ($k) => $this->tr(Addons::name($k)))->join($sep);
        $products = Product::where('establishment_id', $est->id)->whereNull('parent_id');
        $count = (clone $products)->count();
        $noImage = (clone $products)->whereNull('image_path')->count();
        $cats = Category::where('establishment_id', $est->id)->count();
        $stores = OnlineStore::where('establishment_id', $est->id)->get(['name', 'is_active']);
        $missing = collect(Onboarding::for($est)->steps())->reject(fn ($s) => $s['done'])->map(fn ($s) => $this->tr($s['title']))->join($sep);

        return array_values(array_filter([
            '- '.$this->t('النشاط: :acts', 'Activity: :acts', ['acts' => $acts ?: '—']),
            '- '.$this->t('الفروع: :list', 'Branches: :list', ['list' => $branches ? implode($sep, $branches) : '—']),
            '- '.$this->t('الإضافات المفعّلة: :list', 'Enabled add-ons: :list', ['list' => $addons ?: '—']),
            '- '.$this->t('الآن: التصنيفات :cats، والأصناف :count (بلا صورة: :img).', 'Now: categories :cats, items :count (without a photo: :img).', ['cats' => $cats, 'count' => $count, 'img' => $noImage]),
            $stores->isNotEmpty() ? '- '.$this->t('المتجر الإلكتروني: :list', 'Online store: :list', ['list' => $stores->map(fn ($s) => $s->name.' ('.($s->is_active ? $this->t('مفتوح', 'open') : $this->t('مغلق', 'closed')).')')->join($sep)]) : null,
            $missing !== '' ? '- '.$this->t('لم يكتمل من الإعداد: :list', 'Setup not finished yet: :list', ['list' => $missing]) : null,
        ]));
    }

    /** خطوات كل نوع بأسماء الأدوات */
    private function steps(string $profile): array
    {
        $on = fn ($a) => Addons::on($this->est, $a);
        $starters = collect($this->kinds())->flatMap(fn ($k) => Activity::starterCategories($k))->unique()->take(6)->map(fn ($c) => $this->tr($c))->join($this->t('، ', ', '));
        $cats = $starters !== '' ? $this->t(' (مثل: :list)', ' (such as: :list)', ['list' => $starters]) : '';

        $steps = [
            $this->t('راجع بيانات المنشأة والفروع بـ `get_business_settings` و`list_branches`، وأكمل الاسم الإنجليزي والعنوان الوطني ورقم الفرع بـ `update_business_settings` و`update_branch`.',
                'Review the business and branches with `get_business_settings` and `list_branches`, and complete the English name, national address and branch phone with `update_business_settings` and `update_branch`.'),
            $this->t('الهوية: اقترح لونين من شعاري واضبطهما بـ `set_brand_colors`.', 'Identity: suggest two colours from my logo and set them with `set_brand_colors`.'),
            $this->t('التصنيفات: اقرأها بـ `list_categories`، ثم أنشئ الناقص بـ `save_category`:cats مع أيقونة مناسبة من `list_category_icons`.', 'Categories: read them with `list_categories`, then create the missing ones with `save_category`:cats with a fitting icon from `list_category_icons`.', ['cats' => $cats]),
        ];

        $steps = [...$steps, ...match ($profile) {
            'restaurant' => [
                $this->t('الأصناف: أضف كل صنف بـ `save_product` بالاسم العربي والإنجليزي والسعر ووصف شهي قصير والسعرات، والأحجام متغيرات لكل منها وصف قصير (variant_desc)، ثم صوره بـ `upload_product_images`.',
                    'Items: add each item with `save_product` with Arabic and English names, price, a short appetising description and calories; sizes as variants each with a short description (variant_desc); then photos with `upload_product_images`.'),
                $this->t('تصميم المنيو: اقرأه بـ `get_menu_design`، ثم اختر قالبًا يناسب نشاطي وعدّله بـ `update_menu_design` (طريقة عرض الأقسام، والبحث، وأيقونات التواصل، والشعار).',
                    'Menu design: read it with `get_menu_design`, then pick a template that suits my business and adjust it with `update_menu_design` (how sections show, search, contact icons, logo).'),
                $this->t('منيو الفروع: رتّب الأقسام وأخفِ غير المتاح واضبط ساعات العمل بـ `get_branch_menu` و`update_branch_menu`.', 'Branch menus: order the sections, hide what is unavailable and set opening hours with `get_branch_menu` and `update_branch_menu`.'),
                $this->t('رابط المنيو: اقرأه بـ `get_menu_link`، واقترح امتدادًا قصيرًا من اسمي بالإنجليزية واحفظه بـ `update_menu_link`.', 'Menu link: read it with `get_menu_link`, suggest a short slug from my English name and save it with `update_menu_link`.'),
                $this->t('طرق الطلب (محلي، استلام، توصيل، مجدول) أضبطها أنا من «الإعدادات ← المنيو الإلكتروني»: اقترح عليّ المناسب منها ومدة التحضير.', 'Order methods (dine-in, pickup, delivery, scheduled) are set by me in “Settings → Online menu”: suggest which suit me and the preparation time.'),
            ],
            'grocery' => [
                $this->t('الأصناف: ابحث أولًا في مكتبة المنتجات بـ `library_search` وأضف الموجود بـ `library_add`، والباقي بـ `save_product` مع الحجم الصافي ووحدته وعدد الحبات وخطوة الكمية ومسببات الحساسية والقيمة الغذائية.',
                    'Items: search the product library first with `library_search` and add matches with `library_add`; add the rest with `save_product` with net size and unit, pieces per pack, quantity step, allergens and nutrition.'),
                $this->t('الأسعار: راجعها دفعة واحدة بـ `update_prices`.', 'Prices: review them in one batch with `update_prices`.'),
                ...($on('digital_menu') ? [
                    $this->t('منيو المحل: صممه بـ `get_menu_design` و`update_menu_design`، ورتّب أقسامه بـ `update_branch_menu`، واضبط رابطه بـ `get_menu_link` و`update_menu_link`.', 'Shop menu: design it with `get_menu_design` and `update_menu_design`, order its sections with `update_branch_menu`, and set its link with `get_menu_link` and `update_menu_link`.'),
                ] : []),
            ],
            'tailoring' => [
                $this->t('الخدمات والأقمشة: أضف التفصيل والتعديل والأقمشة بـ `save_product` بأسعارها، والتفصيلات (الياقة، الأكمام، الجيوب) خيارات.', 'Services and fabrics: add tailoring, alterations and fabrics with `save_product` with prices, and the style details (collar, sleeves, pockets) as options.'),
                $this->t('نموذج الطلب: اقرأه بـ `get_order_form`، وأضف حقول المقاسات والملاحظات بـ `save_order_field`، والخدمات المسعّرة كالتطريز والاستعجال بـ `save_order_addon`، ومدة التنفيذ والتعديلات المجانية والتسليم بـ `update_order_settings`.',
                    'Order form: read it with `get_order_form`, add measurement and note fields with `save_order_field`, priced extras such as embroidery and express with `save_order_addon`, and lead time, free revisions and delivery with `update_order_settings`.'),
            ],
            'rental' => [
                $this->t('المعدات: أضف كل قطعة بـ `save_product` بوصفها ومواصفاتها وصورها، واذكر لي سعر الساعة واليوم والأسبوع والشهر والتأمين لأضبطها من «التأجير».', 'Equipment: add each piece with `save_product` with description, specs and photos, and list the hourly, daily, weekly and monthly prices and the deposit so I set them in “Rentals”.'),
            ],
            'gifting' => [
                $this->t('الباقات والتنسيقات: أضفها بـ `save_product` بخيارات مصورة (اللون، الحجم) وإضافات كالشوكولاتة والبطاقة.', 'Bouquets and arrangements: add them with `save_product` with pictured options (colour, size) and extras such as chocolate and a card.'),
                ...($on('gifting') ? [$this->t('الهدايا والمناسبات: اقرأ الإعداد بـ `get_gifting_settings`، واضبط المناسبات ونوافذ التسليم بـ `update_gifting_settings`.', 'Gifts and occasions: read the setup with `get_gifting_settings`, then set occasions and delivery windows with `update_gifting_settings`.')] : []),
            ],
            'vehicles' => [
                $this->t('قالب السيارات: اقرأه بـ `get_vehicle_template` ورتّب مجموعات المواصفات والمزايا بـ `update_vehicle_template`.', 'Vehicle template: read it with `get_vehicle_template` and arrange spec groups and features with `update_vehicle_template`.'),
                $this->t('السيارات: أنشئ كل سيارة بـ `save_product` ثم مواصفاتها وحالتها بـ `save_vehicle`، وراجع الأسعار بـ `get_vehicle_price_sheet`.', 'Vehicles: create each car with `save_product`, then its specs and condition with `save_vehicle`, and review prices with `get_vehicle_price_sheet`.'),
            ],
            default => [
                $this->t('الأصناف: ابحث في مكتبة المنتجات بـ `library_search` وأضف الموجود بـ `library_add`، والباقي بـ `save_product` بالاسم والسعر والوصف والمواصفات والمتغيرات (اللون، المقاس).', 'Items: search the product library with `library_search` and add matches with `library_add`; add the rest with `save_product` with name, price, description, specs and variants (colour, size).'),
            ],
        }];

        if ($on('online_store') && $profile !== 'restaurant') {
            $steps[] = $this->t('المتجر الإلكتروني: اقرأ الإعداد بـ `list_stores` و`get_store_settings` (وأنشئه بـ `create_store` إن لم يوجد)، وصمّم الرئيسية بـ `get_store_design` و`update_store_design`، وأبرز الأكثر طلبًا بـ `set_featured_products`، وأضف صفحة «من نحن» بـ `save_page`، ومناطق التوصيل بـ `save_shipping_zone`، ثم راجع الدفع بـ `get_payment_settings`.',
                'Online store: read the setup with `list_stores` and `get_store_settings` (create it with `create_store` if missing), design the home page with `get_store_design` and `update_store_design`, feature best sellers with `set_featured_products`, add an About page with `save_page` and delivery zones with `save_shipping_zone`, then review payments with `get_payment_settings`.');
        }
        if ($on('promotions')) {
            $steps[] = $this->t('العروض: اقترح عرضًا افتتاحيًا واحفظه بـ `save_promotion`.', 'Promotions: suggest an opening offer and save it with `save_promotion`.');
        }
        if ($on('loyalty')) {
            $steps[] = $this->t('الولاء: اضبط النقاط وقيمتها بـ `get_loyalty_settings` و`update_loyalty_settings`، وصمّم بطاقة العميل بـ `update_loyalty_card_design`.', 'Loyalty: set points and their value with `get_loyalty_settings` and `update_loyalty_settings`, and design the customer card with `update_loyalty_card_design`.');
        }

        return $steps;
    }

    /** @return list<string> أنواع الأنشطة الفعّالة (أو نوع المنشأة للقديمة) */
    private function kinds(): array
    {
        $kinds = Activity::where(['establishment_id' => $this->est->id, 'is_active' => true])->pluck('kind')->filter()->values()->all();

        return $kinds ?: array_filter([$this->est->business_kind]);
    }

    private function kind(Activity $a): string
    {
        return $this->tr(Activity::kindLabel($a->kind) ?: Activity::kindLabel(Activity::defaultKind($a->mode)));
    }

    private function name(): string
    {
        return $this->lang === 'en' && filled($this->est->name_en ?? null) ? $this->est->name_en : $this->est->name;
    }

    private function t(string $ar, string $en, array $replace = []): string
    {
        return strtr($this->lang === 'en' ? $en : $ar, collect($replace)->mapWithKeys(fn ($v, $k) => [':'.$k => (string) $v])->all());
    }

    /** نص من الواجهة بلغة البرومبت (المفتاح العربي في lang/en.json) */
    private function tr(string $s): string
    {
        return $s === '' ? '' : __($s, [], $this->lang);
    }
}
