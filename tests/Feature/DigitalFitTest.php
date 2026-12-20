<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Product;
use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** المنتجات الرقمية لا تظهر لمطعم أو مقهى إلا إن كان فيه منتج رقمي فعلًا، والتجزئة تبقى كما هي (TAS-3646) */
class DigitalFitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function navRoutes(): array
    {
        return collect(Navigation::groups($this->owner->fresh(), false))->flatten(1)
            ->filter(fn ($i) => $i[0] && ($i[3] ?? false))->pluck(0)->all();
    }

    /** المنشأة مطعم فقط، بلا منتجات رقمية */
    private function restaurantOnly(): void
    {
        Activity::where('establishment_id', $this->owner->establishment_id)->update(['mode' => 'restaurant']);
        Product::withTrashed()->where(['establishment_id' => $this->owner->establishment_id, 'type' => 'digital'])->forceDelete();
    }

    public function test_retail_keeps_digital_products(): void
    {
        $this->assertTrue(Activity::where(['establishment_id' => $this->owner->establishment_id, 'mode' => 'retail', 'is_active' => true])->exists());
        $this->assertContains('digital.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('رموز أو ملف أو ترخيص');
    }

    public function test_restaurant_without_digital_products_hides_them(): void
    {
        $this->restaurantOnly();

        $this->assertNotContains('digital.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertDontSee('رموز أو ملف أو ترخيص')->assertSee('بوصفة، بلا مورّد');
    }

    public function test_restaurant_with_a_digital_product_still_sees_them(): void
    {
        $this->restaurantOnly();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->first();
        $p->update(['type' => 'digital']);

        $this->assertContains('digital.index', $this->navRoutes());
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('رموز أو ملف أو ترخيص');
    }
}
