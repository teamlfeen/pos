<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
use App\Models\DisplayScreenPairing;
use App\Models\DisplaySlide;
use App\Models\Establishment;
use App\Models\Product;
use App\Models\Promotion;
use App\Support\Addons;
use App\Support\BranchBrand;
use App\Support\CustomTheme;
use App\Support\MenuDesign;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * شاشات العرض الإعلانية (TAS-3379): رابط عام سري لكل شاشة يُفتح بملء الشاشة بلا دخول، وتبدّل الشرائح فيه وحدها.
 * الشاشة تطلب feed() كل 30 ثانية: الأسعار بعد الضريبة والعروض الجارية في الفرع والتوفر تُحسب لحظة الطلب،
 * فيظهر تغيير السعر أو العرض خلال دقيقة، وتحفظ الشاشة آخر نسخة لتستمر في العرض إن انقطع الإنترنت.
 */
class DisplayScreens
{
    /** ثوانٍ بين كل تحديث للبيانات على الشاشة */
    public const REFRESH_SECONDS = 30;

    /** أقصى عدد للأصناف في شريحة العرض، وفي شريحة التصنيف (تُقسم صفحات تتبدّل) */
    public const PROMO_ITEMS = 6;

    public const CATEGORY_ITEMS = 60;

    public const MAX_SLIDES = 40;

    /** ثوانٍ بين كل سؤال للخادم عن التغييرات و«تعريف الشاشة» (TAS-3939) */
    public const PING_SECONDS = 5;

    /** تصفح القائمة على شاشة اللمس: أقصى عدد للتصنيفات، وللأصناف في كل تصنيف */
    public const BROWSE_CATEGORIES = 24;

    /** أيام الأسبوع بترتيب getDay() في المتصفح وdayOfWeek في Carbon (الأحد = 0) */
    public const DAYS = [0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء', 4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت'];

    public static function newToken(): string
    {
        do {
            $token = Str::random(32);
        } while (DisplayScreen::where('token', $token)->exists());

        return $token;
    }

    /** الشاشة صاحبة الرابط، ما دامت مفعّلة والإضافة تعمل لمنشأتها */
    public static function byToken(string $token): ?DisplayScreen
    {
        $screen = DisplayScreen::with('branch.establishment')->where('token', $token)->first();

        return $screen && $screen->is_active && $screen->branch && Addons::on($screen->branch->establishment, 'signage') ? $screen : null;
    }

    public static function seen(DisplayScreen $screen, ?string $userAgent): void
    {
        if (! $screen->last_seen_at || $screen->last_seen_at->lt(now()->subSeconds(20))) {
            // بلا updated_at: هو جزء من نسخة المحتوى، والاتصال لا يغيّر المحتوى
            $screen->forceFill(['last_seen_at' => now(), 'user_agent' => Str::limit((string) $userAgent, 200, '')]);
            DisplayScreen::whereKey($screen->id)->toBase()->update(['last_seen_at' => $screen->last_seen_at, 'user_agent' => $screen->user_agent]);
        }
    }

    /** يحفظ صورة البنر (WebP) أو الفيديو كما هو مع ملفات المنيو العامة، ويعيد [المسار، النوع] */
    public static function storeMedia(Establishment $est, UploadedFile $file): array
    {
        $kind = str_starts_with((string) $file->getMimeType(), 'video/') ? 'video' : 'image';

        return [MenuDesign::storeMedia($est, $file, $kind), $kind];
    }

    public static function deleteMedia(Establishment $est, ?string $path): void
    {
        if (is_string($path) && str_starts_with($path, 'menu-media/'.$est->id.'-')) {
            Storage::disk('local')->delete($path);
        }
    }

