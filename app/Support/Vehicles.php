<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\StockTransfer;
use App\Services\Pricing;
use App\Services\Tax;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Collection;

/**
 * معارض السيارات (TAS-2931): السيارة صنف عادي (والفئة واللون متغيراته)، وبياناتها في products.vehicle:
 * {condition: new|used, values: {مفتاح الحقل: القيمة}, features: [مفاتيح المزايا], photos: {اسم ملف الصورة: تصنيفها}}.
 * المتغير (الفئة) يحمل قيم حقوله «حسب الفئة» ومزاياه، وما لم يكتبه يأخذه من القالب.
 * المجموعات والحقول والمزايا المخصصة والتمويل والعربون في establishments.settings.vehicles، وما لم يعدّله التاجر من الافتراضي هنا.
 */
class Vehicles
{
    /** أنشطة دليل الأنشطة التي يُشغَّل لها قسم السيارات */
    public const KINDS = ['car_dealer'];

    public const CONDITIONS = ['new' => 'جديدة', 'used' => 'مستعملة'];

    /** لمن تظهر المجموعة */
    public const FOR = ['all' => 'كل السيارات', 'new' => 'الجديدة فقط', 'used' => 'المستعملة فقط'];

    public const TYPES = ['text' => 'نص', 'number' => 'رقم', 'select' => 'اختيار من قائمة', 'bool' => 'نعم / لا'];

    /** تصنيفات الصور: تبويبات المعرض في صفحة السيارة */
    public const PHOTO_CATS = ['ext' => 'خارجية', 'int' => 'داخلية', 'eng' => 'المحرك', 'whl' => 'العجلات', 'dmg' => 'العيوب', '360' => '360°'];

    /** الحدود العليا */
    public const LIMITS = ['groups' => 12, 'fields' => 30, 'options' => 30, 'features' => 80];

    /** أيقونات الحقول والمزايا (مسار SVG بإطار 24) */
    /** أسماء الأيقونات في نافذة الحقل */
    public const ICON_NAMES = ['calendar' => 'تقويم', 'car' => 'سيارة', 'fuel' => 'وقود', 'engine' => 'محرك', 'gear' => 'قير', 'drive' => 'دفع', 'gauge' => 'عداد', 'horse' => 'قدرة', 'seat' => 'مقعد',
        'key' => 'مفتاح', 'palette' => 'لون', 'flag' => 'علم', 'road' => 'طريق', 'hash' => 'رقم', 'shield' => 'ضمان', 'tool' => 'صيانة', 'cylinder' => 'سلندر', 'ruler' => 'مسطرة', 'box' => 'صندوق',
        'wheel' => 'عجلة', 'user' => 'شخص', 'alert' => 'تنبيه', 'doc' => 'مستند', 'bolt' => 'كهرباء', 'door' => 'باب', 'star' => 'نجمة', 'camera' => 'كاميرا', 'snow' => 'تبريد', 'screen' => 'شاشة',
        'sun' => 'شمس', 'signal' => 'إشارة', 'check' => 'علامة'];

    public const ICONS = [
        'calendar' => 'M8 7V3m8 4V3M4 11h16M5 5h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1z',
        'car' => 'M5 17h14M5 17a2 2 0 104 0M15 17a2 2 0 104 0M3 17v-5l2-5h14l2 5v5M3 12h18',
        'fuel' => 'M4 21V5a2 2 0 012-2h6a2 2 0 012 2v16M4 21h10M4 10h10M14 8l3 3v7a1.5 1.5 0 003 0V9l-3-3',
        'engine' => 'M5 9h3V6h6v3h3l2 2v5l-2 2h-3v2H8v-2H5zM2 11v4M22 12v2',
        'gear' => 'M5 4v16M12 4v16M19 4v8M5 12h14',
        'drive' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 15a3 3 0 100-6 3 3 0 000 6zM12 3v6M4.2 16.5L9.4 13.5M19.8 16.5l-5.2-3',
        'gauge' => 'M12 21a9 9 0 110-18 9 9 0 010 18zM12 12l4-4M7 16h10',
        'horse' => 'M13 2l-2 7h6l-8 13 2-9H5z',
        'seat' => 'M7 3h6a2 2 0 012 2v9H7zM5 14h12l2 7M7 14v7',
        'key' => 'M15 7a4 4 0 11-3.5 6L4 20.5V17h3v-3h3l1.5-1.5A4 4 0 0115 7z',
        'palette' => 'M12 3a9 9 0 000 18c1 0 1.5-.7 1.5-1.5 0-1-.8-1.4-.8-2.5 0-.8.7-1.5 1.5-1.5H16a5 5 0 005-5c0-4.4-4-7.5-9-7.5zM7.5 12h.01M9.5 8h.01M14.5 8h.01',
        'flag' => 'M5 21V4M5 4h11l-2 4 2 4H5',
        'road' => 'M8 3L4 21M16 3l4 18M12 4v3M12 10v3M12 16v3',
        'hash' => 'M5 9h14M5 15h14M10 3L8 21M16 3l-2 18',
        'shield' => 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7zM9 12l2 2 4-4',
        'tool' => 'M14.7 6.3a4 4 0 00-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 005.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z',
        'cylinder' => 'M6 5a6 2 0 1012 0 6 2 0 10-12 0M6 5v14a6 2 0 0012 0V5',
        'ruler' => 'M3 17L17 3l4 4L7 21zM7 13l2 2M10 10l2 2M13 7l2 2',
        'box' => 'M4 7l8-4 8 4-8 4zM4 7v10l8 4 8-4V7',
        'wheel' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 14a2 2 0 100-4 2 2 0 000 4zM12 3v7M12 14v7M3 12h7M14 12h7',
        'user' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM4 21v-1a6 6 0 0112 0v1',
        'alert' => 'M12 9v4M12 17h.01M10.3 3.9L2 18a2 2 0 001.7 3h16.6a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z',
        'doc' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h4',
        'bolt' => 'M13 2L4 14h7l-1 8 9-12h-7z',
        'door' => 'M6 21V4a1 1 0 011-1h10a1 1 0 011 1v17M3 21h18M14 12h.01',
        'star' => 'M12 3l2.7 5.5 6 .9-4.4 4.2 1 6L12 16.8 6.7 19.6l1-6L3.3 9.4l6-.9z',
        'camera' => 'M3 8h4l2-3h6l2 3h4v12H3zM12 17a4 4 0 100-8 4 4 0 000 8z',
        'snow' => 'M12 2v20M4 6l16 12M20 6L4 18',
        'screen' => 'M3 5h18v11H3zM8 21h8M12 16v5',
        'sun' => 'M12 17a5 5 0 100-10 5 5 0 000 10zM12 1v2M12 21v2M4.2 4.2l1.4 1.4M18.4 18.4l1.4 1.4M1 12h2M21 12h2',
        'signal' => 'M2 20h.01M7 20v-4M12 20v-8M17 20V8M22 20V4',
        'check' => 'M5 12l5 5L20 7',
    ];

    /** دائرة كل لون خارجي في فلتر المتجر (TAS-3952) */
    public const SWATCHES = ['أبيض' => '#ffffff', 'أسود' => '#111827', 'فضي' => '#c0c4c9', 'رمادي' => '#6b7280', 'أحمر' => '#c8102e', 'أزرق' => '#1d4ed8',
        'بيج' => '#d8c7a5', 'بني' => '#7c4a26', 'أخضر' => '#15803d', 'ذهبي' => '#c9a227', 'برتقالي' => '#ea580c', 'أصفر' => '#facc15'];

