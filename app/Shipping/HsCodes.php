<?php

namespace App\Shipping;

/**
 * رموز التنسيق الجمركي الشائعة في التجارة الإلكترونية السعودية (TAS-3759): أول ستة أرقام من النظام المنسق (HS 2022)،
 * بوصف عربي وإنجليزي، للبحث في منتقي الرمز. والتاجر يكتب أي رمز صحيح من 6 إلى 12 رقمًا وإن لم يكن هنا.
 */
final class HsCodes
{
    /** الرمز => [الوصف، الوصف بالإنجليزية] */
    public const ALL = [
        // العطور ومستحضرات التجميل والعناية
        '330300' => ['عطور ومياه تجميل', 'Perfumes and toilet waters'],
        '330129' => ['زيوت عطرية أساسية', 'Essential oils'],
        '330190' => ['دهن العود والخلاصات العطرية', 'Oud oil, resinoids and aromatic extracts'],
        '330741' => ['بخور ومعمول ومعطرات تُحرق', 'Incense (bakhoor) and preparations that perfume by burning'],
        '330749' => ['معطرات الجو والغرف', 'Room perfumes and air fresheners'],
        '121190' => ['عود طبيعي (أعواد البخور) ونباتات عطرية', 'Natural oud wood chips and aromatic plants'],
        '330410' => ['مستحضرات تجميل الشفاه', 'Lip make-up preparations'],
        '330420' => ['مستحضرات تجميل العيون', 'Eye make-up preparations'],
        '330430' => ['مستحضرات العناية بالأظافر', 'Manicure and pedicure preparations'],
        '330491' => ['بودرة التجميل', 'Make-up powders'],
        '330499' => ['كريمات ومستحضرات العناية بالبشرة', 'Skin care creams and beauty preparations'],
        '330510' => ['شامبو', 'Shampoos'],
        '330520' => ['مستحضرات تمويج الشعر أو فرده', 'Hair waving or straightening preparations'],
        '330530' => ['مثبتات الشعر', 'Hair lacquers and sprays'],
        '330590' => ['زيوت وكريمات ومستحضرات الشعر', 'Hair oils, creams and other hair preparations'],
        '330610' => ['معاجين الأسنان', 'Toothpaste'],
        '330690' => ['غسول الفم ومستحضرات العناية بالفم', 'Mouthwash and oral hygiene preparations'],
        '330710' => ['مستحضرات الحلاقة', 'Shaving preparations'],
        '330720' => ['مزيلات العرق', 'Deodorants and antiperspirants'],
        '330730' => ['أملاح ومستحضرات الاستحمام', 'Bath salts and bath preparations'],
        '330790' => ['مستحضرات عطرية وتجميلية أخرى', 'Other perfumery and cosmetic preparations'],
        '340111' => ['صابون التجميل (قطع)', 'Toilet soap bars'],
        '340130' => ['صابون سائل لغسل البشرة', 'Liquid soap for washing the skin'],
        '340250' => ['منظفات معبأة للبيع بالتجزئة', 'Washing and cleaning preparations for retail sale'],
        '340600' => ['شموع', 'Candles'],
        '670420' => ['شعر مستعار من شعر طبيعي', 'Wigs of human hair'],
        '960321' => ['فرش أسنان', 'Toothbrushes'],
        '960329' => ['فرش الشعر والحلاقة', 'Hair and shaving brushes'],
        '961511' => ['أمشاط وتوابعها من البلاستيك', 'Combs and hair slides of plastics'],
        '961900' => ['حفاضات وفوط صحية', 'Diapers and sanitary pads'],
        // الزيوت
        '150920' => ['زيت زيتون بكر ممتاز', 'Extra virgin olive oil'],
        '150990' => ['زيت زيتون آخر', 'Other olive oil'],
        '151219' => ['زيت دوار الشمس', 'Sunflower oil'],
        '151319' => ['زيت جوز الهند', 'Coconut oil'],
        '151550' => ['زيت السمسم', 'Sesame oil'],
        '151590' => ['زيوت نباتية أخرى (الأرغان، الجوجوبا)', 'Other vegetable oils (argan, jojoba)'],
        '151790' => ['زيوت طعام مخلوطة', 'Edible oil mixtures'],
        // القهوة والشاي والبهارات
        '090111' => ['بن (قهوة) غير محمص', 'Green coffee, not roasted'],
        '090121' => ['بن (قهوة) محمص', 'Roasted coffee'],
        '090122' => ['بن (قهوة) محمص منزوع الكافيين', 'Roasted decaffeinated coffee'],
        '090190' => ['قشر البن', 'Coffee husks and skins'],
        '210111' => ['قهوة سريعة التحضير وخلاصات القهوة', 'Instant coffee and coffee extracts'],
        '210112' => ['مستحضرات أساسها القهوة (كبسولات وخلطات)', 'Coffee-based preparations (capsules, mixes)'],
        '090210' => ['شاي أخضر', 'Green tea'],
        '090230' => ['شاي أسود', 'Black tea'],
        '090411' => ['فلفل أسود حب', 'Black pepper, whole'],
        '090412' => ['فلفل أسود مطحون', 'Black pepper, ground'],
        '090421' => ['فلفل أحمر مجفف', 'Dried chilli peppers'],
        '090422' => ['فلفل أحمر مطحون (بابريكا)', 'Ground chilli and paprika'],
        '090611' => ['قرفة', 'Cinnamon'],
        '090620' => ['قرفة مطحونة', 'Ground cinnamon'],
        '090710' => ['قرنفل', 'Cloves'],
        '090831' => ['هيل', 'Cardamom, whole'],
        '090832' => ['هيل مطحون', 'Cardamom, ground'],
        '090921' => ['بذور الكزبرة', 'Coriander seeds'],
        '090931' => ['كمون', 'Cumin seeds'],
        '091011' => ['زنجبيل', 'Ginger'],
        '091020' => ['زعفران', 'Saffron'],
        '091030' => ['كركم', 'Turmeric'],
        '091091' => ['خلطات بهارات', 'Spice mixtures'],
        '091099' => ['بهارات أخرى', 'Other spices'],
        // التمور والمكسرات والفواكه المجففة والعسل
        '080410' => ['تمور', 'Dates'],
        '080211' => ['لوز بقشره', 'Almonds in shell'],
        '080212' => ['لوز مقشر', 'Shelled almonds'],
        '080251' => ['فستق بقشره', 'Pistachios in shell'],
        '080252' => ['فستق مقشر', 'Shelled pistachios'],
        '080232' => ['جوز (عين الجمل) مقشر', 'Shelled walnuts'],
        '080132' => ['كاجو مقشر', 'Shelled cashew nuts'],
        '080299' => ['مكسرات أخرى', 'Other nuts'],
        '080620' => ['زبيب', 'Raisins'],
        '081310' => ['مشمش مجفف', 'Dried apricots'],
        '081320' => ['برقوق مجفف', 'Prunes'],
        '200811' => ['فول سوداني محمص أو محضر', 'Roasted or prepared peanuts'],
        '200819' => ['مكسرات محمصة ومشكلة', 'Roasted nuts and nut mixes'],
        '200799' => ['مربى وهلام الفواكه', 'Jams and fruit jellies'],
        '040900' => ['عسل طبيعي', 'Natural honey'],
        // الحلويات والشوكولاتة والمخبوزات
        '170410' => ['علكة', 'Chewing gum'],
        '170490' => ['حلويات سكرية', 'Sugar confectionery'],
        '180500' => ['كاكاو بودرة', 'Cocoa powder'],
        '180631' => ['شوكولاتة محشوة', 'Filled chocolate bars'],
        '180632' => ['شوكولاتة غير محشوة', 'Unfilled chocolate bars'],
        '180690' => ['منتجات شوكولاتة أخرى', 'Other chocolate products'],
        '190531' => ['بسكويت محلى', 'Sweet biscuits'],
        '190532' => ['وافل ورقائق الويفر', 'Waffles and wafers'],
        '190590' => ['معجنات وكعك ومخبوزات', 'Pastries, cakes and bakery products'],
        // الأغذية والمشروبات
        '190110' => ['أغذية الرضع', 'Infant food preparations'],
        '190219' => ['معكرونة', 'Pasta'],
        '190410' => ['حبوب الإفطار', 'Breakfast cereals'],
        '210320' => ['كاتشب وصلصات الطماطم', 'Ketchup and tomato sauces'],
        '210390' => ['صلصات وتوابل مخلوطة', 'Sauces and mixed condiments'],
        '210690' => ['مستحضرات غذائية ومكملات غذائية', 'Food preparations and food supplements'],
        '200990' => ['عصائر مخلوطة', 'Juice mixtures'],
        '220210' => ['مياه ومشروبات غازية محلاة', 'Sweetened and flavoured waters and soft drinks'],
        '230910' => ['أغذية القطط والكلاب', 'Cat and dog food'],
        // الملابس والعبايات
        '610910' => ['تيشيرتات قطنية', 'Cotton T-shirts'],
        '610990' => ['تيشيرتات من مواد أخرى', 'T-shirts of other materials'],
        '611020' => ['كنزات وسترات قطنية', 'Cotton jumpers and cardigans'],
        '611030' => ['كنزات وسترات من ألياف تركيبية', 'Jumpers and cardigans of man-made fibres'],
        '610442' => ['فساتين نسائية قطنية (تريكو)', 'Women\'s cotton dresses, knitted'],
        '610443' => ['فساتين نسائية من ألياف تركيبية (تريكو)', 'Women\'s dresses of synthetic fibres, knitted'],
        '610462' => ['بناطيل نسائية قطنية (تريكو)', 'Women\'s cotton trousers, knitted'],
        '611120' => ['ملابس رضع قطنية', 'Cotton baby garments'],
        '611211' => ['بدلات رياضية قطنية', 'Cotton tracksuits'],
        '611231' => ['ملابس سباحة رجالية', 'Men\'s swimwear'],
        '611241' => ['ملابس سباحة نسائية', 'Women\'s swimwear'],
        '611595' => ['جوارب قطنية', 'Cotton socks'],
        '620140' => ['جاكيتات ومعاطف رجالية', 'Men\'s jackets and coats of man-made fibres'],
        '620240' => ['جاكيتات ومعاطف نسائية', 'Women\'s jackets and coats of man-made fibres'],
        '620342' => ['بناطيل رجالية قطنية (جينز)', 'Men\'s cotton trousers and jeans'],
        '620443' => ['فساتين نسائية من ألياف تركيبية', 'Women\'s dresses of synthetic fibres'],
        '620449' => ['فساتين نسائية من مواد أخرى', 'Women\'s dresses of other materials'],
        '620462' => ['بناطيل نسائية قطنية', 'Women\'s cotton trousers'],
        '620520' => ['قمصان رجالية قطنية', 'Men\'s cotton shirts'],
        '620630' => ['بلوزات نسائية قطنية', 'Women\'s cotton blouses'],
        '620640' => ['بلوزات نسائية من ألياف تركيبية', 'Women\'s blouses of man-made fibres'],
        '620821' => ['ملابس نوم نسائية قطنية', 'Women\'s cotton nightwear'],
        '621132' => ['ثياب رجالية قطنية', 'Men\'s cotton thobes and garments'],
        '621133' => ['ثياب رجالية من ألياف تركيبية', 'Men\'s thobes and garments of man-made fibres'],
        '621143' => ['عبايات وملابس نسائية من ألياف تركيبية', 'Abayas and women\'s garments of man-made fibres'],
        '621210' => ['حمالات صدر', 'Brassieres'],
        '621420' => ['شالات وأوشحة صوفية', 'Wool shawls and scarves'],
        '621430' => ['شالات وأوشحة من ألياف تركيبية', 'Shawls and scarves of synthetic fibres'],
        '621490' => ['أشمغة وغتر وطرح', 'Shemaghs, ghutras and headscarves'],
        // الأحذية
        '640219' => ['أحذية رياضية من المطاط أو البلاستيك', 'Sports footwear of rubber or plastics'],
        '640220' => ['شباشب بسيور', 'Flip-flops'],
        '640299' => ['أحذية أخرى من المطاط أو البلاستيك', 'Other footwear of rubber or plastics'],
        '640320' => ['صنادل جلدية', 'Leather sandals'],
        '640391' => ['أحذية جلدية تغطي الكاحل', 'Leather ankle boots'],
        '640399' => ['أحذية جلدية أخرى', 'Other leather footwear'],
        '640411' => ['أحذية رياضية بوجه من النسيج', 'Sports shoes with textile uppers'],
        // الحقائب والجلديات
        '420212' => ['حقائب سفر ومدرسية من البلاستيك أو النسيج', 'Suitcases and school bags of plastics or textile'],
        '420221' => ['حقائب يد جلدية', 'Leather handbags'],
        '420222' => ['حقائب يد من البلاستيك أو النسيج', 'Handbags of plastics or textile'],
        '420231' => ['محافظ جلدية', 'Leather wallets'],
        '420292' => ['حقائب ظهر وحقائب رياضية', 'Backpacks and sports bags'],
        '420330' => ['أحزمة جلدية', 'Leather belts'],
        // المجوهرات والساعات والنظارات
        '711311' => ['مجوهرات فضية', 'Silver jewellery'],
        '711319' => ['مجوهرات ذهبية', 'Gold jewellery'],
        '711620' => ['مسابح ومنتجات الأحجار الكريمة', 'Prayer beads and articles of precious stones'],
        '711711' => ['أزرار أكمام من معادن غير نفيسة', 'Cufflinks of base metal'],
        '711719' => ['إكسسوارات من معادن غير نفيسة', 'Imitation jewellery of base metal'],
        '711790' => ['إكسسوارات ومجوهرات مقلدة أخرى', 'Other imitation jewellery'],
        '910111' => ['ساعات يد من معادن ثمينة', 'Wrist-watches of precious metal'],
        '910211' => ['ساعات يد بعقارب', 'Analogue wrist-watches'],
        '910212' => ['ساعات يد رقمية', 'Digital wrist-watches'],
        '910221' => ['ساعات يد أوتوماتيكية', 'Automatic wrist-watches'],
        '910511' => ['منبهات', 'Alarm clocks'],
        '900410' => ['نظارات شمسية', 'Sunglasses'],
        '900490' => ['نظارات أخرى', 'Other spectacles'],
        '900311' => ['إطارات نظارات من البلاستيك', 'Plastic spectacle frames'],
        '900130' => ['عدسات لاصقة', 'Contact lenses'],
        // الإلكترونيات والجوالات وملحقاتها
        '851713' => ['هواتف ذكية', 'Smartphones'],
        '851714' => ['هواتف جوالة أخرى', 'Other mobile phones'],
        '851762' => ['ساعات ذكية وأجهزة الشبكات (راوتر)', 'Smartwatches and networking devices (routers)'],
        '847130' => ['حواسيب محمولة وأجهزة لوحية', 'Laptops and tablets'],
        '847160' => ['لوحات مفاتيح وفأرات', 'Keyboards and mice'],
        '847170' => ['وحدات تخزين (أقراص صلبة)', 'Storage drives'],
        '852351' => ['فلاشات وبطاقات ذاكرة', 'USB flash drives and memory cards'],
        '850440' => ['شواحن ومحولات كهربائية', 'Chargers and power adapters'],
        '850760' => ['بطاريات ليثيوم وباور بانك', 'Lithium-ion batteries and power banks'],
        '850650' => ['بطاريات ليثيوم أولية', 'Primary lithium batteries'],
        '851821' => ['مكبر صوت مفرد', 'Single loudspeakers'],
        '851822' => ['مكبرات صوت متعددة', 'Multiple loudspeakers'],
        '851830' => ['سماعات رأس وأذن', 'Headphones and earphones'],
        '854442' => ['كيابل بموصلات', 'Cables fitted with connectors'],
        '852872' => ['أجهزة تلفزيون', 'Television sets'],
        '852589' => ['كاميرات رقمية وكاميرات فيديو', 'Digital and video cameras'],
        '950450' => ['أجهزة ألعاب الفيديو', 'Video game consoles'],
        '392690' => ['أغطية الجوال ومنتجات بلاستيكية أخرى', 'Phone cases and other plastic articles'],
        // الأجهزة المنزلية الصغيرة
        '850940' => ['خلاطات وعصارات ومطاحن طعام', 'Blenders, juicers and food grinders'],
        '851010' => ['ماكينات حلاقة كهربائية', 'Electric shavers'],
        '851030' => ['أجهزة إزالة الشعر', 'Hair-removing appliances'],
        '851631' => ['مجففات شعر', 'Hair dryers'],
        '851632' => ['أجهزة تصفيف الشعر', 'Hair straighteners and stylers'],
        '851640' => ['مكاوي كهربائية', 'Electric irons'],
        '851660' => ['أفران وشوايات كهربائية', 'Electric ovens and grills'],
        '851671' => ['أجهزة تحضير القهوة والشاي', 'Coffee and tea makers'],
        // المنزل والمطبخ
        '392310' => ['علب وصناديق بلاستيكية', 'Plastic boxes and containers'],
        '392410' => ['أدوات مائدة ومطبخ بلاستيكية', 'Plastic tableware and kitchenware'],
        '392490' => ['أدوات منزلية بلاستيكية أخرى', 'Other plastic household articles'],
        '691110' => ['أدوات مائدة من البورسلين', 'Porcelain tableware'],
        '691200' => ['أدوات مائدة من الخزف', 'Ceramic tableware'],
        '691390' => ['تحف وزينة من الخزف', 'Ceramic ornaments'],
        '701337' => ['أكواب زجاجية', 'Drinking glasses'],
        '701349' => ['أدوات مائدة ومطبخ زجاجية', 'Glass tableware and kitchenware'],
        '732393' => ['أدوات مطبخ من الفولاذ المقاوم للصدأ', 'Stainless steel kitchenware'],
        '732394' => ['أدوات مطبخ من الحديد المطلي بالمينا', 'Enamelled iron kitchenware'],
        '761510' => ['أدوات مطبخ من الألمنيوم', 'Aluminium kitchenware'],
        '821191' => ['سكاكين مائدة', 'Table knives'],
        '821599' => ['ملاعق وشوك', 'Spoons and forks'],
        '961700' => ['ترامس وأوعية حافظة للحرارة', 'Vacuum flasks'],
        '630221' => ['مفارش أسرّة قطنية', 'Cotton bed linen'],
        '630260' => ['مناشف قطنية', 'Cotton towels'],
        '570500' => ['سجاد وسجادات صلاة', 'Carpets and prayer rugs'],
        '940490' => ['وسائد ولحف', 'Pillows and quilts'],
        '940360' => ['أثاث خشبي', 'Wooden furniture'],
        '940521' => ['مصابيح طاولة ومكتب', 'Table and desk lamps'],
        '670290' => ['زهور صناعية', 'Artificial flowers'],
        '442090' => ['تحف وصناديق خشبية', 'Wooden ornaments and boxes'],
        // الألعاب والرياضة والأطفال
        '950300' => ['ألعاب أطفال ودمى ومجسمات', 'Toys, dolls and models'],
        '950490' => ['ألعاب طاولة وألعاب جماعية', 'Board and party games'],
        '950662' => ['كرات قابلة للنفخ', 'Inflatable balls'],
        '950691' => ['معدات رياضية ولياقة بدنية', 'Fitness and exercise equipment'],
        '871500' => ['عربات أطفال', 'Baby strollers'],
        // الكتب والقرطاسية
        '490191' => ['قواميس وموسوعات', 'Dictionaries and encyclopaedias'],
        '490199' => ['كتب مطبوعة', 'Printed books'],
        '490300' => ['كتب تلوين ورسم للأطفال', 'Children\'s picture and colouring books'],
        '482010' => ['دفاتر ومفكرات', 'Notebooks and diaries'],
        '960810' => ['أقلام حبر جاف', 'Ballpoint pens'],
        '960910' => ['أقلام رصاص وتلوين', 'Pencils and crayons'],
        // المستلزمات الطبية
        '300490' => ['أدوية معبأة للبيع بالتجزئة', 'Packaged medicines for retail sale'],
        '300510' => ['ضمادات لاصقة', 'Adhesive bandages'],
        '300590' => ['شاش وضمادات طبية', 'Gauze and medical dressings'],
        '401512' => ['قفازات طبية', 'Medical gloves'],
        '630790' => ['كمامات ومنتجات نسيجية أخرى', 'Face masks and other textile articles'],
        '901819' => ['أجهزة قياس الضغط والسكر', 'Blood pressure and glucose monitors'],
        '901831' => ['محاقن', 'Syringes'],
        '901890' => ['أدوات وأجهزة طبية أخرى', 'Other medical instruments'],
        '902519' => ['موازين حرارة رقمية', 'Digital thermometers'],
        // السيارات والعدد
        '870899' => ['قطع غيار سيارات', 'Car parts'],
        '401110' => ['إطارات سيارات', 'Car tyres'],
        '820559' => ['عدد يدوية', 'Hand tools'],
        '846721' => ['مثاقب كهربائية يدوية', 'Electric hand drills'],
    ];