    /**
     * بيانات الشاشة كاملة: الهوية والإعداد والشرائح الجاهزة للعرض. الشريحة التي فقدت مصدرها (عرض انتهى، تصنيف فارغ، ملف محذوف) لا تُرسل.
     *
     * @return array<string, mixed>
     */
    public static function feed(DisplayScreen $screen): array
    {
        $branch = $screen->branch;
        $est = $branch->establishment;
        $running = Promotions::running($est->id, $branch->id);
        $slides = [];
        $today = now(config('app.display_timezone'))->toDateString();
        foreach ($screen->slides()->where('is_active', true)->get() as $slide) {
            $schedule = self::schedule($slide);
            if ($schedule && $schedule['end'] && $schedule['end'] < $today) {
                continue; // انتهت جدولتها: لا تعود أبدًا
            }
            $data = match ($slide->type) {
                'media' => self::media($slide),
                'promotion' => self::promotion($slide, $branch, $est, $running),
                'category' => self::category($slide, $screen, $est, $running),
                'text' => self::text($slide),
                default => null,
            };
            if ($data) {
                // الجدولة تُطبّق في المتصفح أيضًا لتعمل الشاشة دون اتصال بالمحتوى المحفوظ
                $slides[] = ['id' => $slide->public_id, 'type' => $slide->type, 'seconds' => $slide->seconds, 'schedule' => $schedule] + $data;
            }
        }
        $feed = [
            'screen' => ['name' => $screen->name, 'orientation' => $screen->orientation, 'lang' => $screen->lang, 'theme' => $screen->theme, 'header' => $screen->show_header, 'mode' => $screen->mode === 'touch' ? 'touch' : 'display'],
            'brand' => ['name' => BranchBrand::name($branch, $est, 'ar'), 'name_en' => BranchBrand::name($branch, $est, 'en'), 'branch' => $branch->name,
                'logo' => BranchBrand::logoPath($branch, $screen->theme === 'dark') || BranchBrand::logoPath($branch, false) ? route('display.logo', [$screen->token, 'dark' => $screen->theme === 'dark' ? 1 : 0]) : null],
            'slides' => $slides,
            'browse' => $screen->mode === 'touch' ? self::browse($screen, $est, $running) : [],
            'refresh' => self::REFRESH_SECONDS,
            'ping' => self::PING_SECONDS,
        ];

        return ['v' => substr(md5((string) json_encode($feed)), 0, 12)] + $feed;
    }

    private static function media(DisplaySlide $slide): ?array
    {
        $url = MenuDesign::mediaUrl($slide->conf('path'));

        return $url ? ['kind' => $slide->conf('kind') === 'video' ? 'video' : 'image', 'url' => $url, 'fit' => $slide->conf('fit') === 'contain' ? 'contain' : 'cover'] : null;
    }