    /** حقل افتراضي: [المفتاح، الاسم، الإنجليزي، النوع، الوحدة، الأيقونة، خيارات [عربي => إنجليزي]، أعلام: t=أهم المواصفات f=فلتر c=مقارنة r=حسب الفئة] */
    private const FIELDS = [
        'identity' => ['الهوية', 'Identity', 'all', [
            ['model', 'الطراز', 'Model', 'text', '', 'car', [], 'c'],
            ['year', 'سنة الصنع', 'Model year', 'number', '', 'calendar', [], 'tfc'],
            ['body', 'نوع الهيكل', 'Body type', 'select', '', 'car', ['سيدان' => 'Sedan', 'هاتشباك' => 'Hatchback', 'SUV' => 'SUV', 'كروس أوفر' => 'Crossover', 'بيك أب' => 'Pickup', 'كوبيه' => 'Coupe', 'فان' => 'Van', 'مكشوفة' => 'Convertible'], 'fc'],
            ['origin', 'الوارد', 'Specs', 'select', '', 'flag', ['سعودي' => 'Saudi', 'خليجي' => 'GCC', 'أمريكي' => 'American', 'أوروبي' => 'European', 'ياباني' => 'Japanese', 'كوري' => 'Korean', 'صيني' => 'Chinese'], 'fc'],
        ]],
        'engine' => ['المحرك والأداء', 'Engine and performance', 'all', [
            ['fuel', 'نوع الوقود', 'Fuel', 'select', '', 'fuel', ['بنزين' => 'Petrol', 'ديزل' => 'Diesel', 'هجين' => 'Hybrid', 'هجين قابل للشحن' => 'Plug-in hybrid', 'كهربائي' => 'Electric'], 'tfc'],
            ['engine_size', 'حجم المحرك', 'Engine size', 'number', 'لتر|L', 'engine', [], 'tcr'],
            ['cylinders', 'عدد السلندرات', 'Cylinders', 'number', '', 'cylinder', [], 'cr'],
            ['aspiration', 'نوع المحرك', 'Aspiration', 'select', '', 'engine', ['تنفس طبيعي' => 'Naturally aspirated', 'تيربو' => 'Turbo', 'تيربو مزدوج' => 'Twin turbo', 'كهربائي' => 'Electric motor'], 'cr'],
            ['horsepower', 'القدرة', 'Power', 'number', 'حصان|hp', 'horse', [], 'tcr'],
            ['torque', 'عزم الدوران', 'Torque', 'number', 'نيوتن متر|Nm', 'gauge', [], 'cr'],
            ['transmission', 'ناقل الحركة', 'Transmission', 'select', '', 'gear', ['أوتوماتيك' => 'Automatic', 'عادي' => 'Manual', 'CVT' => 'CVT', 'ثنائي القابض' => 'Dual-clutch'], 'tfc'],
            ['gears', 'سرعات القير', 'Gears', 'number', '', 'gear', [], 'c'],
            ['drive', 'نظام الدفع', 'Drivetrain', 'select', '', 'drive', ['أمامي (FWD)' => 'Front (FWD)', 'خلفي (RWD)' => 'Rear (RWD)', 'رباعي (4WD)' => '4WD', 'كلي (AWD)' => 'AWD'], 'fc'],
            ['consumption', 'استهلاك الوقود', 'Fuel economy', 'number', 'كم/لتر|km/L', 'gauge', [], 'tcr'],
            ['tank', 'سعة الخزان', 'Tank capacity', 'number', 'لتر|L', 'fuel', [], ''],
        ]],
        'body' => ['الهيكل والأبعاد', 'Body and dimensions', 'all', [
            ['seats', 'عدد المقاعد', 'Seats', 'number', '', 'seat', [], 'tfc'],
            ['doors', 'عدد الأبواب', 'Doors', 'number', '', 'door', [], 'c'],
            ['keys', 'عدد المفاتيح', 'Keys', 'number', '', 'key', [], ''],
            ['length', 'الطول', 'Length', 'number', 'مم|mm', 'ruler', [], 'c'],
            ['trunk', 'سعة الصندوق', 'Boot space', 'number', 'لتر|L', 'box', [], 'c'],
            ['rims', 'مقاس الجنوط', 'Wheel size', 'number', 'بوصة|in', 'wheel', [], 'cr'],
        ]],
        'colors' => ['الألوان والفرش', 'Colours and upholstery', 'all', [
            ['exterior_color', 'اللون الخارجي', 'Exterior colour', 'select', '', 'palette', ['أبيض' => 'White', 'أسود' => 'Black', 'فضي' => 'Silver', 'رمادي' => 'Grey', 'أحمر' => 'Red', 'أزرق' => 'Blue',
                'بيج' => 'Beige', 'بني' => 'Brown', 'أخضر' => 'Green', 'ذهبي' => 'Gold', 'برتقالي' => 'Orange', 'أصفر' => 'Yellow'], 'fcr'],
            ['interior_color', 'اللون الداخلي', 'Interior colour', 'text', '', 'palette', [], 'r'],
            ['upholstery', 'نوع الفرش', 'Upholstery', 'select', '', 'seat', ['قماش' => 'Fabric', 'جلد' => 'Leather', 'جلد صناعي' => 'Leatherette', 'شمواه' => 'Suede'], 'cr'],
        ]],
        'history' => ['الحالة والتاريخ', 'Condition and history', 'used', [
            ['mileage', 'الممشى', 'Mileage', 'number', 'كم|km', 'road', [], 'tfc'],
            ['owners', 'عدد الملاك السابقين', 'Previous owners', 'number', '', 'user', [], 'c'],
            ['accidents', 'الحوادث', 'Accidents', 'select', '', 'alert', ['بلا حوادث' => 'No accidents', 'حادث بسيط' => 'Minor accident', 'حادث كبير' => 'Major accident'], 'fc'],
            ['service_history', 'سجل الصيانة', 'Service history', 'select', '', 'tool', ['لدى الوكيل' => 'At the dealer', 'خارج الوكيل' => 'Outside the dealer', 'غير معروف' => 'Unknown'], 'c'],
            ['plate', 'نوع اللوحة', 'Plate type', 'select', '', 'hash', ['خصوصي' => 'Private', 'نقل' => 'Transport', 'بلا لوحة' => 'No plate'], ''],
        ]],
        'warranty' => ['الضمان والخدمة', 'Warranty and service', 'all', [
            ['dealer_warranty', 'ضمان الوكيل', 'Dealer warranty', 'bool', '', 'shield', [], 'fc'],
            ['warranty', 'مدة الضمان', 'Warranty term', 'text', '', 'shield', [], 'c'],
            ['service_package', 'باقة الصيانة', 'Service package', 'text', '', 'tool', [], 'c'],
        ]],
    ];

    /** مكتبة المزايا الجاهزة: المجموعة => [الاسم، الإنجليزي، الأيقونة، [مفتاح => [عربي، إنجليزي]]] */
    public const FEATURES = [
        'safety' => ['الأمان', 'Safety', 'shield', [
            'abs' => ['مكابح مانعة للانغلاق ABS', 'ABS brakes'], 'airbags_front' => ['وسائد هوائية أمامية', 'Front airbags'], 'airbags_side' => ['وسائد هوائية جانبية وستائرية', 'Side and curtain airbags'],
            'esc' => ['نظام الثبات الإلكتروني', 'Electronic stability control'], 'hill_start' => ['مساعد صعود المرتفعات', 'Hill start assist'], 'blind_spot' => ['مراقبة النقطة العمياء', 'Blind spot monitor'],
            'lane_assist' => ['مساعد البقاء في المسار', 'Lane keeping assist'], 'aeb' => ['الكبح التلقائي في الطوارئ', 'Automatic emergency braking'], 'adaptive_cruise' => ['مثبت سرعة تكيفي', 'Adaptive cruise control'],
            'rear_camera' => ['كاميرا خلفية', 'Rear camera'], 'camera_360' => ['كاميرا 360°', '360° camera'], 'parking_sensors' => ['حساسات ركن', 'Parking sensors'], 'tpms' => ['مراقبة ضغط الإطارات', 'Tyre pressure monitor'],
            'isofix' => ['مثبتات مقاعد الأطفال ISOFIX', 'ISOFIX child seat anchors'],
        ]],
        'comfort' => ['الراحة', 'Comfort', 'seat', [
            'keyless' => ['دخول وتشغيل بلا مفتاح', 'Keyless entry and start'], 'auto_ac' => ['تكييف أوتوماتيكي', 'Automatic climate control'], 'dual_zone' => ['تكييف بمنطقتين', 'Dual-zone climate'],
            'rear_vents' => ['فتحات تكييف خلفية', 'Rear AC vents'], 'power_seats' => ['مقاعد كهربائية', 'Power seats'], 'seat_memory' => ['ذاكرة المقعد', 'Seat memory'], 'ventilated_seats' => ['مقاعد مبردة', 'Ventilated seats'],
            'heated_seats' => ['مقاعد مدفأة', 'Heated seats'], 'power_tailgate' => ['باب خلفي كهربائي', 'Power tailgate'], 'cruise' => ['مثبت سرعة', 'Cruise control'], 'auto_hold' => ['فرامل يد كهربائية وتثبيت تلقائي', 'Electric parking brake with auto hold'],
            'steering_controls' => ['أزرار تحكم في المقود', 'Steering wheel controls'],
        ]],
        'tech' => ['التقنيات', 'Technology', 'screen', [
            'touchscreen' => ['شاشة لمس', 'Touchscreen'], 'carplay' => ['Apple CarPlay', 'Apple CarPlay'], 'android_auto' => ['Android Auto', 'Android Auto'], 'navigation' => ['ملاحة', 'Navigation'],
            'digital_cluster' => ['عدادات رقمية', 'Digital instrument cluster'], 'wireless_charging' => ['شاحن لاسلكي', 'Wireless charging'], 'bluetooth' => ['بلوتوث', 'Bluetooth'], 'usb' => ['منافذ USB', 'USB ports'],
            'premium_audio' => ['نظام صوتي فاخر', 'Premium sound system'], 'hud' => ['شاشة على الزجاج الأمامي', 'Head-up display'], 'remote_start' => ['تشغيل عن بعد بالتطبيق', 'Remote start from the app'],
        ]],
        'exterior' => ['التجهيزات الخارجية', 'Exterior', 'car', [
            'led_lights' => ['مصابيح LED', 'LED headlights'], 'fog_lights' => ['مصابيح ضباب', 'Fog lights'], 'sunroof' => ['فتحة سقف', 'Sunroof'], 'panoramic' => ['سقف بانورامي', 'Panoramic roof'],
            'alloy_wheels' => ['جنوط ألمنيوم', 'Alloy wheels'], 'roof_rails' => ['قضبان سقف', 'Roof rails'], 'power_mirrors' => ['مرايا كهربائية قابلة للطي', 'Power-folding mirrors'], 'rain_sensor' => ['حساس مطر', 'Rain sensor'],
            'auto_lights' => ['إضاءة تلقائية', 'Automatic lights'], 'tinted' => ['زجاج معتم', 'Tinted glass'], 'spoiler' => ['جناح خلفي', 'Rear spoiler'],
        ]],
    ];

    /** التمويل والعربون وتجربة القيادة الافتراضية */
    public const FINANCE = ['on' => true, 'terms' => [12, 24, 36, 48, 60], 'down' => 20, 'providers' => [
        ['name' => 'مصرف الراجحي', 'rate' => 3.75, 'min_down' => 0, 'max_term' => 60],
        ['name' => 'البنك الأهلي السعودي', 'rate' => 3.95, 'min_down' => 10, 'max_term' => 60],
    ], 'dbr' => 33, 'balloon' => 0];

    /**
     * صفحات المعرض العامة والبيع (TAS-3952): «طلب شراء» بدل السلة للسيارات (request) أو الشراء من السلة (cart)،
     * وملاحظة السعر تحت السعر بلغتين، وحجز موعد الصيانة.
     */
    public const SALE = ['mode' => 'request', 'note' => '', 'note_en' => '', 'service' => false];

    public const SALE_MODES = ['request' => 'طلب شراء أو حجز بعربون', 'cart' => 'الشراء من السلة'];

    public const DEPOSIT = ['on' => true, 'type' => 'amount', 'value' => 2000, 'hold_days' => 3, 'refund' => 'full',
        'policy' => 'يُخصم العربون من سعر السيارة، ويُسترد كاملًا إن لم تتم الصفقة خلال مدة الحجز.'];

    /** التوفر حسب الفرع (#89): مدة النقل بين الفروع، ومدة الطلب من الوكيل للون غير المتوفر، وإظهار العدد للعميل */
    public const STOCK = ['transfer' => '3–5 أيام', 'order' => '6–8 أسابيع', 'counts' => true, 'transfer_on' => true];

