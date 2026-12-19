<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\OnlineOrderService;
use App\Services\ProductReviews;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تقييم العميل لمشترياته بعد اكتمال الطلب، ومراجعة التاجر، وظهوره في صفحة المنتج (TAS-2843) */
class ProductReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private CashRegister $register;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        MessageCredits::move($this->owner->establishment_id, 'grant', 10); // رسائل التذكير من رصيد المنشأة (TAS-2883)
        $this->register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'review-shop', 'name' => 'متجر التقييم', 'is_active' => true, 'pickup' => true]);
        $this->product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->pluck('product_id'))->firstOrFail();
        $this->product->update(['price' => 40, 'tax_rate_id' => null, 'vat_rate' => null]);
        DB::table('stock_levels')->where(['location_id' => $this->store->location_id, 'product_id' => $this->product->id])->update(['quantity' => 50]);
    }

    private function place(string $name = 'سارة', string $phone = '0551112233'): OnlineOrder
    {
        $number = $this->postJson(route('store.order', $this->store->slug), ['name' => $name, 'phone' => $phone, 'fulfilment' => 'pickup', 'consent' => 1,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]]])->assertCreated()->json('number');

        return OnlineOrder::where('number', $number)->firstOrFail();
    }

    private function complete(OnlineOrder $order): OnlineOrder
    {
        app(OnlineOrderService::class)->invoice($order, $this->register, [['method' => 'cash', 'amount' => (float) $order->total]], $this->owner);

        return $order->fresh();
    }

    private function rate(OnlineOrder $order, int $stars, ?string $body = null, array $extra = [])
    {
        $item = $order->items()->firstOrFail();

        return $this->post(route('store.review.save', $order->public_token), ['r' => [$item->id => ['rating' => $stars, 'body' => $body]]] + $extra);
    }

    private function productPage(): string
    {
        auth()->logout();

        return $this->get(route('store.product', [$this->store->slug, $this->product->public_id], false))->assertOk()->getContent();
    }

    public function test_no_review_before_the_order_is_completed(): void
    {
        $order = $this->place();
        $this->get(route('store.review', $order->public_token))->assertOk()->assertSee('يتاح التقييم بعد استلام طلبك.');
        $this->rate($order, 5)->assertSessionHas('error');
        $this->assertSame(0, ProductReview::count());
        $this->get(route('store.track', $order->public_token))->assertOk()->assertDontSee('data-review-link', false);
    }

    public function test_verified_buyer_reviews_each_product_once_and_it_shows_on_the_product_page(): void
    {
        Storage::fake('local');
        $order = $this->complete($this->place('سارة العتيبي'));
        $this->get(route('store.track', $order->public_token))->assertOk()->assertSee('data-review-link', false)->assertSee('قيّم مشترياتك');
        $this->get(route('store.review', $order->public_token))->assertOk()->assertSee($this->product->label())->assertSee('name="r['.$order->items()->first()->id.'][rating]"', false);

        $this->rate($order, 4, 'جودة ممتازة والتغليف جيد', ['photo' => [$order->items()->first()->id => UploadedFile::fake()->image('p.jpg', 800, 600)]])
            ->assertRedirect()->assertSessionHas('status');
        $review = ProductReview::sole();
        $this->assertSame([4, 'published', $this->product->id, $order->party_id], [$review->rating, $review->status, $review->product_id, $review->party_id]);
        Storage::disk('local')->assertExists($review->photo);
        $this->assertEquals([4.0, 1], [$this->product->fresh()->rating_avg, $this->product->fresh()->rating_count]);

        // تعديل خلال المدة: السجل نفسه، لا تقييم ثانٍ للسطر
        $this->rate($order, 5, 'بعد الاستعمال: ممتاز')->assertRedirect();
        $this->assertSame(1, ProductReview::count());
        $this->assertSame(5, $review->fresh()->rating);
        $this->assertNotNull($review->fresh()->edited_at);

        $html = $this->productPage();
        $this->assertStringContainsString('id="reviews"', $html);
        $this->assertStringContainsString('س***', $html);
        $this->assertStringNotContainsString('سارة العتيبي', $html);
        $this->assertStringContainsString('مشترٍ موثّق', $html);
        $this->assertStringContainsString('بعد الاستعمال: ممتاز', $html);
        $this->assertStringContainsString('"@type":"AggregateRating","ratingValue":5', $html);
        $this->assertStringContainsString('data-rating-link', $html);
        $this->get(route('store.review-photo', [$this->store->slug, basename($review->photo)]))->assertOk();

        // انتهت مدة التعديل
        $this->travel(31)->days();
        $this->rate($order, 1)->assertSessionHas('error', 'انتهت مدة تعديل التقييم.');
        $this->assertSame(5, $review->fresh()->rating);
    }

    public function test_one_review_per_product_even_for_two_lines_and_invalid_rating_is_rejected(): void
    {
        $order = $this->complete($this->place());
        $line = $order->items()->first();
        $this->post(route('store.review.save', $order->public_token), ['r' => [$line->id => ['rating' => 7]]])->assertSessionHasErrors('r.'.$line->id.'.rating');
        $this->post(route('store.review.save', $order->public_token), ['r' => [999999 => ['rating' => 5]]])->assertSessionHas('error');
        $this->assertSame(0, ProductReview::count());
        $this->assertCount(1, ProductReviews::lines($order));
    }

    public function test_manual_moderation_publish_hide_reply_and_average(): void
    {
        $this->actingAs($this->owner)->put(route('online-stores.reviews.settings', $this->store), ['on' => 1, 'auto' => 0, 'photos' => 1, 'request' => 1, 'delay' => 24, 'edit_days' => 30])
            ->assertSessionHasNoErrors();
        $this->assertFalse(ProductReviews::settings($this->store->fresh())['auto']);
        auth()->logout();

        $this->rate($this->complete($this->place('سارة')), 5)->assertSessionHas('status', 'شكرًا لك! يظهر تقييمك بعد مراجعة المتجر.');
        $this->rate($this->complete($this->place('منى', '0552223344')), 2, 'وصل متأخرًا');
        $this->assertSame(2, ProductReview::where('status', 'pending')->count());
        $this->assertSame(0, $this->product->fresh()->rating_count);
        $this->assertStringContainsString('لا توجد تقييمات بعد', $this->productPage());

        [$five, $two] = [ProductReview::where('rating', 5)->sole(), ProductReview::where('rating', 2)->sole()];
        $this->actingAs($this->owner)->get(route('online-stores.reviews'))->assertOk()->assertSee('data-review-tab="pending"', false)->assertSee('وصل متأخرًا')->assertSee('منى');
        $this->actingAs($this->owner)->post(route('online-stores.reviews.status', $five), ['status' => 'published'])->assertRedirect();
        $this->actingAs($this->owner)->post(route('online-stores.reviews.status', $two), ['status' => 'published'])->assertRedirect();
        $this->assertEquals([3.5, 2], [$this->product->fresh()->rating_avg, $this->product->fresh()->rating_count]);

        $this->actingAs($this->owner)->post(route('online-stores.reviews.reply', $two), ['reply' => 'نعتذر عن التأخير، وتواصلنا معك.'])->assertRedirect();
        $this->assertStringContainsString('نعتذر عن التأخير، وتواصلنا معك.', $this->productPage());

        $this->actingAs($this->owner)->post(route('online-stores.reviews.status', $two), ['status' => 'hidden'])->assertRedirect();
        $this->assertEquals([5.0, 1], [$this->product->fresh()->rating_avg, $this->product->fresh()->rating_count]);
        $this->assertStringNotContainsString('وصل متأخرًا', $this->productPage());
        $this->actingAs($this->owner)->post(route('online-stores.reviews.status', $two), ['status' => 'pending'])->assertSessionHasErrors('status');

        // الفلتر بالنجوم والترتيب في صفحة المنتج
        $this->actingAs($this->owner)->post(route('online-stores.reviews.status', $two), ['status' => 'published']);
        auth()->logout();
        $url = route('store.reviews', [$this->store->slug, $this->product->public_id]);
        $this->getJson($url.'?stars=2')->assertOk()->assertJson(['total' => 1, 'next' => null]);
        $this->assertStringContainsString('وصل متأخرًا', $this->getJson($url.'?sort=low')->json('html'));
        $this->getJson($url)->assertJson(['total' => 2]);
    }

    public function test_reviews_stay_on_and_other_merchants_cannot_moderate(): void
    {
        $this->rate($order = $this->complete($this->place()), 4);
        $review = ProductReview::sole();
        $this->store->update(['addons' => ['store_coupons'], 'reviews' => ['on' => false]]); // لا شيء يوقف التقييمات (TAS-3031)
        $this->assertStringContainsString('id="reviews"', $this->productPage());
        $this->getJson(route('store.reviews', [$this->store->slug, $this->product->public_id]))->assertOk();
        $this->get(route('store.review', $order->public_token))->assertOk()->assertDontSee('التقييم غير متاح في هذا المتجر.');

        $other = User::factory()->create(['establishment_id' => \App\Models\Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($other)->post(route('online-stores.reviews.status', $review), ['status' => 'hidden'])->assertNotFound();
        $this->assertSame('published', $review->fresh()->status);
    }

    public function test_review_request_message_is_sent_once_after_the_delay(): void
    {
        $order = $this->complete($this->place());
        $svc = app(ProductReviews::class);
        $this->assertSame(0, $svc->sendRequests()); // قبل مرور 24 ساعة
        $this->travel(25)->hours();
        $this->assertSame(1, $svc->sendRequests());
        $this->assertNotNull($order->fresh()->review_requested_at);
        $this->assertSame(0, $svc->sendRequests());
        $this->artisan('reviews:request')->assertSuccessful();
    }
}