    /** الرمز المكتوب بعد حذف المسافات والنقاط والشرطات (3303.00 = 330300)، والأرقام العربية إلى لاتينية */
    public static function normalize(?string $code): string
    {
        $code = strtr(trim((string) $code), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return (string) preg_replace('/[\s.\-]+/u', '', $code);
    }

    /** رمز صحيح: من 6 إلى 12 رقمًا */
    public static function valid(?string $code): bool
    {
        return (bool) preg_match('/^\d{6,12}$/', self::normalize($code));
    }

    /** وصف الرمز بلغة العرض من أول ستة أرقام فيه، وnull إن لم يكن في القائمة */
    public static function label(?string $code): ?string
    {
        $row = self::ALL[substr(self::normalize($code), 0, 6)] ?? null;

        return $row ? $row[app()->isLocale('en') ? 1 : 0] : null;
    }

    /**
     * بحث بالرمز (بادئته) أو بكلمات الوصف العربي والإنجليزي، والرمز المطابق أولًا.
     *
     * @return list<array{code:string, ar:string, en:string, label:string}>
     */
    public static function search(string $q, int $limit = 20): array
    {
        $q = mb_strtolower(trim($q));
        $digits = self::normalize($q);
        $words = array_map(self::stem(...), array_filter(preg_split('/\s+/u', self::plain($q)) ?: [], 'strlen'));
        $hits = [];
        foreach (self::ALL as $code => [$ar, $en]) {
            $code = (string) $code;
            $score = match (true) {
                $q === '' => 1,
                ctype_digit($digits) && str_starts_with($code, substr($digits, 0, 6)) => 3,
                ctype_digit($digits) && str_contains($code, $digits) => 2,
                $words && collect($words)->every(fn ($w) => self::wordIn($w, self::plain($ar.' '.$en))) => 1,
                default => 0,
            };
            if ($score) {
                $hits[] = [$score, $code, $ar, $en];
            }
        }
        usort($hits, fn ($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);
        $en = app()->isLocale('en');

        return array_map(fn ($h) => ['code' => $h[1], 'ar' => $h[2], 'en' => $h[3], 'label' => $en ? $h[3] : $h[2]], array_slice($hits, 0, max(1, $limit)));
    }

    /** للبحث: أحرف صغيرة، وبلا تشكيل، والهمزات والتاء المربوطة والألف المقصورة موحدة */
    private static function plain(string $s): string
    {
        $s = mb_strtolower(preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s));

        return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);
    }