    /**
     * ورقة السعر للمعرض (TAS-2942): شريط «مباعة/محجوزة» بنصه بلغتين، وموضعه (مائل، أعلى، منتصف)، وحجمه، وإظهار السعر معه،
     * وإظهار المزايا غير المتاحة افتراضيًا.
     */
    public const SHEET = ['sold' => 'مباعة', 'sold_en' => 'SOLD', 'reserved' => 'محجوزة', 'reserved_en' => 'RESERVED',
        'place' => 'diagonal', 'size' => 'l', 'price' => false, 'off' => true];

    public const SHEET_PLACES = ['diagonal' => 'مائل على الورقة', 'top' => 'أعلى الورقة', 'middle' => 'منتصف الورقة'];

    public const SHEET_SIZES = ['m' => 'كبير', 'l' => 'كبير جدًا', 'xl' => 'يملأ الورقة'];

    /** حالة الورقة المفروضة يدويًا على السيارة (auto = من المخزون والحجوزات) */
    public const SHEET_STATUSES = ['auto' => 'تلقائي', 'none' => 'معروضة للبيع', 'reserved' => 'محجوزة', 'sold' => 'مباعة'];

    public const REFUND = ['full' => 'يُسترد كاملًا', 'partial' => 'يُسترد بعد خصم رسوم', 'none' => 'لا يُسترد'];

    /** بنود تقرير الفحص للمستعملة: الأقسام [العربي، الإنجليزي، البنود {المفتاح: [العربي، الإنجليزي]}] */
    public const INSPECTION = [
        'engine' => ['المحرك وناقل الحركة', 'Engine and gearbox', ['engine_noise' => ['صوت المحرك', 'Engine noise'], 'oil_leak' => ['تسريب الزيت', 'Oil leaks'],
            'cooling' => ['نظام التبريد', 'Cooling system'], 'gearbox' => ['تبديل القير', 'Gear shifting'], 'obd' => ['الفحص الإلكتروني (OBD)', 'OBD scan']]],
        'chassis' => ['الشاصي والتعليق والفرامل', 'Chassis, suspension and brakes', ['chassis' => ['الشاصي', 'Chassis'], 'suspension' => ['نظام التعليق', 'Suspension'],
            'brakes' => ['الفرامل', 'Brakes'], 'steering' => ['التوجيه', 'Steering'], 'exhaust' => ['العادم', 'Exhaust']]],
        'electric' => ['الكهرباء والتكييف', 'Electrics and A/C', ['battery' => ['البطارية', 'Battery'], 'ac' => ['التكييف', 'Air conditioning'],
            'lights' => ['الأنوار', 'Lights'], 'electronics' => ['الشاشة والأنظمة الإلكترونية', 'Screen and electronics']]],
        'cabin' => ['المقصورة', 'Cabin', ['seats' => ['المقاعد', 'Seats'], 'dashboard' => ['لوحة القيادة', 'Dashboard'], 'airbags' => ['الوسائد الهوائية', 'Airbags'],
            'windows' => ['النوافذ والأقفال', 'Windows and locks']]],
        'wheels' => ['الإطارات والزجاج', 'Tyres and glass', ['tyres' => ['الإطارات', 'Tyres'], 'spare' => ['الإطار الاحتياطي', 'Spare tyre'], 'glass' => ['الزجاج', 'Glass']]],
    ];

    /** حالة البند: [العربي، الإنجليزي، وزنه في النسبة] */
    public const ITEM_STATES = ['ok' => ['سليم', 'OK', 1.0], 'note' => ['ملاحظة', 'Note', 0.5], 'fault' => ['عطل', 'Fault', 0.0]];

    /**
     * أجزاء الهيكل في الرسم (منظر علوي، الأمام أعلى): [العربي، الإنجليزي، المسار، مركز الرقم x، y].
     * اليسار في الرسم يسار السيارة (جهة السائق).
     */
    public const PANELS = [
        'front_bumper' => ['الصدام الأمامي', 'Front bumper', 'M70 8H150Q160 8 160 18V30H60V18Q60 8 70 8Z', 110, 19],
        'hood' => ['الكبوت', 'Bonnet', 'M82 34H138Q146 34 146 42V100H74V42Q74 34 82 34Z', 110, 67],
        'fl_fender' => ['الرفرف الأمامي الأيسر', 'Front left wing', 'M40 34H72V100H40Q36 60 40 34Z', 56, 67],
        'fr_fender' => ['الرفرف الأمامي الأيمن', 'Front right wing', 'M180 34H148V100H180Q184 60 180 34Z', 164, 67],
        'fl_door' => ['الباب الأمامي الأيسر', 'Front left door', 'M40 104H72V160H40Z', 56, 132],
        'fr_door' => ['الباب الأمامي الأيمن', 'Front right door', 'M148 104H180V160H148Z', 164, 132],
        'roof' => ['السقف', 'Roof', 'M80 104H140Q146 104 146 110V212Q146 218 140 218H80Q74 218 74 212V110Q74 104 80 104Z', 110, 161],
        'rl_door' => ['الباب الخلفي الأيسر', 'Rear left door', 'M40 164H72V218H40Z', 56, 191],
        'rr_door' => ['الباب الخلفي الأيمن', 'Rear right door', 'M148 164H180V218H148Z', 164, 191],
        'rl_quarter' => ['الرفرف الخلفي الأيسر', 'Rear left quarter', 'M40 222H72V266H42Q36 244 40 222Z', 56, 244],
        'rr_quarter' => ['الرفرف الخلفي الأيمن', 'Rear right quarter', 'M180 222H148V266H178Q184 244 180 222Z', 164, 244],
        'trunk' => ['الشنطة', 'Boot lid', 'M74 222H146V260Q146 266 140 266H80Q74 266 74 260Z', 110, 244],
        'rear_bumper' => ['الصدام الخلفي', 'Rear bumper', 'M60 270H160V282Q160 292 150 292H70Q60 292 60 282Z', 110, 281],
    ];

    /** حالة جزء الهيكل: [العربي، الإنجليزي، الدرجة: 0 أصلي، 1 تجميلي، 2 جوهري] */
    public const PANEL_STATES = ['original' => ['أصلي', 'Original', 0], 'scratch' => ['خدش', 'Scratch', 1], 'dent' => ['انبعاج', 'Dent', 1],
        'respray' => ['رش جزئي', 'Partial respray', 1], 'paint' => ['صبغ كامل', 'Full repaint', 2], 'replaced' => ['مبدّل', 'Replaced', 2]];

    /** هل المنشأة معرض سيارات (نشاط من أنشطة السيارات، أو الإضافة مفعّلة صراحة) */
    public static function on(?Establishment $est): bool
    {
        return $est !== null && Addons::on($est, 'vehicles')
            && ($est->addons !== null || in_array($est->business_kind, self::KINDS, true));
    }

    /** المجموعات الافتراضية بصيغة الحفظ */
    public static function defaultGroups(): array
    {
        $out = [];
        foreach (self::FIELDS as $key => [$label, $en, $for, $fields]) {
            $out[] = ['key' => $key, 'label' => $label, 'label_en' => $en, 'for' => $for, 'hidden' => false, 'fields' => array_map(function ($f) {
                [$unit, $unitEn] = array_pad(explode('|', $f[4]), 2, '');

                return ['key' => $f[0], 'label' => $f[1], 'label_en' => $f[2], 'type' => $f[3], 'unit' => $unit, 'unit_en' => $unitEn, 'icon' => $f[5],
                    'options' => collect($f[6])->map(fn ($e, $a) => ['v' => (string) $a, 'en' => $e])->values()->all(),
                    'top' => str_contains($f[7], 't'), 'filter' => str_contains($f[7], 'f'), 'compare' => str_contains($f[7], 'c'), 'trim' => str_contains($f[7], 'r'), 'hidden' => false];
            }, $fields)];
        }

        return $out;
    }

    public static function settings(?Establishment $est): array
    {
        $s = (array) ($est?->settings['vehicles'] ?? []);

        return [
            'groups' => ! empty($s['groups']) ? $s['groups'] : self::defaultGroups(),
            'features' => array_values((array) ($s['features'] ?? [])),
            'finance' => array_merge(self::FINANCE, (array) ($s['finance'] ?? [])),
            'deposit' => array_merge(self::DEPOSIT, (array) ($s['deposit'] ?? [])),
            'test_drive' => (bool) ($s['test_drive'] ?? true),
            'sale' => array_merge(self::SALE, (array) ($s['sale'] ?? [])),
            'stock' => array_merge(self::STOCK, (array) ($s['stock'] ?? [])),
            'sheet' => array_merge(self::SHEET, (array) ($s['sheet'] ?? [])),
        ];
    }

    /** كل الحقول بمفاتيحها: [key => field + group] */
    public static function fields(?Establishment $est): array
    {
        $out = [];
        foreach (self::settings($est)['groups'] as $g) {
            foreach ($g['fields'] as $f) {
                $out[$f['key']] = $f + ['group' => $g['key']];
            }
        }

        return $out;
    }

    /** مكتبة المزايا بعد إضافات التاجر: [group => [label, label_en, icon, items => [key => [ar, en]]]] */
    public static function featureLibrary(?Establishment $est): array
    {
        $lib = collect(self::FEATURES)->map(fn ($g) => ['label' => $g[0], 'label_en' => $g[1], 'icon' => $g[2], 'items' => $g[3]])->all();
        foreach (self::settings($est)['features'] as $c) {
            if (isset($lib[$c['group'] ?? ''])) {
                $lib[$c['group']]['items'][$c['key']] = [$c['label'], $c['label_en'] ?? ''];
            }
        }

        return $lib;
    }

    /** مفتاح آمن من اسم */
    public static function slug(string $name, string $prefix, array $taken): string
    {
        $base = $prefix.substr(md5($name), 0, 6);
        $key = $base;
        for ($i = 2; in_array($key, $taken, true); $i++) {
            $key = $base.$i;
        }

        return $key;
    }

