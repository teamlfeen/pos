<?php

// منيو المطعم والمقهى في حسابات المعاينة (TAS-3958): ما يُكمل الأصناف بالاسم الإنجليزي (demo-accounts.php)،
// والإضافات وما يُطلب مع الصنف. القيم الغذائية للحصة، والصوديوم فوق 2000 ملغ يُظهر علامة الملح المرتفع.
// الصنف: [الوصف، الوصف الإنجليزي، السعرات، القيم الغذائية، مسببات الحساسية، الوسوم]
return [
    'restaurant' => [
        'cats' => ['الأطباق الرئيسية' => 'Main dishes', 'المقبلات والسلطات' => 'Starters and salads', 'المشروبات الساخنة' => 'Hot drinks', 'المشروبات الباردة' => 'Cold drinks', 'الحلويات' => 'Desserts'],
        'items' => [
            'Lamb mandi' => ['لحم ضأن مطهو ببطء على أرز مندي مدخّن بالفحم', 'Slow-cooked lamb on charcoal-smoked mandi rice', 1150, ['protein' => 62, 'fat' => 48, 'carbs' => 112, 'sodium' => 2350], [], ['chef']],
            'Chicken kabsa' => ['أرز بالبهارات مع نصف دجاجة مشوية ومكسرات محمصة', 'Spiced rice with half a roast chicken and toasted nuts', 890, ['protein' => 54, 'fat' => 30, 'carbs' => 98, 'sodium' => 2100], ['nuts'], []],
            'Beef burger' => ['شريحة لحم بقري مشوية مع جبنة شيدر وخس وطماطم وصوص البيت', 'Grilled beef patty with cheddar, lettuce, tomato and house sauce', 720, ['protein' => 38, 'fat' => 41, 'carbs' => 48, 'sodium' => 1250], ['gluten', 'milk', 'eggs', 'sesame'], ['chef']],
            'Arabic shawarma' => ['دجاج متبل في خبز عربي مع ثوم ومخلل وبطاطس', 'Marinated chicken in Arabic bread with garlic, pickles and fries', 540, ['protein' => 32, 'fat' => 22, 'carbs' => 52, 'sodium' => 1450], ['gluten', 'eggs'], ['spicy']],
            'Hummus' => ['حمص بالطحينة وزيت الزيتون البكر', 'Chickpeas with tahini and virgin olive oil', 250, ['protein' => 8, 'fat' => 15, 'carbs' => 20, 'sodium' => 420], ['sesame'], ['vegan', 'healthy']],
            'Fattoush salad' => ['خضار طازجة مع خبز محمص ودبس الرمان', 'Fresh greens with toasted bread and pomegranate molasses', 180, ['protein' => 4, 'fat' => 9, 'carbs' => 22, 'sodium' => 380], ['gluten'], ['vegan', 'healthy']],
            'French fries' => ['بطاطس مقرمشة مملحة', 'Crispy salted fries', 320, ['protein' => 4, 'fat' => 16, 'carbs' => 41, 'sodium' => 480], [], ['vegetarian']],
            'Tea' => ['شاي أحمر بالنعناع أو الحبق', 'Black tea with mint or basil', 5, ['caffeine' => 40], [], []],
            'Arabic coffee' => ['قهوة بالهيل والزعفران تُقدّم مع التمر', 'Cardamom and saffron coffee served with dates', 10, ['caffeine' => 60], [], []],
            'Orange juice' => ['برتقال طازج يُعصر عند الطلب', 'Fresh oranges squeezed to order', 110, ['sugars' => 21], [], ['healthy']],
            'Mint lemonade' => ['ليمون طازج بالنعناع والثلج المجروش', 'Fresh lemon with mint and crushed ice', 120, ['sugars' => 26], [], ['new']],
            'Kunafa' => ['كنافة بالجبن والقطر والفستق', 'Cheese kunafa with syrup and pistachios', 480, ['sugars' => 38], ['gluten', 'milk', 'nuts'], []],
            'Cheesecake' => ['تشيز كيك بصوص التوت', 'Cheesecake with berry sauce', 400, ['sugars' => 30], ['gluten', 'milk', 'eggs'], ['new']],
        ],
        // المجموعة: [الاسم، الإنجليزي، أقل اختيار، أقصاه، الخيارات [الاسم، الإنجليزي، السعر شاملًا الضريبة]، الأصناف]
        'groups' => [
            ['اجعلها وجبة', 'Make it a meal', 0, 1, [['وجبة (بطاطس وليمون بالنعناع)', 'Meal (fries and mint lemonade)', 12]], ['Beef burger', 'Arabic shawarma']],
            ['إضافات', 'Extras', 0, 3, [['جبنة شيدر إضافية', 'Extra cheddar', 3], ['صوص حار', 'Hot sauce', 2], ['هالبينو', 'Jalapeño', 2]], ['Beef burger', 'Arabic shawarma']],
            ['بدون', 'Without', 0, null, [['بدون بصل', 'No onion', 0], ['بدون مخلل', 'No pickles', 0], ['بدون صوص', 'No sauce', 0]], ['Beef burger', 'Arabic shawarma']],
            ['مع الطبق', 'On the side', 0, 2, [['أرز إضافي', 'Extra rice', 8], ['سلطة دقوس', 'Daqqus salad', 4]], ['Lamb mandi', 'Chicken kabsa']],
        ],
        'with' => ['Beef burger' => ['French fries', 'Mint lemonade'], 'Arabic shawarma' => ['French fries', 'Orange juice'], 'Lamb mandi' => ['Fattoush salad', 'Hummus'], 'Chicken kabsa' => ['Fattoush salad', 'Orange juice']],
    ],
    'cafe' => [
        'cats' => ['القهوة الساخنة' => 'Hot coffee', 'القهوة الباردة' => 'Iced coffee', 'الشاي والمشروبات' => 'Tea and drinks', 'الحلويات والمعجنات' => 'Sweets and pastries'],
        'items' => [
            'Espresso' => ['جرعة مركّزة من محمصة اليوم', "A concentrated shot of today's roast", 5, ['caffeine' => 64], [], []],
            'Cappuccino' => ['إسبريسو مزدوج مع حليب مُرغّى', 'Double espresso with foamed milk', 130, ['caffeine' => 128, 'sugars' => 10], ['milk'], []],
            'Spanish latte' => ['إسبريسو مع حليب مكثف محلّى', 'Espresso with sweetened condensed milk', 220, ['caffeine' => 128, 'sugars' => 28], ['milk'], ['new']],
            'Filter coffee (V60)' => ['قهوة مقطرة بحبوب مختصة', 'Pour-over specialty coffee', 5, ['caffeine' => 150], [], ['chef']],
            'Iced latte' => ['إسبريسو مزدوج مع حليب بارد وثلج', 'Double espresso with cold milk over ice', 150, ['caffeine' => 128, 'sugars' => 12], ['milk'], []],
            'Cold brew' => ['قهوة منقوعة على البارد 18 ساعة', 'Coffee steeped cold for 18 hours', 10, ['caffeine' => 200], [], []],
            'Karak tea' => ['شاي بالحليب والهيل والزعفران', 'Tea with milk, cardamom and saffron', 180, ['caffeine' => 50, 'sugars' => 22], ['milk'], []],
            'Matcha latte' => ['ماتشا يابانية مع حليب', 'Japanese matcha with milk', 190, ['caffeine' => 70, 'sugars' => 18], ['milk'], ['healthy']],
            'Butter croissant' => ['كرواسون بالزبدة يُخبز كل صباح', 'Butter croissant baked every morning', 270, ['fat' => 14, 'sodium' => 310], ['gluten', 'milk', 'eggs'], []],
            'Chocolate cookie' => ['كوكيز بقطع الشوكولاتة الداكنة', 'Cookie with dark chocolate chunks', 220, ['sugars' => 18], ['gluten', 'milk', 'eggs'], []],
            'Honey cake' => ['طبقات كيك بالعسل والكريمة', 'Layers of honey cake and cream', 380, ['sugars' => 32], ['gluten', 'milk', 'eggs', 'nuts'], ['chef']],
        ],
        'groups' => [
            ['الحليب', 'Milk', 1, 1, [['حليب كامل الدسم', 'Full-fat milk', 0, true], ['حليب قليل الدسم', 'Low-fat milk', 0], ['حليب الشوفان', 'Oat milk', 3]], ['Cappuccino', 'Spanish latte', 'Iced latte', 'Matcha latte']],
            ['إضافات', 'Extras', 0, 2, [['جرعة إسبريسو إضافية', 'Extra espresso shot', 4], ['سيروب فانيلا', 'Vanilla syrup', 3], ['سيروب كراميل', 'Caramel syrup', 3]], ['Cappuccino', 'Spanish latte', 'Iced latte', 'Cold brew']],
        ],
        'with' => ['Cappuccino' => ['Butter croissant', 'Chocolate cookie'], 'Spanish latte' => ['Honey cake', 'Butter croissant'], 'Filter coffee (V60)' => ['Chocolate cookie'], 'Iced latte' => ['Chocolate cookie', 'Honey cake']],
    ],
];
