<?php

namespace Tests\Feature;

use App\Mail\BackInStock;
use App\Models\CashRegister;
use App\Models\Location;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\MessageCredits;
use App\Services\StockAlerts;
use App\Services\StockService;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** «نبّهني عند التوفر» للمنتجات النافدة في المتجر الإلكتروني (TAS-2781) */
class StockAlertsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        MessageCredits::move($this->owner->establishment_id, 'grant', 10); // رسائل العملاء الثانوية من رصيد المنشأة (TAS-2883)
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'stock_source' => 'location',
            'slug' => 'alert-shop', 'name' => 'متجر التنبيه', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>', 0)->pluck('product_id'))->firstOrFail();
        $this->empty($this->product);
        $this->customer = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-ALR', 'name' => 'عميل التنبيه', 'phone' => '0551112244', 'is_customer' => true]);
        Mail::fake();
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    /** الصنف نافد في موقع المتجر */
    private function empty(Product $p): void
    {
        DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('product_id', $p->id)->update(['quantity' => 0]);
    }

    private function restock(Product $p, float $qty = 3, ?int $location = null): void
    {
        DB::transaction(fn () => app(StockService::class)->move($location ?? $this->store->location_id, $p, $qty, 'adjustment', null, $this->owner));
    }

    public function test_out_of_stock_cards_and_product_page_offer_notify_me_instead_of_a_disabled_button(): void
    {
        $this->get($this->url('show'))->assertOk()->assertSee('data-notify="'.$this->product->public_id.'"', false)->assertSee('window.Notify', false)->assertSee('id="notifyDlg"', false);
        $this->get($this->url('products'))->assertOk()->assertSee('data-notify="'.$this->product->public_id.'"', false)->assertDontSee('disabled>'.__('غير متوفر'), false);
        $html = $this->get($this->url('product', [$this->product->public_id]))->assertOk()->getContent();
        $this->assertStringContainsString("dataset.notify = cur.pid", $html);
        $this->assertStringContainsString('data-buy-bar', $html);
    }

    public function test_guest_registers_by_phone_or_email_once_per_contact(): void
    {
        $pid = $this->product->public_id;
        $this->postJson($this->url('stock-alert'), ['product' => $pid, 'phone' => '+966 55 000 1122'])->assertOk()->assertJson(['ok' => true, 'via' => 'phone', 'ids' => null]);
        $this->postJson($this->url('stock-alert'), ['product' => $pid, 'phone' => '0550001122'])->assertOk();
        $this->postJson($this->url('stock-alert'), ['product' => $pid, 'email' => 'Guest@Example.com'])->assertOk()->assertJson(['via' => 'email']);
        $this->assertSame(['p:0550001122', 'e:guest@example.com'], StockAlert::orderBy('id')->pluck('contact')->all());

        $this->postJson($this->url('stock-alert'), ['product' => $pid])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson($this->url('stock-alert'), ['product' => $pid, 'phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson($this->url('stock-alert'), ['product' => 'nope00', 'phone' => '0550001122'])->assertUnprocessable()->assertJsonValidationErrors('product');
    }

    public function test_an_available_product_cannot_be_registered(): void
    {
        $this->restock($this->product, 2);
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'phone' => '0550001122'])->assertUnprocessable()->assertJsonValidationErrors('product');
        $this->assertSame(0, StockAlert::count());
    }

    public function test_signed_in_customer_is_registered_with_the_account_phone_and_the_page_knows_it(): void
    {
        $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id]);
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id])->assertOk()->assertJson(['via' => 'phone', 'ids' => [$this->product->public_id]]);
        $alert = StockAlert::firstOrFail();
        $this->assertSame($this->customer->id, $alert->party_id);
        $this->assertSame('0551112244', $alert->phone);
        $this->get($this->url('show'))->assertSee('"'.$this->product->public_id.'"', false);
        $this->assertStringContainsString('SERVER = ["'.$this->product->public_id.'"]', $this->get($this->url('products'))->getContent());
    }

    public function test_restock_in_the_store_source_sends_one_notice_with_the_product_link(): void
    {
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => 'buyer@example.com'])->assertOk();
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'phone' => '0550001122'])->assertOk();

        // كمية في موقع خارج مصدر المتجر لا تُرسل شيئًا
        $other = Location::where('branch_id', '!=', $this->store->branch_id)->where('is_active', true)->first()
            ?? Location::create(['branch_id' => $this->store->branch_id, 'name' => 'مستودع آخر', 'type' => 'warehouse', 'is_active' => true]);
        $this->restock($this->product, 5, $other->id);
        $this->assertSame(2, StockAlert::whereNull('notified_at')->count());
        Mail::assertNothingSent();

        $this->restock($this->product, 3);
        $this->assertSame(0, StockAlert::whereNull('notified_at')->count());
        Mail::assertSent(BackInStock::class, fn (BackInStock $m) => $m->hasTo('buyer@example.com') && str_contains($m->url, '/s/alert-shop/p/'.$this->product->public_id)
            && str_contains($m->render(), 'made-with-lfeen?from='.$this->product->establishment_id));

        // مرة واحدة فقط
        $this->restock($this->product, 2);
        $this->assertSame(0, StockAlerts::notify());
        Mail::assertSentCount(1);
    }

    public function test_registering_again_after_a_notice_rearms_the_alert(): void
    {
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => 'buyer@example.com'])->assertOk();
        $this->restock($this->product, 1);
        $this->empty($this->product);
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => 'buyer@example.com'])->assertOk();
        $this->assertSame(1, StockAlert::count());
        $this->assertNull(StockAlert::first()->notified_at);
        $this->restock($this->product, 1);
        Mail::assertSentCount(2);
    }

    public function test_variant_and_template_alerts_follow_their_options(): void
    {
        $shoe = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('sku', 'SHOE')->firstOrFail();
        $variants = Product::where('parent_id', $shoe->id)->orderBy('variant_sort')->get();
        $variants->each(fn ($v) => $this->empty($v));
        [$a, $b] = [$variants[0], $variants[1]];

        $this->postJson($this->url('stock-alert'), ['product' => $shoe->public_id, 'email' => 'any@example.com'])->assertOk();
        $this->postJson($this->url('stock-alert'), ['product' => $a->public_id, 'email' => 'size@example.com'])->assertOk();

        // خيار آخر يعود: ينبَّه طالب «أي خيار» فقط، والرابط يفتح الخيار المحدد لطالبه
        $this->restock($b, 2);
        Mail::assertSent(BackInStock::class, fn ($m) => $m->hasTo('any@example.com') && str_ends_with($m->url, '/p/'.$shoe->public_id));
        Mail::assertNotSent(BackInStock::class, fn ($m) => $m->hasTo('size@example.com'));

        $this->restock($a, 1);
        Mail::assertSent(BackInStock::class, fn ($m) => $m->hasTo('size@example.com') && str_ends_with($m->url, '/p/'.$shoe->public_id.'?v='.$a->public_id));
    }

    public function test_guest_requests_are_limited_per_ip(): void
    {
        foreach (range(1, StockAlerts::MAX_PER_IP_HOUR) as $i) {
            $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => "g{$i}@example.com"])->assertOk();
        }
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => 'more@example.com'])->assertUnprocessable();
    }

    public function test_merchant_sees_waiting_requests_per_product(): void
    {
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'email' => 'a@example.com'])->assertOk();
        $this->postJson($this->url('stock-alert'), ['product' => $this->product->public_id, 'phone' => '0550001122'])->assertOk();

        $this->actingAs($this->owner)->get(route('online-stores.stock-alerts'))->assertOk()
            ->assertSee($this->product->name)->assertSee('<span class="badge badge-warn">2</span>', false)->assertSee(__('نافد'));
        $this->get(route('online-stores.index'))->assertOk()->assertSee('data-stock-alerts-link', false);
        $this->assertContains('stock_alerts', array_column(Alerts::for($this->owner), 'key'));

        // متجر منشأة أخرى لا يظهر
        $this->assertSame(1, $this->get(route('online-stores.stock-alerts'))->viewData('rows')->count());
    }
}
