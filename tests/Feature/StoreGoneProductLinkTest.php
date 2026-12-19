<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/**
 * رابط منتج قديم (BUG-3255): المنتج الذي حُذف أو أُوقف أو استُبدل برمز جديد يحوّل الزائر إلى منتجات المتجر نفسه مع تنبيه،
 * بدل صفحة خطأ عامة. والعرض السريع (JSON) يبقى 404.
 */
class StoreGoneProductLinkTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'gone-shop', 'name' => 'متجر الروابط', 'is_active' => true, 'pickup' => true]);
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('has_variants', false)->whereNull('parent_id')->orderBy('id')->firstOrFail();
    }

    public function test_unknown_product_link_redirects_to_the_store_products_with_a_notice(): void
    {
        $this->get(route('store.product', [$this->store->slug, 'zzzzzzzzzzzzzzzzzzzz']))
            ->assertRedirect(route('store.products', $this->store->slug))
            ->assertSessionHas('status', 'هذا المنتج لم يعد متاحًا في المتجر — تصفّح المنتجات المتاحة.');

        $this->followingRedirects()->get(route('store.product', [$this->store->slug, 'zzzzzzzzzzzzzzzzzzzz']))
            ->assertOk()->assertSee('هذا المنتج لم يعد متاحًا في المتجر');
    }

    public function test_cut_or_malformed_product_link_stays_in_the_store(): void
    {
        foreach (['89up0dflbqw6', '12345', 'abc-def', 'ABC_def.x'] as $code) {
            $this->get('/s/'.$this->store->slug.'/p/'.$code)->assertRedirect(route('store.products', $this->store->slug))
                ->assertSessionHas('status', 'هذا المنتج لم يعد متاحًا في المتجر — تصفّح المنتجات المتاحة.');
        }
        $this->get('/s/no-such-store/p/12345')->assertNotFound(); // متجر غير موجود يبقى 404
    }

    public function test_hidden_or_deleted_product_redirects_and_a_live_one_still_opens(): void
    {
        $url = route('store.product', [$this->store->slug, $this->product->public_id]);
        $this->get($url)->assertOk();

        $this->product->update(['is_active' => false]);
        $this->get($url)->assertRedirect(route('store.products', $this->store->slug));

        $this->product->delete();
        $this->get($url)->assertRedirect(route('store.products', $this->store->slug));
    }

    public function test_product_of_another_store_owner_is_not_shown_and_quick_view_stays_404(): void
    {
        $foreign = Product::where('establishment_id', '!=', $this->store->establishment_id)->value('public_id');
        if ($foreign) {
            $this->get(route('store.product', [$this->store->slug, $foreign]))->assertRedirect(route('store.products', $this->store->slug));
        }
        $this->getJson(route('store.quick', [$this->store->slug, 'zzzzzzzzzzzzzzzzzzzz']))->assertNotFound();
    }
}