    /** تنظيف المجموعات والحقول المرسلة من صفحة الإعدادات (المفاتيح القائمة تبقى، والجديدة تُولَّد) */
    public static function cleanGroups(array $rows): array
    {
        $cut = fn ($v, $n) => mb_substr(trim((string) $v), 0, $n);
        $keys = [];
        $groups = [];
        foreach (array_slice(array_values($rows), 0, self::LIMITS['groups']) as $g) {
            $label = $cut($g['label'] ?? '', 40);
            if ($label === '') {
                continue;
            }
            $gk = preg_match('/^[a-z0-9_]{2,30}$/', (string) ($g['key'] ?? '')) && ! in_array($g['key'], $keys, true) ? $g['key'] : self::slug($label, 'g', $keys);
            $keys[] = $gk;
            $fields = [];
            foreach (array_slice(array_values((array) ($g['fields'] ?? [])), 0, self::LIMITS['fields']) as $f) {
                $fl = $cut($f['label'] ?? '', 40);
                if ($fl === '') {
                    continue;
                }
                $fk = preg_match('/^[a-z0-9_]{2,30}$/', (string) ($f['key'] ?? '')) && ! in_array($f['key'], $keys, true) ? $f['key'] : self::slug($gk.$fl, 'f', $keys);
                $keys[] = $fk;
                $type = isset(self::TYPES[$f['type'] ?? '']) ? $f['type'] : 'text';
                // الخيارات من النافذة نصًّا: سطر لكل خيار «عربي | English»
                if (is_string($f['options'] ?? null)) {
                    $f['options'] = array_map(fn ($l) => array_combine(['v', 'en'], array_pad(array_map('trim', explode('|', $l, 2)), 2, '')), preg_split('/\R/u', $f['options']));
                }
                $options = $type === 'select' ? collect((array) ($f['options'] ?? []))->map(fn ($o) => is_array($o) ? ['v' => $cut($o['v'] ?? '', 40), 'en' => $cut($o['en'] ?? '', 40)] : ['v' => $cut($o, 40), 'en' => ''])
                    ->filter(fn ($o) => $o['v'] !== '')->unique('v')->take(self::LIMITS['options'])->values()->all() : [];
                $fields[] = ['key' => $fk, 'label' => $fl, 'label_en' => $cut($f['label_en'] ?? '', 40), 'type' => $type, 'unit' => $cut($f['unit'] ?? '', 15), 'unit_en' => $cut($f['unit_en'] ?? '', 15),
                    'icon' => isset(self::ICONS[$f['icon'] ?? '']) ? $f['icon'] : 'check', 'options' => $options,
                    'top' => ! empty($f['top']), 'filter' => ! empty($f['filter']), 'compare' => ! empty($f['compare']), 'trim' => ! empty($f['trim']), 'hidden' => ! empty($f['hidden'])];
            }
            $groups[] = ['key' => $gk, 'label' => $label, 'label_en' => $cut($g['label_en'] ?? '', 40), 'for' => isset(self::FOR[$g['for'] ?? '']) ? $g['for'] : 'all', 'hidden' => ! empty($g['hidden']), 'fields' => $fields];
        }

        return $groups;
    }

    /** تنظيف قيم السيارة من صفحتها بحسب تعريف الحقول: الأرقام أرقام، والاختيار من خياراته، ونعم/لا قيمة منطقية */
    public static function cleanValues(?Establishment $est, array $values, bool $trimOnly = false): array
    {
        $out = [];
        foreach (self::fields($est) as $key => $f) {
            if ($trimOnly && ! $f['trim']) {
                continue;
            }
            $v = $values[$key] ?? null;
            if ($v === null || $v === '') {
                continue;
            }
            $v = match ($f['type']) {
                'number' => is_numeric($v) ? round((float) $v, 2) + 0 : null,
                'bool' => in_array($v, ['1', 1, true, 'true', 'on'], true) ? true : (in_array($v, ['0', 0, false, 'false'], true) ? false : null),
                'select' => in_array((string) $v, array_column($f['options'], 'v'), true) ? (string) $v : null,
                default => mb_substr(trim((string) $v), 0, 160) ?: null,
            };
            if ($v !== null) {
                $out[$key] = $v;
            }
        }

        return $out;
    }

    /** بيانات السيارة المحفوظة على الصنف بصيغة موحّدة */
    public static function data(?Product $p): array
    {
        $v = (array) ($p?->vehicle ?? []);

        return ['condition' => in_array($v['condition'] ?? null, ['new', 'used'], true) ? $v['condition'] : 'new', 'values' => (array) ($v['values'] ?? []),
            'features' => array_values((array) ($v['features'] ?? [])), 'features_set' => array_key_exists('features', $v), 'photos' => (array) ($v['photos'] ?? [])];
    }

    /** هل الصنف سيارة (له بيانات سيارة) */
    public static function isVehicle(?Product $p): bool
    {
        return $p !== null && ! empty($p->vehicle);
    }

    /** القيمة معروضة بلغة الصفحة مع وحدتها */
    public static function display(array $f, $v): string
    {
        $en = app()->getLocale() === 'en';
        if ($f['type'] === 'bool') {
            return $v ? __('نعم') : __('لا');
        }
        if ($f['type'] === 'select') {
            $o = collect($f['options'])->firstWhere('v', (string) $v);

            return $en && ! empty($o['en']) ? $o['en'] : (string) $v;
        }
        if ($f['type'] === 'number') {
            $unit = $en ? ($f['unit_en'] ?: $f['unit']) : $f['unit'];
            $n = in_array($f['key'], ['year'], true) ? (string) $v : number_format((float) $v, floor((float) $v) == (float) $v ? 0 : 1);

            return trim($n.' '.$unit);
        }

        // النص بلغتين «عربي | English» (مثل خيارات القوائم)
        $parts = array_map('trim', explode('|', (string) $v, 2));

        return $en && ($parts[1] ?? '') !== '' ? $parts[1] : $parts[0];
    }

    public static function label(array $x): string
    {
        return app()->getLocale() === 'en' && ! empty($x['label_en']) ? $x['label_en'] : $x['label'];
    }

    /**
     * ورقة السيارة لصفحة المتجر لمتغير واحد (الفئة واللون): الشارات، وأهم المواصفات، والمجموعات بحقولها، والمزايا بعلامة توفرها.
     * قيم المتغير تتقدم على قيم القالب، ومزايا المتغير (إن حُددت) تحل محل مزايا القالب.
     */
    public static function sheet(Establishment $est, Product $head, ?Product $variant = null): array
    {
        $hd = self::data($head);
        $vd = $variant && $variant->id !== $head->id ? self::data($variant) : null;
        $values = array_merge($hd['values'], $vd['values'] ?? []);
        $features = $vd && $vd['features_set'] ? $vd['features'] : $hd['features'];
        $cond = $hd['condition'];
        $set = self::settings($est);
        $top = [];
        $groups = [];
        foreach ($set['groups'] as $g) {
            if ($g['hidden'] || ($g['for'] !== 'all' && $g['for'] !== $cond)) {
                continue;
            }
            $rows = [];
            foreach ($g['fields'] as $f) {
                if ($f['hidden'] || ! array_key_exists($f['key'], $values)) {
                    continue;
                }
                $row = ['key' => $f['key'], 'label' => self::label($f), 'value' => self::display($f, $values[$f['key']]), 'icon' => $f['icon']];
                $rows[] = $row;
                if ($f['top']) {
                    $top[] = $row;
                }
            }
            if ($rows) {
                $groups[] = ['key' => $g['key'], 'label' => self::label($g), 'rows' => $rows];
            }
        }
        $en = app()->getLocale() === 'en';
        $feat = [];
        // كل مزايا المكتبة التي اختارها التاجر لأي فئة من السيارة تظهر، وغير المتوفر في هذه الفئة مشطوب
        $any = array_unique([...$hd['features'], ...($vd ? $vd['features'] : []), ...$head->variants->flatMap(fn ($v) => self::data($v)['features'])->all()]);
        foreach (self::featureLibrary($est) as $gk => $g) {
            $items = [];
            foreach ($g['items'] as $k => [$ar, $enLabel]) {
                if (in_array($k, $any, true) || in_array($k, $features, true)) {
                    $items[] = ['key' => $k, 'label' => $en && $enLabel ? $enLabel : $ar, 'on' => in_array($k, $features, true)];
                }
            }
            if ($items) {
                $feat[] = ['key' => $gk, 'label' => $en && $g['label_en'] ? $g['label_en'] : $g['label'], 'icon' => $g['icon'], 'items' => $items];
            }
        }
        $badges = array_values(array_filter([
            __(self::CONDITIONS[$cond]),
            ! empty($values['dealer_warranty']) ? __('ضمان الوكيل') : null,
            ($values['origin'] ?? null) === 'سعودي' ? __('وارد سعودي') : null,
            ($values['accidents'] ?? null) === 'بلا حوادث' ? __('بلا حوادث') : null,
            $cond === 'used' && ($ins = self::inspection($head))['on'] && self::inspectionScore($ins) !== null ? __('مفحوصة :n%', ['n' => self::inspectionScore($ins)]) : null,
        ]));

        return ['condition' => $cond, 'badges' => $badges, 'top' => array_slice($top, 0, 8), 'groups' => $groups, 'features' => $feat];
    }

    /**
     * حالة السيارة على ورقة السعر: المفروضة يدويًا على السيارة، وإلا من مخزون المتغير (أو كل المتغيرات):
     * متاحة أو في الطريق = معروضة (null)، وكلها محجوزة بعربون = reserved، ولا مخزون وبيعت قطعة منها = sold.
     */
    /**
     * أهم المواصفات على بطاقة السيارة في المتجر (TAS-3952): أول أربعة حقول «أعلى الصفحة» بأيقوناتها (السنة، والوقود، والقير، والمقاعد…)
     * من قيم السيارة نفسها، فلا تتغير بين ألوانها.
     *
     * @return list<array{icon:string, label:string, value:string}>
     */
    public static function cardSpecs(Establishment $est, Product $head): array
    {
        $d = self::data($head);
        $out = [];
        foreach (self::settings($est)['groups'] as $g) {
            if ($g['hidden'] || ($g['for'] !== 'all' && $g['for'] !== $d['condition'])) {
                continue;
            }
            foreach ($g['fields'] as $f) {
                if ($f['top'] && ! $f['hidden'] && array_key_exists($f['key'], $d['values']) && count($out) < 4) {
                    $out[] = ['icon' => $f['icon'], 'label' => self::label($f), 'value' => self::display($f, $d['values'][$f['key']])];
                }
            }
        }

        return $out;
    }

