<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\ProductRelation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** TAS-3950: «اشترِها معًا» في صفحة المنتج: المنتج مع حتى 3 مكملات تُضاف مباشرة ومتوفرة، بإجمالي وزر واحد */
class StoreBuyTogetherTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Category $cat;

    private Product $shirt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $est = $this->owner->establishment_id;
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'wear', 'name' => 'متجر الأزياء', 'is_active' => true, 'pickup' => true]);
        $this->cat = Category::create(['establishment_id' => $est, 'name' => 'تخفيضات الموسم']);
        $sub = Category::create(['establishment_id' => $est, 'name' => 'قمصان', 'parent_id' => $this->cat->id]);
        $this->shirt = Product::create(['establishment_id' => $est, 'sku' => 'W-1', 'name' => 'قميص قطن', 'price' => 79, 'category_id' => $sub->id, 'type' => 'service', 'is_active' => true]);
    }

    private function complement(string $sku, string $name, float $price, array $extra = []): Product
    {
        $p = Product::create($extra + ['establishment_id' => $this->shirt->establishment_id, 'sku' => $sku, 'name' => $name, 'price' => $price, 'category_id' => $this->shirt->category_id, 'type' => 'service', 'is_active' => true]);
        ProductRelation::create(['establishment_id' => $p->establishment_id, 'product_id' => $this->shirt->id, 'related_id' => $p->id, 'kind' => 'complement']);

        return $p;
    }

    private function page(): string
    {
        return $this->get(route('store.product', ['wear', $this->shirt->public_id]))->assertOk()->getContent();
    }

    public function test_product_with_complements_offers_them_together(): void
    {
        $belt = $this->complement('W-2', 'حزام جلد', 45);
        $socks = $this->complement('W-3', 'جوارب', 15);
        $html = $this->page();
        $this->assertStringContainsString('data-bundle>', $html);
        $this->assertStringContainsString('data-bundle-main>', $html);
        $this->assertStringContainsString('data-bundle-item="'.$belt->id.'" data-price="45"', $html);
        $this->assertStringContainsString('data-bundle-item="'.$socks->id.'" data-price="15"', $html);
        $this->assertStringContainsString(__('أضف المحدد إلى السلة'), $html);
        $this->followingRedirects()->get(route('store.product', ['wear', $this->shirt->public_id]).'?lang=en')->assertSee('Buy them together')->assertSee('Add selected to cart');
    }

    public function test_at_most_three_complements_join_the_bundle(): void
    {
        foreach (range(1, 4) as $i) {
            $this->complement('C-'.$i, 'مكمل '.$i, 10 * $i);
        }
        $html = $this->page();
        $this->assertSame(3, substr_count($html, 'data-bundle-item="'));
        $this->assertStringContainsString('مكمل 4', $html); // الرابع يبقى في البطاقات تحتها
    }

    public function test_no_bundle_without_complements(): void
    {
        $this->assertStringNotContainsString('data-bundle>', $this->page());
    }
}