    private static function text(DisplaySlide $slide): ?array
    {
        $c = (array) $slide->config;
        if (blank($c['title'] ?? null) && blank($c['body'] ?? null)) {
            return null;
        }
        $bg = is_string($c['bg'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $c['bg']) ? strtolower($c['bg']) : null;

        return ['title' => $c['title'] ?? null, 'title_en' => $c['title_en'] ?? null, 'body' => $c['body'] ?? null, 'body_en' => $c['body_en'] ?? null,
            'bg' => $bg, 'fg' => $bg ? CustomTheme::onColor($bg) : null];
    }

    /** عرض قائم يجري الآن في الفرع: وصفه بالعربية والإنجليزية، وأصنافه (حتى 6) بسعرها قبل الخصم وبعده */
    private static function promotion(DisplaySlide $slide, Branch $branch, Establishment $est, Collection $running): ?array
    {
        $promo = $running->firstWhere('id', (int) $slide->conf('promotion_id'));
        if (! $promo) {
            return null;
        }
        $products = match ($promo->scope) {
            'products' => Product::query()->whereIn('id', array_map('intval', $promo->product_ids ?? [])),
            'categories' => Product::query()->inCategory(array_map('intval', $promo->category_ids ?? [])) /* بكل تصنيفات الصنف (TAS-3751) */,
            default => null,
        };
        $items = $products ? self::items($products->where('establishment_id', $est->id)->where('is_active', true)->where('is_sellable', true)->orderBy('name')->limit(self::PROMO_ITEMS * 3)->get(),
            $branch, $est, collect([$promo]), false)->filter(fn ($i) => $i['was'] !== null || $promo->type === 'bxgy')->take(self::PROMO_ITEMS)->values()->all() : [];
        $ends = $promo->ends_at?->timezone(config('app.display_timezone'));

        return ['name' => $promo->name, 'summary' => self::localized(fn () => $promo->summary()), 'ends' => $ends?->toDateString(), 'items' => $items];
    }

    /** أصناف التصنيف وفروعه بأسعارها الحالية في الفرع (مع العرض الساري)، والنافد يُخفى إن طلب التاجر */
    private static function category(DisplaySlide $slide, DisplayScreen $screen, Establishment $est, Collection $running): ?array
    {
        $category = Category::where('establishment_id', $est->id)->find((int) $slide->conf('category_id'));
        if (! $category) {
            return null;
        }
        $products = Product::query()->where('establishment_id', $est->id)->where('is_active', true)->where('is_sellable', true)
            ->inCategory($category->id)->orderBy('name')->limit(self::CATEGORY_ITEMS)->get();
        $items = self::items($products, $screen->branch, $est, $running, $screen->hide_out_of_stock)->values()->all();
        if (! $items) {
            return null;
        }
        $layout = $slide->conf('layout') === 'grid' ? 'grid' : 'list';

        return ['name' => $category->name, 'name_en' => $category->name_en, 'layout' => $layout, 'items' => $items,
            'per_page' => max(2, min(24, (int) $slide->conf('per_page', $layout === 'grid' ? 8 : 12)))];
    }

    /**
     * الأصناف بالشكل المعروض: السعر بعد الضريبة، وwas = السعر قبل العرض إن كان له خصم لوحدة واحدة، وout للنافد.
     *
     * @param  Collection<int, Product>  $products
     * @return Collection<int, array<string, mixed>>
     */
    private static function items(Collection $products, Branch $branch, Establishment $est, Collection $promos, bool $hideOut): Collection
    {
        if ($products->isEmpty()) {
            return collect();
        }
        $products->load('taxRate');
        $locations = DB::table('locations')->where('branch_id', $branch->id)->where('is_sellable', true)->pluck('id');
        $stock = DB::table('stock_levels')->whereIn('location_id', $locations)->whereIn('product_id', $products->pluck('id'))
            ->groupBy('product_id')->select('product_id', DB::raw('SUM(quantity) as qty'))->pluck('qty', 'product_id');
        $inclusive = (bool) $est->prices_include_vat;

        return $products->map(function (Product $p) use ($branch, $est, $promos, $stock, $inclusive, $hideOut) {
            $out = $p->isStocked() && (float) ($stock[$p->id] ?? 0) <= 0;
            if ($out && $hideOut) {
                return null;
            }
            $price = (float) $p->salePrice(null, $branch->id);
            $vat = (float) (Tax::forSale($p, $est)['vat_rate'] ?? 0);
            $gross = Pricing::line(1, $price, 0, $vat, $inclusive)['line_total'];
            $was = null;
            if (! $p->no_discount) {
                $best = Promotions::best($promos, $p, 1, $price, 1);
                if ($best['promotion'] && $best['discount'] > 0) {
                    $was = $gross;
                    $gross = Pricing::line(1, $price, (float) $best['discount'], $vat, $inclusive)['line_total'];
                }
            }

            return ['name' => $p->name, 'name_en' => $p->name_en, 'image' => $p->imageUrl(), 'price' => round($gross, 2), 'was' => $was !== null ? round($was, 2) : null,
                'unit' => Product::unitLabel($p->unit), 'out' => $out];
        })->filter();
    }

    /** النص نفسه بالعربية والإنجليزية (لوصف العرض) */
    private static function localized(callable $fn): array
    {
        $locale = app()->getLocale();
        try {
            app()->setLocale('ar');
            $ar = $fn();
            app()->setLocale('en');
            $en = $fn();
        } finally {
            app()->setLocale($locale);
        }

        return ['ar' => $ar, 'en' => $en];
    }

    /** شاشة جديدة بشريحة ترحيب نصية، ليعمل رابطها من أول لحظة */
    public static function create(Establishment $est, Branch $branch, array $data): DisplayScreen
    {
        $screen = DisplayScreen::create(['establishment_id' => $est->id, 'branch_id' => $branch->id, 'token' => self::newToken()] + $data);
        $screen->slides()->create(['type' => 'text', 'seconds' => 8, 'sort' => 1, 'config' => [
            'title' => BranchBrand::name($branch, $est, 'ar'), 'title_en' => BranchBrand::name($branch, $est, 'en'), 'body' => 'أهلًا بكم', 'body_en' => 'Welcome', 'bg' => null,
        ]]);

        return $screen;
    }

    /**
     * تصفح القائمة على شاشة اللمس (TAS-3939): التصنيفات الرئيسية التي فيها أصناف متاحة، كل تصنيف بأصنافه وفروعه وأسعارها الحالية.
     *
     * @return list<array<string, mixed>>
     */
    private static function browse(DisplayScreen $screen, Establishment $est, Collection $running): array
    {
        $out = [];
        $categories = Category::where('establishment_id', $est->id)->whereNull('parent_id')->orderBy('sort')->orderBy('name')->limit(self::BROWSE_CATEGORIES * 2)->get(['id', 'name', 'name_en']);
        foreach ($categories as $category) {
            $products = Product::query()->where('establishment_id', $est->id)->where('is_active', true)->where('is_sellable', true)
                ->inCategory($category->id)->orderBy('name')->limit(self::CATEGORY_ITEMS)->get();
            $items = self::items($products, $screen->branch, $est, $running, $screen->hide_out_of_stock)->values()->all();
            if ($items) {
                $out[] = ['id' => $category->id, 'name' => $category->name, 'name_en' => $category->name_en, 'items' => $items];
            }
            if (count($out) >= self::BROWSE_CATEGORIES) {
                break;
            }
        }

        return $out;
    }

    /**
     * جدولة الشريحة (TAS-3939) بصيغة واحدة للخادم والمتصفح، أو null إن لم تُجدول:
     * days أيام الأسبوع (الأحد = 0، فارغة = كل الأيام)، وfrom/to ساعة البداية والنهاية (تتجاوز منتصف الليل إن كانت النهاية أبكر)، وstart/end أول يوم وآخر يوم.
     *
     * @return array{days: list<int>, from: ?string, to: ?string, start: ?string, end: ?string}|null
     */
    public static function schedule(DisplaySlide $slide): ?array
    {
        $s = (array) $slide->conf('schedule', []);
        $time = fn ($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v) ? $v : null;
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $days = array_values(array_unique(array_filter(array_map('intval', (array) ($s['days'] ?? [])), fn ($d) => $d >= 0 && $d <= 6)));
        sort($days);
        $out = ['days' => count($days) === 7 ? [] : $days, 'from' => $time($s['from'] ?? null), 'to' => $time($s['to'] ?? null), 'start' => $date($s['start'] ?? null), 'end' => $date($s['end'] ?? null)];
        if ($out['from'] xor $out['to']) {
            $out['from'] ??= '00:00';
            $out['to'] ??= '23:59';
        }

        return $out['days'] || $out['from'] || $out['start'] || $out['end'] ? $out : null;
    }

    /** هل تظهر الشريحة الآن حسب جدولتها (بتوقيت المتجر)؟ المنطق نفسه في صفحة الشاشة */
    public static function onAir(?array $schedule, ?Carbon $at = null): bool
    {
        if (! $schedule) {
            return true;
        }
        $at = ($at ?? now())->copy()->timezone(config('app.display_timezone'));
        $day = $at->toDateString();
        if (($schedule['start'] && $day < $schedule['start']) || ($schedule['end'] && $day > $schedule['end'])) {
            return false;
        }
        $hm = $at->format('H:i');
        $from = $schedule['from'];
        $to = $schedule['to'];
        $dow = $at->dayOfWeek;
        if ($from && $to && $from > $to && $hm < $to) {
            $dow = ($dow + 6) % 7; // بعد منتصف الليل: تتبع الفترة يوم بدايتها
        }
        if ($schedule['days'] && ! in_array($dow, $schedule['days'], true)) {
            return false;
        }
        if ($from && $to) {
            return $from <= $to ? ($hm >= $from && $hm < $to) : ($hm >= $from || $hm < $to);
        }

        return true;
    }

    /** وصف الجدولة في صفحة الشاشة: «الأحد، الاثنين · 08:00–12:00 · حتى 2027-01-31» */
    public static function scheduleLabel(?array $schedule): ?string
    {
        if (! $schedule) {
            return null;
        }
        $parts = [];
        if ($schedule['days']) {
            $parts[] = implode(__('، '), array_map(fn ($d) => __(self::DAYS[$d]), $schedule['days']));
        }
        if ($schedule['from']) {
            $parts[] = $schedule['from'].'–'.$schedule['to'];
        }
        if ($schedule['start'] && $schedule['end']) {
            $parts[] = __('من :a إلى :b', ['a' => $schedule['start'], 'b' => $schedule['end']]);
        } elseif ($schedule['start']) {
            $parts[] = __('من :a', ['a' => $schedule['start']]);
        } elseif ($schedule['end']) {
            $parts[] = __('حتى :b', ['b' => $schedule['end']]);
        }

        return implode(' · ', $parts);
    }

    /**
     * نسخة محتوى الشاشة للسؤال كل 5 ثوانٍ (TAS-3939): تتغير مع أي تعديل في الشاشة أو شرائحها، فتطلب الشاشة بياناتها فورًا.
     * الأسعار والعروض والتوفر تبقى في التحديث الدوري كل 30 ثانية.
     */
    public static function version(DisplayScreen $screen): string
    {
        $slides = DB::table('display_slides')->where('display_screen_id', $screen->id)->selectRaw('COUNT(*) as n, MAX(updated_at) as at')->first();

        return substr(md5($screen->updated_at?->getTimestamp().'|'.($slides->n ?? 0).'|'.($slides->at ?? '')), 0, 12);
    }

    /** «تعريف الشاشة»: يظهر اسمها كبيرًا عليها في السؤال التالي (خلال 5 ثوانٍ) لمدة IDENTIFY_SECONDS */
    public static function identify(DisplayScreen $screen): void
    {
        $screen->forceFill(['identify_until' => now()->addSeconds(DisplayScreen::IDENTIFY_SECONDS)]);
        DisplayScreen::whereKey($screen->id)->toBase()->update(['identify_until' => $screen->identify_until]);
    }

    /** رمز ربط جديد يظهر على التلفزيون (أرقام فريدة بين الرموز السارية) */
    public static function openPairing(?string $device): DisplayScreenPairing
    {
        if (random_int(1, 20) === 1) {
            DisplayScreenPairing::where('expires_at', '<', now()->subDay())->delete();
        }
        do {
            $code = (string) random_int(100000, 999999);
        } while (DisplayScreenPairing::where('code', $code)->whereNull('display_screen_id')->where('expires_at', '>', now())->exists());

        return DisplayScreenPairing::create(['code' => $code, 'secret' => Str::random(48), 'device' => $device ? Str::limit($device, 197) : null,
            'expires_at' => now()->addMinutes(DisplayScreenPairing::TTL_MINUTES)]);
    }

    /** الرمز الساري المكتوب في لوحة التحكم، أو خطأ تحقق (والمحاولات الخاطئة محدودة لكل منشأة) */
    public static function findPairing(Establishment $est, ?string $input): DisplayScreenPairing
    {
        $code = preg_replace('/\D/', '', strtr((string) $input, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        $key = 'tv-pair:'.$est->id;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['code' => __('محاولات خاطئة كثيرة. أعد المحاولة بعد :m دقائق.', ['m' => (int) ceil(RateLimiter::availableIn($key) / 60)])]);
        }
        $p = strlen($code) === 6 ? DisplayScreenPairing::where('code', $code)->whereNull('display_screen_id')->where('expires_at', '>', now())->latest('id')->first() : null;
        if (! $p) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['code' => __('رمز الربط غير صحيح أو انتهت صلاحيته. اكتب الرمز الظاهر الآن على الشاشة.')]);
        }

        return $p;
    }

    /** يربط التلفزيون صاحب الرمز بالشاشة: يتحول إلى رابطها في سؤاله التالي، وتظهر عليه علامة التعريف */
    public static function pair(DisplayScreenPairing $p, DisplayScreen $screen): void
    {
        $p->update(['display_screen_id' => $screen->id, 'paired_at' => now()]);
        self::identify($screen);
    }

    /** أي مسار ملف بنر في الشاشة (للحذف مع الشاشة) */
    public static function files(DisplayScreen $screen): array
    {
        return $screen->slides()->where('type', 'media')->get()->map(fn (DisplaySlide $s) => $s->conf('path'))->filter()->values()->all();
    }

    /** الشرائح المتاحة لاختيار العرض في النافذة: العروض المفعّلة بلا كود (الكوبونات لا تظهر على الشاشة) */
    public static function promotionChoices(Establishment $est): Collection
    {
        return Promotion::where('establishment_id', $est->id)->whereNull('code')->orderByDesc('is_active')->orderBy('name')->get(['id', 'name', 'is_active', 'starts_at', 'ends_at', 'max_uses', 'uses_count']);
    }
}