    public static function sheetStatus(Product $car, ?Product $variant = null, bool $manual = true): ?string
    {
        $forced = $manual ? (string) ($car->vehicle['sheet_status'] ?? 'auto') : 'auto';
        if ($forced !== 'auto' && isset(self::SHEET_STATUSES[$forced])) {
            return $forced === 'none' ? null : $forced;
        }
        $ids = $variant && $variant->id !== $car->id ? [$variant->id] : ($car->variants->pluck('id')->all() ?: [$car->id]);
        $units = array_filter(self::units($car), fn ($u) => in_array($u['variant'], $ids, true));
        if (array_filter($units, fn ($u) => $u['state'] !== 'reserved')) {
            return null;
        }
        if ($units) {
            return 'reserved';
        }

        return SerialNumber::whereIn('product_id', $ids)->where('status', 'sold')->exists() ? 'sold' : null;
    }

    /** قيم خيارات المتغير «أبيض · Lux» بترتيب خيارات القالب (MySQL يعيد ترتيب مفاتيح JSON) */
    public static function variantLabel(Product $car, Product $variant): string
    {
        $vals = (array) $variant->variant_values;
        $names = collect((array) $car->variant_options)->pluck('name')->all();

        return implode(' · ', array_filter(array_map(fn ($n) => (string) ($vals[$n] ?? ''), array_unique([...$names, ...array_keys($vals)]))));
    }

