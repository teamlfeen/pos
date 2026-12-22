<?php

namespace App\Services;

use App\Models\OnlineOrder;
use App\Models\OnlineOrderItem;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductReview;
use App\Support\ProductImage;
use App\Support\Sms;
use App\Support\StoreDomain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * تقييمات المنتجات من المشترين الموثّقين (TAS-2843): بعد اكتمال الطلب (تسليمه أو استلامه) يقيّم العميل كل منتج فيه مرة واحدة
 * من رابط طلبه، ويعدّله خلال مدة يحددها التاجر. التاجر ينشر تلقائيًا أو بعد الموافقة، ويخفي ويرد.
 */
class ProductReviews
{
    /**
     * التقييم أساسي ومفعّل دائمًا في كل متجر إلكتروني ولا يملك أحد إيقافه (TAS-3031)، auto: النشر دون موافقة، edit_days: أيام تعديل التقييم بعد كتابته (0 = لا تعديل)،
     * photos: صورة مع التقييم، request: رسالة نصية تطلب التقييم، delay: ساعات بعد اكتمال الطلب حتى تُرسل
     */
    public const DEFAULTS = ['auto' => true, 'edit_days' => 30, 'photos' => true, 'request' => true, 'delay' => 24];

    public const EDIT_DAYS = [0, 7, 14, 30, 90];

    public const DELAYS = [2, 24, 48, 72, 168];

    public const SORTS = ['new' => 'الأحدث', 'high' => 'الأعلى تقييمًا', 'low' => 'الأقل تقييمًا', 'photos' => 'بالصور'];

    public const PER_PAGE = 6;

    /** لا تُطلب تقييمات طلبات أقدم من هذا (أول تشغيل بعد التفعيل لا يرسل لكل الطلبات القديمة) */
    public const REQUEST_WINDOW_DAYS = 14;

    public static function settings(OnlineStore $store): array
    {
        $set = array_merge(self::DEFAULTS, array_intersect_key($store->reviews ?? [], self::DEFAULTS));

        return ['on' => true, 'auto' => (bool) $set['auto'], 'edit_days' => (int) $set['edit_days'], 'photos' => (bool) $set['photos'], 'request' => (bool) $set['request'], 'delay' => (int) $set['delay']];
    }

    /** التقييم متاح في كل متجر إلكتروني (TAS-3031) */
    public static function on(OnlineStore $store): bool
    {
        return true;
    }

    /** الطلب يقبل التقييم: مكتمل، ومن هذا المتجر (لا زد ولا سلة)، والتقييم مفعّل */
    public static function reviewable(OnlineOrder $order): bool
    {
        return $order->status === 'completed' && ! $order->source && $order->store && self::on($order->store);
    }

    /** المنتج الذي يُقيَّم: الأب للمتغير */
    public static function headId(?Product $p): ?int
    {
        return $p ? ($p->parent_id ?: $p->id) : null;
    }

    /**
     * سطور الطلب القابلة للتقييم: سطر واحد لكل منتج (متغيرات المنتج الواحد تُقيَّم مرة)، مع تقييمه إن وُجد.
     *
     * @return Collection<int, array{item: OnlineOrderItem, head: Product, review: ?ProductReview}>
     */
    public static function lines(OnlineOrder $order): Collection
    {
        $order->loadMissing('items.product.parent');
        $reviews = ProductReview::where('online_order_id', $order->id)->get()->keyBy('product_id');

        return $order->items->filter(fn (OnlineOrderItem $i) => $i->product && (float) $i->quantity > 0)
            ->unique(fn (OnlineOrderItem $i) => self::headId($i->product))
            ->map(fn (OnlineOrderItem $i) => ['item' => $i, 'head' => $i->product->parent ?? $i->product, 'review' => $reviews[self::headId($i->product)] ?? null])
            ->values();
    }

    public static function canEdit(ProductReview $review, array $settings): bool
    {
        return $review->status !== 'hidden' && $settings['edit_days'] > 0 && $review->created_at->copy()->addDays($settings['edit_days'])->isFuture();
    }

    /**
     * يحفظ تقييمات العميل: $input[رقم السطر] = ['rating' => 1..5, 'body' => ?string]، و$photos[رقم السطر] = صورة.
     * السطر الذي له تقييم يُعدَّل فقط خلال مدة التعديل. يرجع عدد ما حُفظ.
     */
    public function save(OnlineOrder $order, array $input, array $photos = []): int
    {
        if (! self::reviewable($order)) {
            throw ValidationException::withMessages(['reviews' => __('يتاح التقييم بعد اكتمال الطلب.')]);
        }
        $set = self::settings($order->store);
        $saved = 0;
        $touched = [];
        foreach (self::lines($order) as ['item' => $item, 'head' => $head, 'review' => $review]) {
            $row = $input[$item->id] ?? null;
            $rating = (int) ($row['rating'] ?? 0);
            if ($rating < 1 || $rating > 5) {
                continue;
            }
            if ($review && ! self::canEdit($review, $set)) {
                continue;
            }
            $body = trim(strip_tags((string) ($row['body'] ?? ''))) ?: null;
            $photo = $set['photos'] && ($photos[$item->id] ?? null) instanceof UploadedFile ? ProductImage::reviewPhoto($order->establishment_id, $photos[$item->id]) : null;
            $status = $review?->status === 'hidden' ? 'hidden' : ($set['auto'] ? 'published' : 'pending');
            if ($review) {
                if ($photo && $review->photo) {
                    Storage::disk('local')->delete($review->photo);
                }
                $review->update(['rating' => $rating, 'body' => $body, 'status' => $status, 'edited_at' => now()] + ($photo ? ['photo' => $photo] : []));
            } else {
                ProductReview::create([
                    'establishment_id' => $order->establishment_id, 'online_store_id' => $order->online_store_id, 'online_order_id' => $order->id,
                    'online_order_item_id' => $item->id, 'product_id' => $head->id, 'variant_id' => $item->product->parent_id ? $item->product_id : null,
                    'party_id' => $order->party_id, 'author' => mb_substr(trim($order->customer_name) ?: __('عميل'), 0, 120),
                    'rating' => $rating, 'body' => $body, 'photo' => $photo, 'status' => $status, 'locale' => app()->getLocale() === 'en' ? 'en' : 'ar',
                ]);
            }
            $touched[] = $head->id;
            $saved++;
        }
        foreach (array_unique($touched) as $id) {
            self::refresh($id);
        }

        return $saved;
    }

