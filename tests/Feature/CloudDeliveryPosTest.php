<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\User;
use App\Services\RegisterSessionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** كاشير المطعم السحابي (TAS-2997): التوصيل فقط (والاستلام إن فُعّل)، وموقع العميل من الخريطة بمنطقة التوصيل، وظهوره في التذكرة */
class CloudDeliveryPosTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    private Product $meal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطبخ السحابة', 'owner_name' => 'سالم', 'email' => 'cloud@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        auth()->logout();
        $this->owner = User::where('email', 'cloud@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        app(RegisterSessionService::class)->open($this->register, 0, $this->owner);
        $this->branch = $this->register->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'وجبة دجاج', 'sku' => 'M1', 'type' => 'service', 'unit' => 'حبة', 'price' => 25, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->meal = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'M1'])->first();
    }

    /** فرع سحابي (بلا موقع محل) بمنطقة توصيل مضلعة حول وسط الرياض */
    private function cloud(array $ordering = []): void
    {
        $this->branch->forceFill(['site_type' => 'cloud', 'menu_ordering' => array_replace_recursive([
            'delivery' => ['on' => true, 'zones' => [['name' => 'وسط الرياض', 'shape' => 'polygon', 'points' => [[24.65, 46.62], [24.65, 46.74], [24.78, 46.74], [24.78, 46.62]], 'fee' => 10, 'min' => 0]]],
        ], $ordering)])->save();
    }

    private function send(array $body)
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.orders.store'), $body + [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->meal->id, 'quantity' => 1]],
        ]);
    }

    private function bar(): string
    {
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $at = strpos($html, 'id="rBar"');

        return substr($html, $at, strpos($html, 'id="rOrder"', $at) - $at);
    }

    public function test_cloud_branch_shows_delivery_only_and_pickup_when_enabled(): void
    {
        $normal = $this->bar();
        foreach (['dine_in', 'takeaway', 'pickup', 'delivery'] as $svc) {
            $this->assertStringContainsString('data-svc="'.$svc.'"', $normal);
        }

        $this->cloud();
        $bar = $this->bar();
        $this->assertStringContainsString('data-svc="delivery"', $bar);
        foreach (['dine_in', 'takeaway', 'pickup'] as $svc) {
            $this->assertStringNotContainsString('data-svc="'.$svc.'"', $bar);
        }
        $this->assertStringContainsString('id="rMapBtn"', $bar);
        $this->assertStringContainsString('id="rDelMark"', $bar);
        $this->assertStringContainsString('repeat(1, minmax(0, 1fr))', $bar);

        $this->cloud(['pickup' => ['on' => true]]);
        $bar = $this->bar();
        $this->assertStringContainsString('data-svc="pickup"', $bar);
        $this->assertStringNotContainsString('data-svc="takeaway"', $bar);
    }

    public function test_server_rejects_dine_in_and_takeaway_in_a_cloud_branch(): void
    {
        $this->cloud();
        $this->send(['service' => 'dine_in'])->assertStatus(422)->assertJsonValidationErrors('service');
        $this->send(['service' => 'takeaway'])->assertStatus(422)->assertJsonValidationErrors('service');
        $this->send(['service' => 'pickup', 'delivery' => ['phone' => '0551234567']])->assertStatus(422)->assertJsonValidationErrors('service');
        $this->assertSame(0, RestaurantOrder::where('branch_id', $this->branch->id)->count());
    }

    public function test_delivery_location_from_the_map_is_saved_with_its_zone(): void
    {
        $this->cloud();
        $res = $this->send(['service' => 'delivery', 'delivery' => [
            'phone' => '0551234567', 'name' => 'نورة', 'address' => 'حي العليا، شارع التحلية', 'landmark' => 'بجوار المسجد',
            'lat' => 24.7201234, 'lng' => 46.6801234, 'zone' => 'منطقة مزورة',
        ]])->assertCreated();

        $order = RestaurantOrder::where('branch_id', $this->branch->id)->latest('id')->first();
        $d = $order->delivery;
        $this->assertSame('وسط الرياض', $d['zone'], 'المنطقة تُحسب في الخادم لا من الطلب');
        $this->assertEqualsWithDelta(24.720123, $d['lat'], 0.0000001);
        $this->assertSame('https://maps.google.com/?q=24.720123,46.680123', $d['map']);
        $this->assertSame('بجوار المسجد', $d['landmark']);
        $this->assertStringContainsString('منطقة وسط الرياض', (string) $order->deliveryLine());

        $ticket = $res->json('ticket_urls.0') ?? $res->json('ticket_url');
        if ($ticket) {
            $this->actingAs($this->owner)->get($ticket)->assertOk()->assertSee('بجوار المسجد')->assertSee('منطقة وسط الرياض')->assertSee('data:image', false);
        }
    }

    public function test_location_outside_the_delivery_zones_is_rejected(): void
    {
        $this->cloud();
        // جدة، خارج دائرة الرياض
        $this->send(['service' => 'delivery', 'delivery' => ['phone' => '0551234567', 'lat' => 21.5433, 'lng' => 39.1728]])
            ->assertStatus(422)->assertJsonValidationErrors('delivery.lat');
        $this->send(['service' => 'delivery', 'delivery' => ['phone' => '0551234567', 'lat' => 24.72]])
            ->assertStatus(422)->assertJsonValidationErrors('delivery.lng');
    }

    public function test_branch_without_zones_keeps_the_location_without_a_zone(): void
    {
        $this->send(['service' => 'delivery', 'delivery' => ['phone' => '0551234567', 'address' => 'حي النرجس', 'lat' => 21.5433, 'lng' => 39.1728]])->assertCreated();
        $d = RestaurantOrder::where('branch_id', $this->branch->id)->latest('id')->first()->delivery;
        $this->assertArrayNotHasKey('zone', $d);
        $this->assertSame('https://maps.google.com/?q=21.5433,39.1728', $d['map']);
        // وطلب بلا موقع يبقى بعنوانه النصي كما كان
        $this->send(['service' => 'delivery', 'delivery' => ['phone' => '0551234567', 'address' => 'حي الملقا']])->assertCreated();
        $this->assertArrayNotHasKey('lat', RestaurantOrder::where('branch_id', $this->branch->id)->latest('id')->first()->delivery);
    }
}