    /**
     * بيانات ورقة السعر لمتغير واحد (اللون والفئة) بلغة الصفحة الحالية: الاسم، والصورة، والسعر قبل الضريبة وبعدها،
     * ورابط المتجر، والمواصفات بمجموعات القالب، والمزايا بحالة توفرها، ورقم الهيكل والممشى للمستعملة، والحالة وشريطها.
     */
    public static function priceSheet(Establishment $est, Product $car, ?Product $variant = null, ?bool $showOff = null): array
    {
        $car->loadMissing(['brand:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);
        $variant ??= $car->variants->sortBy('price')->first();
        $variant?->setRelation('parent', $car);
        $item = $variant ?? $car;
        $set = self::settings($est)['sheet'];
        $sheet = self::sheet($est, $car, $variant);
        $en = app()->getLocale() === 'en';
        $values = array_merge(self::data($car)['values'], $variant ? self::data($variant)['values'] : []);

        $price = (float) $item->price;
        $tax = Tax::forSale($item, $est);
        $calc = Pricing::line(1, $price, 0, (float) $tax['vat_rate'], (bool) $est->prices_include_vat);
        $store = OnlineStore::where('establishment_id', $est->id)->orderByDesc('is_active')->orderBy('id')->first();
        $url = $store ? StoreDomain::route('store.product', [$store->slug, $car->public_id]).($variant ? '?v='.$variant->public_id : '') : null;
        $cover = $item->coverPath() ?: $car->coverPath();
        $status = self::sheetStatus($car, $variant);
        $serial = $sheet['condition'] === 'used' ? (collect(self::units($car))->firstWhere('variant', $item->id)['serial'] ?? null) : null;
        $features = collect($sheet['features'])->map(fn ($g) => array_merge($g, ['items' => array_values(array_filter($g['items'], fn ($i) => $i['on'] || ($showOff ?? (bool) $set['off'])))]))
            ->filter(fn ($g) => $g['items'])->values()->all();
        $variantLabel = $variant ? self::variantLabel($car, $variant) : '';

        return [
            'name' => trim(($car->brand?->name && ! str_contains($car->label(), $car->brand->name) && ! str_contains((string) $car->name, $car->brand->name) ? $car->brand->name.' ' : '').$car->label()),
            'variant' => $variantLabel,
            'year' => isset($values['year']) ? (string) $values['year'] : null,
            'condition' => $sheet['condition'],
            'badges' => $sheet['badges'],
            'photo' => $cover ? route('products.image', basename($cover)) : null,
            'net' => round($calc['unit_price'], 2),
            'total' => $calc['line_total'],
            'vat_rate' => (float) $tax['vat_rate'],
            'url' => $url,
            'qr' => $url ? \App\Support\Barcode::qrDataUri($url, 220) : null,
            'groups' => $sheet['groups'],
            'features' => $features,
            'serial' => $serial,
            'mileage' => $sheet['condition'] === 'used' && isset($values['mileage']) ? self::display(self::fields($est)['mileage'] ?? ['type' => 'number', 'key' => 'mileage', 'unit' => 'كم', 'unit_en' => 'km'], $values['mileage']) : null,
            'status' => $status,
            'banner' => $status ? ($en ? ($set[$status.'_en'] ?: $set[$status]) : ($set[$status] ?: $set[$status.'_en'])) : null,
            'place' => $set['place'],
            'size' => $set['size'],
            'show_price' => ! $status || (bool) $set['price'],
        ];
    }

    /** تصنيف صور السيارة: {اسم الملف: التصنيف}، وما لم يُصنَّف «خارجية» */
    public static function photoCats(Product $head): array
    {
        return array_filter(self::data($head)['photos'], fn ($c) => isset(self::PHOTO_CATS[$c]));
    }

    /** حقول القالب المعلَّمة «فلتر» (الظاهرة في مجموعة ظاهرة) */
    public static function filterFields(?Establishment $est): array
    {
        $out = [];
        foreach (self::settings($est)['groups'] as $g) {
            foreach ($g['hidden'] ? [] : $g['fields'] as $f) {
                if ($f['filter'] && ! $f['hidden']) {
                    $out[$f['key']] = $f;
                }
            }
        }

        return $out;
    }

    /**
     * قيم فلاتر المواصفات لكل سيارة: {معرّف السيارة: {الحقل: [القيم]}}، من قيم السيارة وقيم كل فئة (تطابق السيارة إن طابقتها أي فئة).
     * القيمة نص (الاختيار والنص، ونعم/لا 1|0) أو رقم للحقول الرقمية.
     */
    public static function filterValues(Establishment $est, array $headIds): array
    {
        $fields = self::filterFields($est);
        if (! $fields || ! $headIds) {
            return [];
        }
        $rows = Product::withTemplates()->where('establishment_id', $est->id)->whereNotNull('vehicle')
            ->where(fn ($q) => $q->whereIn('id', $headIds)->orWhereIn('parent_id', $headIds))->get(['id', 'parent_id', 'vehicle']);
        $out = [];
        foreach ($rows->whereNull('parent_id') as $h) {
            $hv = self::data($h)['values'];
            $sets = [$hv, ...$rows->where('parent_id', $h->id)->map(fn ($v) => array_merge($hv, self::data($v)['values']))->values()->all()];
            foreach ($fields as $k => $f) {
                $vals = [];
                foreach ($sets as $vs) {
                    if (($vs[$k] ?? null) === null || $vs[$k] === '') {
                        continue;
                    }
                    $vals[] = $f['type'] === 'number' ? (float) $vs[$k] : ($f['type'] === 'bool' ? ($vs[$k] ? '1' : '0') : (string) $vs[$k]);
                }
                if ($vals) {
                    $out[$h->id][$k] = array_values(array_unique($vals, SORT_REGULAR));
                }
            }
        }

        return $out;
    }

    /**
     * فلاتر المواصفات من البطاقات (لكل بطاقة specs = قيمها): القيم بأعدادها للنص والاختيار ونعم/لا (قيمتان فأكثر)،
     * ومدى للأرقام (الأدنى أقل من الأعلى). {الحقل: {label, type, values: {القيمة: [المعروض، العدد]}}} أو {label, type: number, min, max, unit}
     */
    public static function specFacets(?Establishment $est, Collection $tiles): array
    {
        $out = [];
        foreach (self::filterFields($est) as $k => $f) {
            $have = $tiles->filter(fn ($t) => ! empty($t['specs'][$k]));
            if ($have->isEmpty()) {
                continue;
            }
            if ($f['type'] === 'number') {
                $all = $have->flatMap(fn ($t) => $t['specs'][$k]);
                if ($all->min() < $all->max()) {
                    $out[$k] = ['label' => self::label($f), 'type' => 'number', 'min' => (float) floor($all->min()), 'max' => (float) ceil($all->max()),
                        'unit' => app()->getLocale() === 'en' ? ($f['unit_en'] ?: $f['unit']) : $f['unit']];
                }

                continue;
            }
            $counts = [];
            foreach ($have as $t) {
                foreach ($t['specs'][$k] as $v) {
                    $counts[$v] = ($counts[$v] ?? 0) + 1;
                }
            }
            if (count($counts) > 1) {
                // ترتيب الخيارات كما في القالب، والنص أبجديًا
                $order = array_flip(array_column($f['options'], 'v'));
                uksort($counts, fn ($a, $b) => [$order[$a] ?? PHP_INT_MAX, (string) $a] <=> [$order[$b] ?? PHP_INT_MAX, (string) $b]);
                $out[$k] = ['label' => self::label($f), 'type' => $f['type'], 'values' => collect($counts)->map(fn ($n, $v) => [self::display($f, $f['type'] === 'bool' ? (bool) $v : $v), $n])->all()];
            }
        }

        return $out;
    }

    /** هل تطابق قيم البطاقة فلاتر المواصفات المختارة {الحقل: [القيم]} أو {الحقل: {min, max}} */
    public static function specMatch(array $specs, array $chosen): bool
    {
        foreach ($chosen as $k => $c) {
            $vals = $specs[$k] ?? [];
            $range = array_key_exists('min', $c) || array_key_exists('max', $c);
            $ok = $range
                ? collect($vals)->contains(fn ($v) => (($c['min'] ?? null) === null || $v >= $c['min']) && (($c['max'] ?? null) === null || $v <= $c['max']))
                : array_intersect(array_map('strval', $vals), $c) !== [];
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * تقرير الفحص المحفوظ في products.vehicle.inspection بصيغة موحّدة:
     * {on: يظهر في المتجر, date, by: جهة الفحص, note, items: {بند: {s: ok|note|fault, n}}, body: {جزء: {s, n, p: صورة العيب}}}.
     */
    public static function inspection(?Product $p): array
    {
        $i = (array) (((array) ($p?->vehicle ?? []))['inspection'] ?? []);

        return ['on' => (bool) ($i['on'] ?? true), 'date' => $i['date'] ?? null, 'by' => (string) ($i['by'] ?? ''), 'note' => (string) ($i['note'] ?? ''),
            'items' => (array) ($i['items'] ?? []), 'body' => (array) ($i['body'] ?? [])];
    }

    /** ينظف مدخلات الفحص: البنود والأجزاء المعروفة بحالاتها فقط، وصورة العيب من صور السيارة نفسها */
    public static function cleanInspection(array $in, array $photoFiles): array
    {
        $keys = collect(self::INSPECTION)->flatMap(fn ($s) => array_keys($s[2]))->all();
        $txt = fn ($v, $max) => mb_substr(trim((string) $v), 0, $max);
        $items = [];
        foreach ((array) ($in['items'] ?? []) as $k => $row) {
            $s = is_array($row) ? ($row['s'] ?? null) : $row;
            if (in_array($k, $keys, true) && isset(self::ITEM_STATES[$s])) {
                $items[$k] = array_filter(['s' => $s, 'n' => $txt($row['n'] ?? '', 120)], fn ($v) => $v !== '');
            }
        }
        $body = [];
        foreach ((array) ($in['body'] ?? []) as $k => $row) {
            $s = is_array($row) ? ($row['s'] ?? null) : $row;
            if (isset(self::PANELS[$k], self::PANEL_STATES[$s])) {
                $photo = is_array($row) && in_array($row['p'] ?? null, $photoFiles, true) ? $row['p'] : '';
                $body[$k] = array_filter(['s' => $s, 'n' => $s === 'original' ? '' : $txt($row['n'] ?? '', 120), 'p' => $s === 'original' ? '' : $photo], fn ($v) => $v !== '');
            }
        }
        $date = $in['date'] ?? null;

        return ['on' => filter_var($in['on'] ?? true, FILTER_VALIDATE_BOOLEAN), 'date' => is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null,
            'by' => $txt($in['by'] ?? '', 80), 'note' => $txt($in['note'] ?? '', 500), 'items' => $items, 'body' => $body];
    }

    /** نسبة الحالة من 100: البند السليم 1 والملاحظة نصف والعطل صفر، والجزء الأصلي 1 والتجميلي نصف والجوهري صفر؛ وnull بلا بنود */
    public static function inspectionScore(array $i): ?int
    {
        $w = [...array_map(fn ($r) => self::ITEM_STATES[$r['s']][2], $i['items']), ...array_map(fn ($r) => [1.0, 0.5, 0.0][self::PANEL_STATES[$r['s']][2]], $i['body'])];

        return $w ? (int) round(array_sum($w) / count($w) * 100) : null;
    }

    /** وصف النسبة */
    public static function scoreLabel(int $score): string
    {
        return __(match (true) { $score >= 90 => 'حالة ممتازة', $score >= 75 => 'حالة جيدة جدًا', $score >= 60 => 'حالة جيدة', default => 'تحتاج إلى عناية' });
    }

    /**
     * تقرير الفحص للعرض (المتجر والطباعة) بلغة الصفحة: النسبة ووصفها، والأقسام ببنودها المفحوصة، والعيوب مرقّمة
     * (أجزاء الهيكل غير الأصلية ثم البنود التي فيها ملاحظة أو عطل)؛ وnull للجديدة أو بلا بنود أو مخفي عن المتجر.
     */
    public static function inspectionReport(Product $car, bool $public = true): ?array
    {
        $i = self::inspection($car);
        $score = self::inspectionScore($i);
        if ($score === null || self::data($car)['condition'] !== 'used' || ($public && ! $i['on'])) {
            return null;
        }
        $en = app()->getLocale() === 'en';
        $l = fn (array $x) => $en ? $x[1] : $x[0];
        $photos = collect(self::photos($car))->keyBy('file');
        $defects = [];
        $body = [];
        foreach (self::PANELS as $k => $pn) {
            $r = $i['body'][$k] ?? null;
            $grade = $r ? self::PANEL_STATES[$r['s']][2] : null;
            $body[$k] = ['grade' => $grade, 'n' => null];
            if ($grade) {
                $defects[] = ['label' => $l($pn), 'state' => $l(self::PANEL_STATES[$r['s']]), 'grade' => $grade, 'note' => $r['n'] ?? null, 'photo' => isset($r['p']) ? ($photos[$r['p']]['url'] ?? null) : null];
                $body[$k]['n'] = count($defects);
            }
        }
        $sections = [];
        foreach (self::INSPECTION as $sk => [$ar, $enL, $items]) {
            $rows = [];
            foreach ($items as $k => $it) {
                if ($r = $i['items'][$k] ?? null) {
                    $rows[] = ['label' => $l($it), 's' => $r['s'], 'state' => $l(self::ITEM_STATES[$r['s']]), 'note' => $r['n'] ?? null];
                    if ($r['s'] !== 'ok') {
                        $defects[] = ['label' => $l($it), 'state' => $l(self::ITEM_STATES[$r['s']]), 'grade' => $r['s'] === 'fault' ? 2 : 1, 'note' => $r['n'] ?? null, 'photo' => null];
                    }
                }
            }
            if ($rows) {
                $sections[] = ['key' => $sk, 'label' => $en ? $enL : $ar, 'rows' => $rows, 'ok' => collect($rows)->where('s', 'ok')->count()];
            }
        }

        return ['score' => $score, 'label' => self::scoreLabel($score), 'date' => $i['date'], 'by' => $i['by'], 'note' => $i['note'],
            'points' => count($i['items']) + count($i['body']), 'body' => $body, 'defects' => $defects, 'sections' => $sections];
    }

    /** التمويل للعرض في المتجر: الجهات والمدد والدفعة الأولى الافتراضية، وnull حين يوقفه التاجر أو لا جهات */
    public static function finance(Establishment $est): ?array
    {
        $f = self::settings($est)['finance'];
        $providers = array_values(array_filter((array) $f['providers'], fn ($p) => ! empty($p['name'])));

        return ! empty($f['on']) && $providers ? ['terms' => array_values(array_map('intval', (array) $f['terms'])), 'down' => (float) $f['down'], 'providers' => $providers,
            'dbr' => (float) $f['dbr'], 'balloon' => (float) $f['balloon']] : null;
    }

    /**
     * جهة تمويل نظيفة للحفظ من الإعدادات أو المساعد: الاسم بلغتين والنسبة وأقل دفعة وأطول مدة،
     * ومزايا العرض بلغتين (TAS-3952) سطر لكل ميزة، حتى 5 مزايا.
     */
    public static function provider(array $p): array
    {
        $perks = fn ($v) => collect(is_array($v) ? $v : preg_split('/\R/u', (string) $v))->map(fn ($l) => mb_substr(trim((string) $l), 0, 80))->filter()->take(5)->values()->all();

        return ['name' => trim((string) $p['name']), 'name_en' => mb_substr(trim((string) ($p['name_en'] ?? '')), 0, 60), 'rate' => round((float) ($p['rate'] ?? 0), 2), 'min_down' => round((float) ($p['min_down'] ?? 0), 2), 'max_term' => (int) ($p['max_term'] ?? 60) ?: 60,
            'perks' => $perks($p['perks'] ?? []), 'perks_en' => $perks($p['perks_en'] ?? [])];
    }

    /** اسم جهة التمويل بلغة الصفحة */
    public static function providerName(array $p): string
    {
        return app()->getLocale() === 'en' && filled($p['name_en'] ?? null) ? $p['name_en'] : (string) $p['name'];
    }

    /** مزايا عرض التمويل بلغة الصفحة، وتسقط إلى العربية */
    public static function perks(array $p): array
    {
        return app()->getLocale() === 'en' && ! empty($p['perks_en']) ? $p['perks_en'] : (array) ($p['perks'] ?? []);
    }

    /** وضع بيع السيارات في المتجر: «طلب شراء» (الافتراضي) أو السلة */
    public static function requestMode(?Establishment $est): bool
    {
        return self::settings($est)['sale']['mode'] !== 'cart';
    }

    /** ملاحظة السعر بلغة الصفحة، وتسقط إلى العربية */
    public static function priceNote(?Establishment $est): string
    {
        $s = self::settings($est)['sale'];

        return trim((string) (app()->getLocale() === 'en' && filled($s['note_en']) ? $s['note_en'] : $s['note']));
    }

    /**
     * القسط الشهري بالمرابحة (النسبة السنوية الثابتة): (السعر − الدفعة) × (1 + النسبة × السنوات) ÷ الأشهر.
     * تقدير للعميل، والقرار النهائي لجهة التمويل.
     */
    public static function monthly(float $price, float $down, float $rate, int $months, float $balloon = 0): float
    {
        if ($months <= 0) {
            return 0.0;
        }
        $principal = max(0, $price - $down);

        // الدفعة الأخيرة (TAS-3952) تُدفع في آخر المدة فتُطرح من الأقساط، والربح على المبلغ الممول كله
        return round(max(0, $principal * (1 + $rate / 100 * $months / 12) - $balloon) / $months, 2);
    }

    /**
     * أقصى سعر سيارة يناسب الراتب (TAS-3952): القسط لا يتجاوز نسبة الاستقطاع من الراتب بعد الالتزامات.
     * القسط = (السعر × (1 − الدفعة%) × (1 + النسبة × السنوات) − السعر × الأخيرة%) ÷ الأشهر.
     */
    public static function maxPrice(float $salary, float $obligations, float $dbr, float $downPct, float $balloonPct, float $rate, int $months): float
    {
        $room = $salary * $dbr / 100 - $obligations;
        $factor = (1 - $downPct / 100) * (1 + $rate / 100 * $months / 12) - $balloonPct / 100;
        if ($room <= 0 || $months <= 0 || $factor <= 0) {
            return 0.0;
        }

        return floor($room * $months / $factor);
    }

    /** العربون للعرض: المبلغ من السعر، ومدة الحجز، وسياسة الاسترداد، وnull حين يوقفه التاجر */
    public static function deposit(Establishment $est, float $price): ?array
    {
        $d = self::settings($est)['deposit'];
        if (empty($d['on']) || (float) $d['value'] <= 0) {
            return null;
        }
        $amount = $d['type'] === 'percent' ? round($price * min(100, (float) $d['value']) / 100, 2) : (float) $d['value'];

        return ['amount' => min($amount, $price), 'type' => $d['type'], 'value' => (float) $d['value'], 'hold_days' => (int) $d['hold_days'],
            'refund' => $d['refund'], 'policy' => (string) ($d['policy'] ?? '')];
    }

    /**
     * الفئات: المتغيرات مجمّعة بقيم خياراتها غير اللون (خيار صور الألوان، أو الخيار الذي اسمه «اللون»).
     * @return Collection<string, array{label:string, ids:list<int>, colors:list<string>, values:array, features:?array, price:float}>
     */
    public static function trims(Product $car): Collection
    {
        $colour = self::colourOption($car);

        // بترتيب خيارات القالب (MySQL يعيد ترتيب مفاتيح JSON)
        $names = array_values(array_filter(collect((array) $car->variant_options)->pluck('name')->all(), fn ($n) => $n !== $colour));

        return $car->variants->groupBy(function ($v) use ($names) {
            $vals = array_values(array_filter(array_map(fn ($n) => ((array) $v->variant_values)[$n] ?? null, $names), fn ($x) => $x !== null && $x !== ''));

            return $vals ? implode(' · ', $vals) : __('الفئة الأساسية');
        })->map(fn ($g, $label) => [
            'label' => (string) $label,
            'ids' => $g->pluck('id')->all(),
            'colors' => $colour ? $g->map(fn ($v) => ((array) $v->variant_values)[$colour] ?? null)->filter()->unique()->values()->all() : [],
            'values' => self::data($g->first())['values'],
            'features' => self::data($g->first())['features_set'] ? self::data($g->first())['features'] : null,
            'price' => (float) $g->min('price'),
        ])->mapWithKeys(fn ($t) => [md5($t['label']) => $t]);
    }

    /** اسم خيار اللون في متغيرات السيارة: خيار صور الألوان، أو الخيار الذي اسمه «اللون» */
    public static function colourOption(Product $car): ?string
    {
        return $car->option_images['option'] ?? collect((array) $car->variant_options)->pluck('name')->first(fn ($n) => preg_match('/لون|colou?r/iu', (string) $n));
    }

    /** كل صور السيارة: الرئيسية والمعرض وصور كل لون، ولكل صورة تصنيفها ولونها */
    public static function photos(Product $car): array
    {
        $cats = self::data($car)['photos'];
        $out = [];
        $add = function ($path, $colour) use (&$out, $cats) {
            $file = basename((string) $path);
            if ($path && ! isset($out[$file])) {
                $out[$file] = ['file' => $file, 'url' => route('products.thumb', $file), 'colour' => $colour, 'cat' => $cats[$file] ?? 'ext'];
            }
        };
        $add($car->image_path, null);
        foreach ((array) ($car->gallery ?? []) as $p) {
            $add($p, null);
        }
        foreach ((array) ($car->option_images['values'] ?? []) as $colour => $paths) {
            foreach ((array) $paths as $p) {
                $add($p, (string) $colour);
            }
        }

        return array_values($out);
    }

    /**
     * معاينة 360° (TAS-3021 المرحلة 2): دوران خارجي من لقطات متتالية حول السيارة، وبانوراما داخلية من صورة 2:1.
     * لكل لون مجموعته (المفتاح '' = لكل الألوان). دقة أعلى من صور الصنف (800)، وتُخدم من مسار صور الصنف نفسه.
     */
    public const VIEW360 = ['frames_min' => 8, 'frames_max' => 72, 'frame_px' => 1280, 'pano_px' => 6144, 'pano_kb' => 25600, 'frame_kb' => 8192, 'ratio' => [1.8, 2.2]];

    /** @return array{spin: array<string, list<string>>, pano: array<string, string>} المسارات المخزنة */
    public static function view360(Product $car): array
    {
        $v = (array) (((array) ($car->vehicle ?? []))['view360'] ?? []);

        return ['spin' => array_filter(array_map(fn ($l) => array_values(array_filter((array) $l, 'is_string')), (array) ($v['spin'] ?? []))),
            'pano' => array_filter((array) ($v['pano'] ?? []), 'is_string')];
    }

    /** كل مسارات صور المعاينة (لخدمتها من مسار صور الصنف) */
    public static function view360Paths(Product $car): array
    {
        $v = self::view360($car);

        return [...array_merge([], ...array_values($v['spin'])), ...array_values($v['pano'])];
    }

    /** ألوان السيارة من متغيراتها (لاختيار مجموعة المعاينة لكل لون) */
    public static function colours(Product $car): array
    {
        $opt = self::colourOption($car);

        return $opt ? $car->variants->map(fn ($v) => ((array) $v->variant_values)[$opt] ?? null)->filter()->unique()->values()->all() : [];
    }

    /** تبويبات معرض صفحة السيارة بترتيبها: تصنيفات الصور، والدوران بعد الخارجية، والبانوراما بعد الداخلية */
    public static function galleryCats(): array
    {
        $out = [];
        foreach (self::PHOTO_CATS as $k => $l) {
            $out[$k] = __($l);
            if ($k === 'ext') {
                $out['spin'] = __('360° خارجي');
            }
            if ($k === 'int') {
                $out['pano'] = __('360° داخلي');
            }
        }

        return $out;
    }

    /** المعاينة لصفحة المتجر: الدوران المكتمل (frames_min لقطة على الأقل) والبانوراما، روابط لكل لون، أو null */
    public static function view360Urls(Product $car): ?array
    {
        $v = self::view360($car);
        $url = fn ($p) => route('products.image', basename($p));
        $spin = array_map(fn ($l) => array_map($url, $l), array_filter($v['spin'], fn ($l) => count($l) >= self::VIEW360['frames_min']));
        $pano = array_map($url, $v['pano']);

        return $spin || $pano ? ['spin' => (object) $spin, 'pano' => (object) $pano, 'colour' => self::colourOption($car)] : null;
    }

    /** حدود صفحة العرض (TAS-3021) */
    public const SHOWCASE = ['sections' => 8, 'tagline' => 120, 'intro' => 300, 'title' => 60, 'text' => 500, 'brochure_kb' => 20480];

    /**
     * صفحة العرض للسيارة (TAS-3021) على القالب في vehicle.showcase: {on, tagline, intro, hero: ملف صورة من صور السيارة,
     * sections: [{photo, title, text}], brochure: مسار PDF على القرص المحلي، brochure_name}.
     */
    public static function showcase(?Product $car): array
    {
        $s = (array) (((array) ($car?->vehicle ?? []))['showcase'] ?? []);

        return ['on' => (bool) ($s['on'] ?? false), 'tagline' => (string) ($s['tagline'] ?? ''), 'intro' => (string) ($s['intro'] ?? ''),
            'hero' => $s['hero'] ?? null, 'sections' => array_values(array_filter((array) ($s['sections'] ?? []), 'is_array')),
            'brochure' => $s['brochure'] ?? null, 'brochure_name' => $s['brochure_name'] ?? null];
    }

    /** السعر شاملًا الضريبة كما يدفعه العميل */
    public static function gross(Establishment $est, Product $item): float
    {
        $tax = Tax::forSale($item, $est);

        return (float) Pricing::line(1, (float) $item->price, 0, (float) $tax['vat_rate'], (bool) $est->prices_include_vat)['line_total'];
    }

    /**
     * صفحة العرض في المتجر: الواجهة والأقسام بروابط صورها (ما حُذف من صور السيارة يسقط)، و«يبدأ من» شاملًا الضريبة،
     * وبطاقات الفئات (المعروضة فقط) بأبرز مزاياها، وجدول المقارنة بينها. null إن لم يفعّلها التاجر.
     *
     * @param  list<int>  $visible  المتغيرات المعروضة في المتجر
     */
    public static function showcaseView(Establishment $est, Product $car, array $visible): ?array
    {
        $s = self::showcase($car);
        if (! $s['on']) {
            return null;
        }
        $files = collect(self::photos($car))->pluck('file')->flip();
        $img = fn ($f) => $f && $files->has($f) ? route('products.image', $f) : null;
        $items = $car->variants->whereIn('id', $visible);
        $items = $items->isEmpty() ? collect([$car]) : $items;
        $from = $items->map(fn ($v) => self::gross($est, $v))->min();

        $trims = [];
        $prev = null;
        foreach (self::trims($car) as $t) {
            $ids = array_values(array_intersect($t['ids'], $visible));
            if (! $ids) {
                continue;
            }
            $first = $car->variants->whereIn('id', $ids)->sortBy('price')->first();
            $sheet = self::sheet($est, $car, $first);
            $on = collect($sheet['features'])->flatMap(fn ($g) => collect($g['items'])->where('on', true)->pluck('label', 'key'))->all();
            // أبرز المزايا: ما زاد على الفئة السابقة، وللأولى أول مزاياها
            $extra = $prev === null ? $on : array_diff_key($on, $prev['on']);
            $trims[] = ['label' => $t['label'], 'id' => $first->id, 'from' => $ids ? $car->variants->whereIn('id', $ids)->map(fn ($v) => self::gross($est, $v))->min() : null,
                'colors' => $t['colors'], 'plus' => $prev['label'] ?? null, 'highlights' => array_slice(array_values($extra), 0, 6), 'on' => $on,
                'specs' => collect($sheet['groups'])->flatMap(fn ($g) => collect($g['rows'])->mapWithKeys(fn ($r) => [$r['key'] => [$g['label'], $r['label'], $r['value']]]))->all()];
            $prev = end($trims);
        }
        // جدول المقارنة: كل المواصفات والمزايا بترتيبها، وdiff = تختلف بين الفئات
        $compare = ['specs' => [], 'features' => []];
        if (count($trims) > 1) {
            foreach ($trims as $t) {
                foreach ($t['specs'] as $k => [$g, $l]) {
                    $compare['specs'][$k] ??= ['group' => $g, 'label' => $l];
                }
                foreach ($t['on'] as $k => $l) {
                    $compare['features'][$k] ??= ['label' => $l];
                }
            }
            foreach ($compare['specs'] as $k => &$row) {
                $row['values'] = array_map(fn ($t) => $t['specs'][$k][2] ?? null, $trims);
                $row['diff'] = count(array_unique(array_map('strval', $row['values']))) > 1;
            }
            foreach ($compare['features'] as $k => &$row) {
                $row['values'] = array_map(fn ($t) => isset($t['on'][$k]), $trims);
                $row['diff'] = count(array_unique($row['values'])) > 1;
            }
            unset($row);
        }

        return [
            'tagline' => $s['tagline'], 'intro' => $s['intro'], 'from' => $from,
            'hero' => $img($s['hero']) ?? ($car->coverPath() ? route('products.image', basename($car->coverPath())) : null),
            'sections' => array_values(array_filter(array_map(fn ($x) => ['photo' => $img($x['photo'] ?? null), 'title' => (string) ($x['title'] ?? ''), 'text' => (string) ($x['text'] ?? '')], $s['sections']),
                fn ($x) => $x['title'] !== '' || $x['photo'])),
            'brochure' => (bool) $s['brochure'],
            'trims' => array_map(fn ($t) => array_diff_key($t, ['on' => 1, 'specs' => 1]), $trims),
            'compare' => ['specs' => array_values($compare['specs']), 'features' => array_values($compare['features'])],
        ];
    }

    /**
     * مخزون السيارة برقم الهيكل (#89): كل قطعة في المخزون أو في الطريق، بمتغيرها (اللون والفئة) وفرعها وحالتها.
     * المنقولة تُحسب على فرع الوصول. الحالة: available | reserved | transit.
     *
     * @return list<array{id:int, serial:string, variant:int, branch:?int, state:string, until:?string, order:?int, days:?int, received:?string}>
     */
    public static function units(Product $car): array
    {
        $ids = $car->variants->pluck('id')->all() ?: [$car->id];
        $rows = SerialNumber::with('location:id,branch_id')->whereIn('product_id', $ids)->whereIn('status', ['in_stock', 'in_transit'])
            ->orderBy('received_on')->orderBy('id')->get();
        // فرع الوصول للمنقولة: من آخر خروج لها على تحويل مخزون
        $transit = $rows->where('status', 'in_transit')->pluck('id')->all();
        $to = $transit ? \App\Models\SerialMove::query()->join('stock_movements', 'stock_movements.id', '=', 'serial_moves.stock_movement_id')
            ->whereIn('serial_moves.serial_number_id', $transit)->where('serial_moves.direction', -1)
            ->where('stock_movements.source_type', (new StockTransfer)->getMorphClass())
            ->orderBy('serial_moves.id')->pluck('stock_movements.source_id', 'serial_moves.serial_number_id') : collect();
        $dest = $to->isNotEmpty() ? StockTransfer::with('toLocation:id,branch_id')->whereIn('id', $to->unique()->values())->get()->mapWithKeys(fn ($t) => [$t->id => $t->toLocation?->branch_id]) : collect();
        $today = now(config('app.display_timezone'))->startOfDay();

        return $rows->map(fn (SerialNumber $s) => [
            'id' => $s->id, 'serial' => $s->serial, 'variant' => $s->product_id,
            'branch' => $s->status === 'in_transit' ? ($dest[$to[$s->id] ?? 0] ?? null) : $s->location?->branch_id,
            'state' => $s->status === 'in_transit' ? 'transit' : ($s->isReserved() ? 'reserved' : 'available'),
            'until' => $s->isReserved() ? $s->reserved_until->toIso8601String() : null,
            'order' => $s->isReserved() ? $s->reserved_order_id : null,
            'days' => $s->received_on ? (int) $s->received_on->diffInDays($today) : null,
            'received' => $s->received_on?->toDateString(),
        ])->values()->all();
    }

    /** الفروع الظاهرة للعملاء والتاجر في التوفر: الفروع الفعّالة التي لها محل (لا السحابية) */
    public static function branches(Establishment $est): Collection
    {
        return Branch::where('establishment_id', $est->id)->where('is_active', true)->orderBy('id')->get(['id', 'name', 'establishment_id', 'site_type'])
            ->reject(fn (Branch $b) => $b->isCloud())->values();
    }

    /**
     * التوفر للمتجر: {variant: {branch: {a: متاحة, t: في الطريق}}}، والمحجوزة لا تظهر متاحة.
     * يُرسل العدد دائمًا ويخفيه المتصفح إن أوقف التاجر «إظهار العدد».
     */
    public static function availability(Product $car): array
    {
        $out = [];
        foreach (self::units($car) as $u) {
            if (! $u['branch'] || $u['state'] === 'reserved') {
                continue;
            }
            $k = $u['state'] === 'transit' ? 't' : 'a';
            $out[$u['variant']][$u['branch']][$k] = ($out[$u['variant']][$u['branch']][$k] ?? 0) + 1;
        }

        return $out;
    }

    /** أسطر السيارات في الطلب (المتغير المتتبَّع برقم الهيكل) */
    public static function carLines(Establishment $est, array $lines): array
    {
        if (! self::on($est)) {
            return [];
        }

        return array_values(array_filter($lines, function ($l) {
            $p = $l['product'];
            $head = $p->parent_id ? $p->parent : $p;

            return $p->track_serials && self::isVehicle($head);
        }));
    }

    /** عربون السيارات في الطلب: عربون كل سيارة × عددها، و0 إن أوقف التاجر العربون أو لا سيارات */
    public static function orderDeposit(Establishment $est, array $lines): float
    {
        $sum = 0.0;
        foreach (self::carLines($est, $lines) as $l) {
            $qty = max(1, (int) round($l['quantity'] * $l['unit_factor']));
            $d = self::deposit($est, (float) $l['line_total'] / $qty);
            $sum += $d ? $d['amount'] * $qty : 0;
        }

        return round($sum, 2);
    }

    /**
     * يحجز لكل سيارة في الطلب رقم هيكل متاحًا من متغيرها (داخل معاملة الطلب): في فرع الطلب أولًا، ثم أي فرع (فتُنقل إليه).
     * الطلب الذي ينتظر الدفع يحجزها مهلة الدفع فقط (ويفكها إغلاقه «لم يكتمل الدفع»)، وغيره مدة العربون، ويُمدَّد عند الدفع (BUG-4373).
     * وإن لم تتوفر سيارة لا يُقبل الطلب، إلا عند $strict = false (دفعة وصلت بعد فك الحجز): يُحجز المتاح فقط.
     */
    public static function reserve(OnlineOrder $order, array $lines, bool $strict = true): void
    {
        $est = $order->establishment ?? Establishment::find($order->establishment_id);
        $cars = self::carLines($est, $lines);
        if (! $cars) {
            return;
        }
        $until = $order->status === 'pending_payment' ? now()->addMinutes(\App\Services\StorePayments::EXPIRE_MINUTES)
            : now()->addDays(max(1, (int) self::settings($est)['deposit']['hold_days']));
        $branchOf = \App\Models\Location::whereIn('branch_id', Branch::where('establishment_id', $est->id)->select('id'))->pluck('branch_id', 'id');
        foreach ($cars as $l) {
            $p = $l['product'];
            $need = max(1, (int) round($l['quantity'] * $l['unit_factor']));
            $free = SerialNumber::where(['product_id' => $p->id, 'status' => 'in_stock'])
                ->where(fn ($q) => $q->whereNull('reserved_until')->orWhere('reserved_until', '<=', now()))
                ->lockForUpdate()->orderBy('received_on')->orderBy('id')->get()
                ->sortBy(fn ($s) => (int) ($branchOf[$s->location_id] ?? 0) === (int) $order->branch_id ? 0 : 1)->take($need);
            if ($strict && $free->count() < $need) {
                throw ValidationException::withMessages(['items' => __('«:name» غير متوفرة الآن للحجز — اختر لونًا أو فئة أخرى أو تواصل مع المعرض.', ['name' => $p->label()])]);
            }
            SerialNumber::whereIn('id', $free->pluck('id'))->update(['reserved_order_id' => $order->id, 'reserved_until' => $until]);
        }
    }

    /**
     * يمدّد حجز الطلب من وقت الدفع (مدة العربون كاملة). وإن فُك حجزه قبل وصول الدفعة («لم يكتمل الدفع»)
     * يُحجز له من جديد ما بقي متاحًا، وما لم يتوفر يراجعه التاجر عند قبول الطلب.
     */
    public static function extend(OnlineOrder $order): void
    {
        $est = Establishment::find($order->establishment_id);
        $held = SerialNumber::where('reserved_order_id', $order->id)->where('status', 'in_stock')
            ->update(['reserved_until' => now()->addDays(max(1, (int) self::settings($est)['deposit']['hold_days']))]);
        if ($held === 0 && self::on($est)) {
            $order->setRelation('establishment', $est);
            $lines = $order->items()->with('product.parent')->get()->filter(fn ($i) => $i->product)
                ->map(fn ($i) => ['product' => $i->product, 'quantity' => (float) $i->quantity, 'unit_factor' => (float) ($i->unit_factor ?: 1)])->all();
            self::reserve($order, array_values($lines), false);
        }
    }

    /** يفك حجز الطلب (الإلغاء) */
    public static function release(OnlineOrder $order): void
    {
        SerialNumber::where('reserved_order_id', $order->id)->update(['reserved_order_id' => null, 'reserved_until' => null]);
    }

    /** أرقام الهيكل المحجوزة للطلب لكل متغير (تُقترح عند الفوترة): {product_id: [serial…]} */
    public static function reservedSerials(OnlineOrder $order): array
    {
        return SerialNumber::where('reserved_order_id', $order->id)->where('status', 'in_stock')->get(['product_id', 'serial'])
            ->groupBy('product_id')->map(fn ($g) => $g->pluck('serial')->all())->all();
    }
}
