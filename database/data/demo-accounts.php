<?php

// حسابات المعاينة (TAS-3060): منشأة لكل قطاع بمتجر إلكتروني منشور وأصناف بصور وعملاء ومبيعات.
// لكل حساب: النشاط (business_kind)، والاسم بلغتيه، والمالك، والرابط، والأصناف حسب التصنيف: [عربي، إنجليزي، السعر شاملًا الضريبة، رمز الصورة، النوع]
// النوع: stock (الافتراضي، برصيد افتتاحي) أو service أو made (المطاعم). صور الأصناف في database/data/demo/img/<key>/<n>.webp (php artisan demo:accounts --images يطبع قائمتها لتوليدها).
return [
    'supermarket' => ['kind' => 'supermarket', 'name' => ['أسواق الوفرة', 'Al Wafra Market'], 'owner' => 'سعد القحطاني', 'tone' => '#16a34a', 'items' => [
        'مواد غذائية' => [['أرز بسمتي 5 كغ', 'Basmati rice 5 kg', 52, '🍚'], ['زيت دوار الشمس 1.5 لتر', 'Sunflower oil 1.5 L', 19.5, '🫒'], ['معكرونة سباغيتي', 'Spaghetti pasta', 6.5, '🍝'], ['عسل سدر 500 غ', 'Sidr honey 500 g', 85, '🍯']],
        'مشروبات' => [['مياه معدنية 12 × 600 مل', 'Mineral water 12 × 600 ml', 14, '💧'], ['عصير برتقال 1 لتر', 'Orange juice 1 L', 9.75, '🧃'], ['قهوة عربية 250 غ', 'Arabic coffee 250 g', 32, '☕']],
        'خضار وفواكه' => [['تفاح أحمر 1 كغ', 'Red apples 1 kg', 11, '🍎'], ['موز 1 كغ', 'Bananas 1 kg', 7.5, '🍌'], ['طماطم 1 كغ', 'Tomatoes 1 kg', 6, '🍅']],
        'ألبان وأجبان' => [['حليب طازج 2 لتر', 'Fresh milk 2 L', 11.5, '🥛'], ['جبن شيدر 400 غ', 'Cheddar cheese 400 g', 21, '🧀'], ['بيض 30 حبة', 'Eggs 30 pcs', 24, '🥚']],
    ]],
    'restaurant' => ['kind' => 'restaurant', 'name' => ['مطعم بيت الشواء', 'Grill House'], 'owner' => 'ماجد العتيبي', 'tone' => '#b45309', 'items' => [
        'الأطباق الرئيسية' => [['مندي لحم', 'Lamb mandi', 65, '🍖', 'made'], ['كبسة دجاج', 'Chicken kabsa', 38, '🍗', 'made'], ['برجر لحم', 'Beef burger', 32, '🍔', 'made'], ['شاورما عربي', 'Arabic shawarma', 22, '🌯', 'made']],
        'المقبلات والسلطات' => [['حمص', 'Hummus', 12, '🥙', 'made'], ['سلطة فتوش', 'Fattoush salad', 14, '🥗', 'made'], ['بطاطس مقلية', 'French fries', 9, '🍟', 'made']],
        'المشروبات الساخنة' => [['شاي', 'Tea', 5, '🍵', 'made'], ['قهوة عربية', 'Arabic coffee', 8, '☕', 'made']],
        'المشروبات الباردة' => [['عصير برتقال', 'Orange juice', 12, '🍊', 'made'], ['ليمون بالنعناع', 'Mint lemonade', 13, '🍋', 'made']],
        'الحلويات' => [['كنافة', 'Kunafa', 18, '🍮', 'made'], ['تشيز كيك', 'Cheesecake', 19, '🍰', 'made']],
    ]],
    'cafe' => ['kind' => 'cafe', 'name' => ['مقهى حَبّة', 'Habba Café'], 'owner' => 'ريم الشهري', 'tone' => '#78350f', 'items' => [
        'القهوة الساخنة' => [['إسبريسو', 'Espresso', 10, '☕', 'made'], ['كابتشينو', 'Cappuccino', 16, '☕', 'made'], ['سبانش لاتيه', 'Spanish latte', 19, '🥛', 'made'], ['قهوة اليوم (V60)', 'Filter coffee (V60)', 18, '🫖', 'made']],
        'القهوة الباردة' => [['آيس لاتيه', 'Iced latte', 19, '🧋', 'made'], ['كولد برو', 'Cold brew', 20, '🧊', 'made']],
        'الشاي والمشروبات' => [['شاي كرك', 'Karak tea', 8, '🍵', 'made'], ['ماتشا لاتيه', 'Matcha latte', 21, '🍵', 'made']],
        'الحلويات والمعجنات' => [['كرواسون زبدة', 'Butter croissant', 12, '🥐', 'made'], ['كوكيز شوكولاتة', 'Chocolate cookie', 9, '🍪', 'made'], ['كيكة العسل', 'Honey cake', 22, '🍰', 'made']],
    ]],
    'cars' => ['kind' => 'car_dealer', 'name' => ['معرض الريادة للسيارات', 'Al Riyada Motors'], 'owner' => 'فهد العتيبي', 'tone' => '#0f172a', 'items' => [
        'إكسسوارات وخدمات' => [['عازل حراري نانو سيراميك', 'Nano-ceramic window tint', 1200, '🛡️', 'service'], ['تظليل وحماية الطلاء PPF', 'Paint protection film', 4500, '✨', 'service'], ['دعاسات جلد فاخرة', 'Premium leather floor mats', 450, '🚗'], ['كاميرا داش أمامية وخلفية', 'Front & rear dash cam', 690, '📹']],
    ]],
    'mobiles' => ['kind' => 'mobiles', 'name' => ['عالم الجوال', 'Mobile World'], 'owner' => 'خالد الدوسري', 'tone' => '#2563eb', 'items' => [
        'جوالات' => [['آيفون 16 برو 256 جيجا', 'iPhone 16 Pro 256 GB', 4999, '📱'], ['سامسونج جالاكسي S25', 'Samsung Galaxy S25', 3699, '📱'], ['شاومي ريدمي نوت 14', 'Xiaomi Redmi Note 14', 999, '📱']],
        'سماعات' => [['سماعات لاسلكية برو', 'Wireless earbuds Pro', 899, '🎧'], ['سماعة رأس عازلة للضوضاء', 'Noise-cancelling headphones', 1299, '🎧']],
        'شواحن وكيابل' => [['شاحن سريع 35 واط', '35 W fast charger', 129, '🔌'], ['باور بانك 20000 مللي أمبير', 'Power bank 20,000 mAh', 159, '🔋'], ['كيبل USB-C مضفّر 2 م', 'Braided USB-C cable 2 m', 49, '🔗']],
        'أغطية وحماية' => [['غطاء سيليكون شفاف', 'Clear silicone case', 59, '📦'], ['لاصقة شاشة زجاجية', 'Tempered glass protector', 39, '🛡️']],
    ]],
    'fashion' => ['kind' => 'clothing', 'name' => ['دار الأناقة', 'Elegance House'], 'owner' => 'نورة السبيعي', 'tone' => '#be185d', 'items' => [
        'رجالي' => [['ثوب صيفي أبيض', 'White summer thobe', 189, '👔'], ['شماغ أحمر', 'Red shemagh', 145, '🧣'], ['قميص كتان', 'Linen shirt', 159, '👕']],
        'نسائي' => [['عباية كريب سوداء', 'Black crepe abaya', 349, '🧥'], ['فستان سهرة', 'Evening dress', 599, '👗'], ['حقيبة يد جلد', 'Leather handbag', 429, '👜']],
        'أطفال' => [['طقم أطفال قطني', 'Kids cotton set', 89, '🧒'], ['حذاء رياضي أطفال', 'Kids sneakers', 129, '👟']],
        'إكسسوارات' => [['نظارة شمسية', 'Sunglasses', 199, '🕶️'], ['ساعة كلاسيكية', 'Classic watch', 389, '⌚']],
    ]],
    'perfumes' => ['kind' => 'perfumes', 'name' => ['عطور الندى', 'Al Nada Perfumes'], 'owner' => 'عبدالله الغامدي', 'tone' => '#7c3aed', 'items' => [
        'عطور' => [['عطر عود ملكي 100 مل', 'Royal oud perfume 100 ml', 450, '🌸'], ['عطر زهور الربيع 50 مل', 'Spring flowers 50 ml', 280, '💐'], ['عطر مسك أبيض 75 مل', 'White musk 75 ml', 220, '🤍']],
        'بخور وعود' => [['عود كمبودي 12 غ', 'Cambodian oud 12 g', 650, '🪵'], ['بخور معمول 100 غ', 'Mamoul bakhoor 100 g', 95, '🔥'], ['مبخرة كهربائية', 'Electric incense burner', 149, '🏺']],
        'مستحضرات تجميل' => [['كريم مرطب للبشرة', 'Moisturising cream', 119, '🧴'], ['أحمر شفاه مخملي', 'Velvet lipstick', 89, '💄'], ['سيروم فيتامين سي', 'Vitamin C serum', 139, '💧']],
    ]],
    'furniture' => ['kind' => 'furniture', 'name' => ['بيت الراحة للأثاث', 'Comfort Home Furniture'], 'owner' => 'تركي الحربي', 'tone' => '#a16207', 'items' => [
        'مجالس' => [['كنب ثلاثي مخمل', 'Three-seat velvet sofa', 3499, '🛋️'], ['طاولة قهوة خشب', 'Wooden coffee table', 899, '🪑']],
        'غرف نوم' => [['سرير مزدوج 180 × 200', 'Double bed 180 × 200', 2799, '🛏️'], ['مرتبة طبية', 'Orthopaedic mattress', 1499, '🛌'], ['خزانة ملابس 4 أبواب', 'Four-door wardrobe', 2299, '🚪']],
        'مكاتب' => [['مكتب عمل', 'Work desk', 799, '🖥️'], ['كرسي مكتب مريح', 'Ergonomic office chair', 649, '💺']],
        'خارجي' => [['جلسة خارجية 4 مقاعد', 'Four-seat outdoor set', 2199, '⛱️'], ['مظلة حديقة', 'Garden umbrella', 399, '☂️']],
    ]],
    'building' => ['kind' => 'tools', 'name' => ['مؤسسة العدّة', 'Al Udda Tools'], 'owner' => 'سلطان المطيري', 'tone' => '#ea580c', 'items' => [
        'عدد كهربائية' => [['دريل لاسلكي 20 فولت', 'Cordless drill 20 V', 389, '🔧'], ['صاروخ قص 115 مم', 'Angle grinder 115 mm', 259, '⚙️']],
        'عدد يدوية' => [['طقم مفكات 32 قطعة', 'Screwdriver set 32 pcs', 89, '🪛'], ['مطرقة 500 غ', 'Hammer 500 g', 39, '🔨'], ['متر قياس 5 م', 'Tape measure 5 m', 25, '📏']],
        'مسامير وبراغي' => [['علبة براغي خشب 200 حبة', 'Wood screws box 200 pcs', 29, '🔩']],
        'سلامة' => [['خوذة سلامة', 'Safety helmet', 35, '⛑️'], ['قفازات عمل', 'Work gloves', 15, '🧤'], ['نظارة حماية', 'Safety goggles', 22, '🥽']],
    ]],
    'flowers' => ['kind' => 'flowers', 'name' => ['ورد وهدايا ليلك', 'Lilac Flowers & Gifts'], 'owner' => 'هيفاء العنزي', 'tone' => '#db2777', 'items' => [
        'باقات' => [['باقة ورد أحمر 25 وردة', 'Red roses bouquet (25)', 299, '🌹'], ['باقة توليب ملون', 'Mixed tulip bouquet', 249, '🌷'], ['باقة زهور بيضاء', 'White flowers bouquet', 279, '💐']],
        'تنسيقات' => [['تنسيقة طاولة', 'Table arrangement', 349, '🌸'], ['صندوق ورد فاخر', 'Luxury flower box', 499, '🎁']],
        'صناديق هدايا' => [['صندوق شوكولاتة', 'Chocolate box', 159, '🍫'], ['بالونات تهنئة', 'Congratulation balloons', 89, '🎈']],
        'نباتات' => [['نبتة عصارية في أصيص', 'Potted succulent', 69, '🪴'], ['صبار صغير', 'Mini cactus', 45, '🌵']],
    ]],
    'stationery' => ['kind' => 'stationery', 'name' => ['مكتبة القلم', 'Al Qalam Bookshop'], 'owner' => 'أحمد الزهراني', 'tone' => '#0891b2', 'items' => [
        'قرطاسية' => [['دفتر جامعي 100 ورقة', 'University notebook 100 sheets', 9, '📓'], ['أقلام جاف 10 حبات', 'Ballpoint pens (10)', 12, '🖊️'], ['ألوان خشبية 24 لون', 'Coloured pencils (24)', 25, '🖍️']],
        'كتب' => [['رواية عربية', 'Arabic novel', 45, '📕'], ['كتاب تطوير الذات', 'Self-development book', 55, '📘'], ['قصص أطفال مصورة', 'Illustrated kids stories', 35, '📚']],
        'أدوات مدرسية' => [['حقيبة مدرسية', 'School backpack', 129, '🎒'], ['آلة حاسبة علمية', 'Scientific calculator', 79, '🧮'], ['مسطرة وأدوات هندسية', 'Geometry set', 15, '📐']],
    ]],
    'sports' => ['kind' => 'sports', 'name' => ['النخبة الرياضية', 'Elite Sports'], 'owner' => 'فيصل الشمري', 'tone' => '#dc2626', 'items' => [
        'أدوات رياضية' => [['كرة قدم احترافية', 'Pro football', 149, '⚽'], ['مضرب تنس', 'Tennis racket', 399, '🎾'], ['دمبل قابل للتعديل 20 كغ', 'Adjustable dumbbell 20 kg', 499, '🏋️']],
        'ملابس رياضية' => [['تيشيرت رياضي', 'Sports T-shirt', 89, '👕'], ['شورت تمرين', 'Training shorts', 69, '🩳']],
        'أحذية رياضية' => [['حذاء جري', 'Running shoes', 449, '👟']],
        'مكملات' => [['بروتين واي 2 كغ', 'Whey protein 2 kg', 299, '🥤'], ['قارورة ماء رياضية', 'Sports water bottle', 45, '🍶']],
    ]],
    // النادي الرياضي (TAS-3615): الباقات والمشتركون والمدرب والحصة يضيفها DemoAccounts::gym، والأصناف لما يبيعه الاستقبال
    'gym' => ['kind' => 'gym', 'name' => ['نادي القمة الرياضي', 'Summit Fitness Club'], 'owner' => 'عمر الشهري', 'tone' => '#111827', 'items' => [
        'المكملات' => [['بروتين واي 2 كغ', 'Whey protein 2 kg', 299, '🥤']],
        'المشروبات' => [['مياه معدنية 12 × 600 مل', 'Mineral water 12 × 600 ml', 14, '💧']],
        'الملابس والأدوات' => [['قارورة ماء رياضية', 'Sports water bottle', 45, '🍶'], ['تيشيرت تمرين', 'Training T-shirt', 89, '👕'], ['شورت تمرين', 'Training shorts', 69, '🩳']],
    ]],
    'pets' => ['kind' => 'pets', 'name' => ['عالم الأليف', 'Pet World'], 'owner' => 'لمى الحمدان', 'tone' => '#65a30d', 'items' => [
        'أطعمة' => [['طعام قطط جاف 2 كغ', 'Dry cat food 2 kg', 79, '🐱'], ['طعام كلاب 3 كغ', 'Dog food 3 kg', 99, '🐶'], ['حبوب طيور 1 كغ', 'Bird seed 1 kg', 25, '🐦']],
        'مستلزمات' => [['رمل قطط 10 لتر', 'Cat litter 10 L', 39, '🪣'], ['حوض أسماك 40 لتر', 'Fish tank 40 L', 249, '🐠'], ['طوق وسلسلة', 'Collar & leash', 59, '🦮']],
        'عناية' => [['شامبو للحيوانات', 'Pet shampoo', 35, '🧼'], ['فرشاة تمشيط', 'Grooming brush', 29, '🪮']],
    ]],
    'laundry' => ['kind' => 'laundry', 'name' => ['مغسلة النقاء', 'Purity Laundry'], 'owner' => 'ياسر البقمي', 'tone' => '#0284c7', 'items' => [
        'غسيل وكي' => [['ثوب — غسيل وكي', 'Thobe — wash & iron', 8, '👔', 'service'], ['قميص — غسيل وكي', 'Shirt — wash & iron', 6, '👕', 'service'], ['عباية — غسيل وكي', 'Abaya — wash & iron', 15, '🧥', 'service']],
        'كي فقط' => [['ثوب — كي فقط', 'Thobe — iron only', 4, '♨️', 'service'], ['بنطال — كي فقط', 'Trousers — iron only', 4, '👖', 'service']],
        'تنظيف جاف' => [['بدلة — تنظيف جاف', 'Suit — dry clean', 35, '🤵', 'service'], ['فستان — تنظيف جاف', 'Dress — dry clean', 40, '👗', 'service']],
        'سجاد وبطانيات' => [['بطانية كبيرة', 'Large blanket', 45, '🛏️', 'service'], ['سجادة (للمتر)', 'Carpet (per m²)', 18, '🧶', 'service']],
    ]],
    'rental' => ['kind' => 'event_rental', 'name' => ['المناسبات لتأجير المستلزمات', 'Occasions Rentals'], 'owner' => 'بندر القرني', 'tone' => '#9333ea', 'rent' => true, 'items' => [
        'خيام ومظلات' => [['خيمة ملكية 10 × 20 م', 'Royal tent 10 × 20 m', 3500, '⛺'], ['مظلة خارجية', 'Outdoor umbrella', 150, '⛱️']],
        'كراسي وطاولات' => [['كرسي حفلات مذهّب', 'Gold banquet chair', 12, '🪑'], ['طاولة دائرية 10 أشخاص', 'Round table for 10', 60, '⭕']],
        'إضاءة وصوت' => [['نظام صوتي متكامل', 'Full sound system', 900, '🔊'], ['إضاءة ليد للمسرح', 'LED stage lights', 450, '💡']],
        'ضيافة' => [['دلة وفناجين فاخرة', 'Luxury dallah & cups', 80, '🫖'], ['سخان مياه كبير', 'Large water boiler', 70, '♨️']],
    ]],
    // الصيانة المنزلية (TAS-3953): خدمات لكل جهاز بأسعارها ومدة ضمانها، وقطع غيار من المخزون
    'home' => ['kind' => 'home_maintenance', 'name' => ['البرودة للصيانة المنزلية', 'Barooda Home Maintenance'], 'owner' => 'نايف السهلي', 'tone' => '#0369a1', 'items' => [
        'مكيفات سبليت' => [['فحص عطل مكيف سبليت', 'Split AC fault check', 60, '🌬️', 'service'], ['غسيل مكيف سبليت', 'Split AC cleaning', 120, '🧼', 'service', ['warranty_months' => 3]],
            ['تعبئة فريون مكيف سبليت', 'Split AC gas refill', 180, '❄️', 'service', ['warranty_months' => 6]], ['فك وتركيب مكيف سبليت', 'Split AC removal and installation', 250, '🔧', 'service', ['warranty_months' => 6]]],
        'مكيفات شباك' => [['فحص عطل مكيف شباك', 'Window AC fault check', 50, '🪟', 'service'], ['غسيل مكيف شباك', 'Window AC cleaning', 90, '🧼', 'service', ['warranty_months' => 3]],
            ['تعبئة فريون مكيف شباك', 'Window AC gas refill', 150, '❄️', 'service', ['warranty_months' => 6]]],
        'غسالات' => [['فحص عطل غسالة', 'Washing machine fault check', 70, '🫧', 'service'], ['صيانة غسالة أوتوماتيك', 'Automatic washer service', 150, '🌀', 'service', ['warranty_months' => 3]],
            ['تغيير مضخة غسالة', 'Washer drain pump replacement', 120, '🔧', 'service', ['warranty_months' => 6]]],
        'ثلاجات' => [['فحص عطل ثلاجة', 'Refrigerator fault check', 70, '🧊', 'service'], ['تعبئة فريون ثلاجة', 'Refrigerator gas refill', 220, '❄️', 'service', ['warranty_months' => 6]],
            ['تغيير ثرموستات ثلاجة', 'Refrigerator thermostat replacement', 160, '🌡️', 'service', ['warranty_months' => 6]]],
        'قطع غيار' => [['مكثف تشغيل مكيف 45 ميكرو', 'AC run capacitor 45 µF', 45, '🔋'], ['ريموت مكيف عالمي', 'Universal AC remote', 35, '📟'], ['مضخة تصريف غسالة', 'Washer drain pump', 85, '⚙️'], ['ثرموستات ثلاجة', 'Refrigerator thermostat', 65, '🌡️']],
    ]],
    'tailoring' => ['kind' => 'tailoring', 'name' => ['خياط الإتقان', 'Al Itqan Tailor'], 'owner' => 'محمد الشهراني', 'tone' => '#475569', 'items' => [
        'تفصيل' => [['تفصيل ثوب رجالي', 'Men’s thobe tailoring', 180, '🧵', 'service'], ['تفصيل ثوب أطفال', 'Kids thobe tailoring', 110, '✂️', 'service'], ['تفصيل عباية', 'Abaya tailoring', 220, '🪡', 'service']],
        'تعديل' => [['تقصير ثوب', 'Thobe hemming', 25, '📏', 'service'], ['تضييق أكمام', 'Sleeve taking-in', 30, '🪡', 'service']],
        'أقمشة' => [['قماش ياباني (للثوب)', 'Japanese fabric (per thobe)', 140, '🧶'], ['قماش شتوي صوف', 'Winter wool fabric', 190, '🧣']],
    ]],
    // لفين الطبي (TAS-3064): العيادات وشركات التأمين والأطباء والمرضى والزيارات من DemoAccounts::medical
    'medical' => ['kind' => 'medical_center', 'also' => ['hospital', 'clinic'], 'name' => ['مجمع الشفاء الطبي', 'Al Shifa Medical Center'], 'owner' => 'د. هند الزهراني', 'tone' => '#0d9488', 'items' => [
        'خدمات طبية' => [['تخطيط قلب', 'ECG', 120, '🫀', 'service'], ['أشعة سينية للصدر', 'Chest X-ray', 150, '🩻', 'service'], ['تنظيف أسنان', 'Dental cleaning', 250, '🦷', 'service']],
        'تحاليل' => [['تحليل صورة دم كاملة', 'Complete blood count', 60, '🩸', 'service'], ['تحليل السكر التراكمي', 'HbA1c test', 90, '🧪', 'service']],
        'أدوية ومستلزمات' => [['باراسيتامول 500 ملغ', 'Paracetamol 500 mg', 9, '💊', 'stock', ['drug_ingredient' => 'Paracetamol', 'drug_strength' => '500 mg', 'drug_form' => 'tablet', 'drug_maker' => 'SPIMACO']],
            ['شاش طبي معقم', 'Sterile gauze', 12, '🩹']],
    ]],
    // الصيدلية (TAS-2980): العمود السادس بيانات الدواء، وstock = الرصيد الافتتاحي (0 = نافد ليظهر «غير متوفر — البدائل المتاحة»).
    // بنادول وأدول وفيفادول بديل جنيس لبعضها (باراسيتامول 500 ملغ)، وأموكسيل وموكسيبين يُصرفان بوصفة.
    'pharmacy' => ['kind' => 'pharmacy', 'also' => ['medical_supplies'], 'name' => ['صيدلية الدواء الآمن', 'Safe Dose Pharmacy'], 'owner' => 'م. أمل الحربي', 'tone' => '#059669', 'items' => [
        'أدوية' => [
            ['بنادول 500 ملغ أقراص', 'Panadol 500 mg tablets', 12, '💊', 'stock', ['drug_ingredient' => 'Paracetamol', 'drug_strength' => '500 mg', 'drug_form' => 'tablet', 'drug_maker' => 'GSK', 'sfda_no' => '0811-155-12', 'stock' => 0]],
            ['أدول 500 ملغ أقراص', 'Adol 500 mg tablets', 8, '💊', 'stock', ['drug_ingredient' => 'paracetamol', 'drug_strength' => '500mg', 'drug_form' => 'tablet', 'drug_maker' => 'Julphar', 'sfda_no' => '1204-221-09']],
            ['فيفادول 500 ملغ أقراص', 'Fevadol 500 mg tablets', 7, '💊', 'stock', ['drug_ingredient' => 'Paracetamol', 'drug_strength' => '500 mg', 'drug_form' => 'tablet', 'drug_maker' => 'SPIMACO', 'sfda_no' => '0302-118-04']],
            ['أموكسيل 500 ملغ كبسولات', 'Amoxil 500 mg capsules', 26, '💊', 'stock', ['drug_ingredient' => 'Amoxicillin', 'drug_strength' => '500 mg', 'drug_form' => 'capsule', 'drug_maker' => 'GSK', 'sfda_no' => '0811-402-17', 'rx_required' => true]],
            ['موكسيبين 500 ملغ كبسولات', 'Moxypen 500 mg capsules', 18, '💊', 'stock', ['drug_ingredient' => 'Amoxicillin', 'drug_strength' => '500 mg', 'drug_form' => 'capsule', 'drug_maker' => 'Julphar', 'sfda_no' => '1204-377-02', 'rx_required' => true]],
            ['بروفين 400 ملغ أقراص', 'Brufen 400 mg tablets', 15, '💊', 'stock', ['drug_ingredient' => 'Ibuprofen', 'drug_strength' => '400 mg', 'drug_form' => 'tablet', 'drug_maker' => 'Abbott', 'sfda_no' => '0517-090-11']],
        ],
        'أطفال' => [['بنادول شراب للأطفال 120 ملغ/5 مل', 'Panadol Baby syrup 120 mg/5 ml', 14, '🧴', 'stock', ['drug_ingredient' => 'Paracetamol', 'drug_strength' => '120 mg/5 ml', 'drug_form' => 'syrup', 'drug_maker' => 'GSK']],
            ['حفاضات أطفال مقاس 4', 'Baby diapers size 4', 49, '🍼']],
        'مكملات غذائية' => [['فيتامين د 1000 وحدة', 'Vitamin D 1000 IU', 35, '🌞', 'stock', ['drug_ingredient' => 'Cholecalciferol', 'drug_strength' => '1000 IU', 'drug_form' => 'tablet']],
            ['أوميغا 3 كبسولات', 'Omega-3 capsules', 55, '🐟']],
        'عناية شخصية' => [['كريم مرطب للبشرة الجافة', 'Moisturizing cream for dry skin', 42, '🧴'], ['واقي شمس SPF 50', 'Sunscreen SPF 50', 68, '☀️']],
    ]],
];
