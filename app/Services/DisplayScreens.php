<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Category;
use App\Models\DisplayScreen;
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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
            $screen->forceFill(['last_seen_at' => now(), 'user_agent' => Str::limit((string) $userAgent, 200, '')])->saveQuietly();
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
        foreach ($screen->slides()->where('is_active', true)->get() as $slide) {
            $data = match ($slide->type) {
                'media' => self::media($slide),
                'promotion' => self::promotion($slide, $branch, $est, $running),
                'category' => self::category($slide, $screen, $est, $running),
                'text' => self::text($slide),
                default => null,
            };
            if ($data) {
                $slides[] = ['id' => $slide->public_id, 'type' => $slide->type, 'seconds' => $slide->seconds] + $data;
            }
        }
        $feed = [
            'screen' => ['name' => $screen->name, 'orientation' => $screen->orientation, 'lang' => $screen->lang, 'theme' => $screen->theme, 'header' => $screen->show_header],
            'brand' => ['name' => BranchBrand::name($branch, $est, 'ar'), 'name_en' => BranchBrand::name($branch, $est, 'en'), 'branch' => $branch->name,
                'logo' => BranchBrand::logoPath($branch, $screen->theme === 'dark') || BranchBrand::logoPath($branch, false) ? route('display.logo', [$screen->token, 'dark' => $screen->theme === 'dark' ? 1 : 0]) : null],
            'slides' => $slides,
            'refresh' => self::REFRESH_SECONDS,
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
            'categories' => Product::query()->whereIn('category_id', DB::table('category_closure')->select('descendant_id')->whereIn('ancestor_id', array_map('intval', $promo->category_ids ?? []))),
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
            ->whereIn('category_id', CategoryTree::subtree($category->id))->orderBy('name')->limit(self::CATEGORY_ITEMS)->get();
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