    public function setStatus(ProductReview $review, string $status): void
    {
        $review->update(['status' => $status]);
        self::refresh($review->product_id);
    }

    public function reply(ProductReview $review, ?string $text): void
    {
        $text = trim(strip_tags((string) $text)) ?: null;
        $review->update(['reply' => $text, 'replied_at' => $text ? now() : null]);
    }

    /** ملخص المنشور على الصنف: المتوسط والعدد (للبطاقات والفلاتر وصفحة المنتج) */
    public static function refresh(int $productId): void
    {
        $row = ProductReview::where('product_id', $productId)->where('status', 'published')->selectRaw('count(*) as n, avg(rating) as a')->first();
        DB::table('products')->where('id', $productId)->update(['rating_count' => (int) $row->n, 'rating_avg' => $row->n ? round((float) $row->a, 2) : null]);
    }

    /** المتوسط والعدد وتوزيع النجوم وعدد ما فيه صور، للمنشور فقط */
    public static function summary(int $productId): array
    {
        $dist = ProductReview::where('product_id', $productId)->where('status', 'published')->selectRaw('rating, count(*) as n')->groupBy('rating')->pluck('n', 'rating');
        $count = (int) $dist->sum();
        $avg = $count ? round($dist->map(fn ($n, $r) => $n * $r)->sum() / $count, 1) : 0.0;

        return ['avg' => $avg, 'count' => $count, 'dist' => collect([5, 4, 3, 2, 1])->mapWithKeys(fn ($r) => [$r => (int) ($dist[$r] ?? 0)])->all(),
            'photos' => $count ? ProductReview::where('product_id', $productId)->where('status', 'published')->whereNotNull('photo')->count() : 0];
    }

    /** صفحة من التقييمات المنشورة بالترتيب والتصفية بالنجوم */
    public static function page(int $productId, string $sort = 'new', ?int $stars = null, int $page = 1)
    {
        return ProductReview::with('variant:id,parent_id,variant_values,name,name_en')->where('product_id', $productId)->where('status', 'published')
            ->when($stars >= 1 && $stars <= 5, fn ($q) => $q->where('rating', $stars))
            ->when($sort === 'photos', fn ($q) => $q->whereNotNull('photo'))
            ->when($sort === 'high', fn ($q) => $q->orderByDesc('rating'), fn ($q) => $q->when($sort === 'low', fn ($q) => $q->orderBy('rating')))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', max(1, $page));
    }

    public static function url(OnlineOrder $order): string
    {
        return StoreDomain::route('store.review', $order->public_token, true, $order->store?->establishment);
    }

    /** رسالة طلب التقييم بعد اكتمال الطلب بالمدة المضبوطة، مرة واحدة لكل طلب. يرجع عدد الرسائل */
    public function sendRequests(): int
    {
        if (! Sms::available()) {
            return 0;
        }
        $sent = 0;
        OnlineOrder::with('store.establishment')->where('status', 'completed')->whereNull('source')->whereNull('review_requested_at')
            ->where('completed_at', '>=', now()->subDays(self::REQUEST_WINDOW_DAYS))->where('customer_phone', '!=', '-')
            ->orderBy('id')->chunkById(200, function ($orders) use (&$sent) {
                foreach ($orders as $order) {
                    $set = $order->store ? self::settings($order->store) : null;
                    if (! $set || ! $set['on'] || ! $set['request'] || ! $order->store->is_active || $order->completed_at->copy()->addHours($set['delay'])->isFuture()) {
                        continue;
                    }
                    if (ProductReview::where('online_order_id', $order->id)->exists() || self::lines($order)->isEmpty()) {
                        $order->forceFill(['review_requested_at' => now()])->saveQuietly();

                        continue;
                    }
                    // رصيد المنشأة لا يكفي: يبقى الطلب لدورة لاحقة بعد الشحن (خلال نافذة الطلب)
                    if (! Outbox::canSend($order->establishment_id, 'review_request')) {
                        continue;
                    }
                    // مرة واحدة: من يحجز الطلب أولًا يرسل
                    if (OnlineOrder::whereKey($order->id)->whereNull('review_requested_at')->update(['review_requested_at' => now()])) {
                        $vars = ['number' => $order->number, 'store' => $order->store->title(), 'url' => self::url($order)];
                        $text = \App\Support\MessageTexts::apply($order->store->establishment, 'review_request', __('كيف كانت تجربتك مع طلبك :number من :store؟ قيّم مشترياتك: :url', $vars), $vars);
                        rescue(fn () => Outbox::send($order->establishment_id, $order->customer_phone, $text, 'review_request'));
                        $sent++;
                    }
                }
            });

        return $sent;
    }
}