    /** جذع تقريبي للكلمة العربية: المفرد يطابق الجمع («سماعة» ← «سماعات»، و«عطر» ← «عطور» بالبادئة) */
    private static function stem(string $w): string
    {
        foreach (['ات', 'ون', 'ين', 'ه'] as $end) {
            if (mb_strlen($w) > mb_strlen($end) + 2 && str_ends_with($w, $end)) {
                return mb_substr($w, 0, -mb_strlen($end));
            }
        }

        return $w;
    }

    /** الكلمة في النص، أو حروفها بالترتيب داخل كلمة قريبة الطول (جمع التكسير: «شاحن» ← «شواحن»، و«عطر» ← «عطور») */
    private static function wordIn(string $w, string $text): bool
    {
        if (str_contains($text, $w)) {
            return true;
        }
        $len = mb_strlen($w);
        if ($len < 3) {
            return false;
        }
        $pattern = '/^'.implode('.?', array_map(fn ($c) => preg_quote($c, '/'), mb_str_split($w))).'/u';
        foreach (preg_split('/[\s،,()\/-]+/u', $text) ?: [] as $word) {
            $word = preg_replace('/^(ال|و)/u', '', $word);
            if (mb_strlen($word) <= $len + 2 && preg_match($pattern, $word)) {
                return true;
            }
        }

        return false;
    }
}
