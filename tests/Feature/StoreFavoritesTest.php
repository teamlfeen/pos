<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\Product;
use App\Models\StoreFavorite;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** مفضلة عميل المتجر، وأزرار المشاركة والتفضيل بجانب عنوان المنتج (TAS-2776) */
class StoreFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    private Product $product;

    private Party $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'fav-shop', 'name' => 'متجر المفضلة', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
        $this->product = Product::where('establishment_id', $owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->whereNull('parent_id')
            ->whereIn('id', DB::table('stock_levels')->where('location_id', $this->store->location_id)->where('quantity', '>', 0)->pluck('product_id'))->firstOrFail();
        $this->customer = Party::create(['establishment_id' => $owner->establishment_id, 'kind' => 'individual', 'code' => 'C-FAV', 'name' => 'عميلة المفضلة', 'phone' => '0551112233', 'is_customer' => true]);
    }

    private function url(string $name, array $params = []): string
    {
        return route('store.'.$name, [$this->store->slug, ...$params], false);
    }

    private function signIn(): void
    {
        $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id]);
    }

    public function test_product_page_has_share_whatsapp_and_heart_beside_the_title_and_cards_have_a_heart(): void
    {
        $html = $this->get($this->url('product', [$this->product->public_id]))->assertOk()->getContent();
        $actions = substr($html, strpos($html, 'data-product-actions'), 4000);
        $this->assertStringContainsString('id="shareBtn"', $actions);
        $this->assertStringContainsString('wa.me/?text=', $actions);
        $this->assertStringContainsString('data-fav="'.$this->product->public_id.'"', $actions);
        // العنوان والأيقونات في صف واحد قبل السعر، ولا أزرار مشاركة تحت أزرار الشراء
        $this->assertLessThan(strpos($html, 'id="price"'), strpos($html, 'data-product-actions'));
        $this->assertSame(1, substr_count($html, 'id="shareBtn"'));

        $this->get($this->url('show'))->assertOk()->assertSee('data-fav="'.$this->product->public_id.'"', false)
            ->assertSee('data-fav-link', false)->assertSee('window.Fav', false);
    }

    public function test_guest_favorites_live_on_the_device_and_the_page_renders_them_from_the_link(): void
    {
        $this->postJson($this->url('favorite'), ['product' => $this->product->public_id, 'on' => true])->assertUnauthorized();
        $this->postJson($this->url('favorites.sync'), ['ids' => [$this->product->public_id]])->assertUnauthorized();

        $this->get($this->url('favorites'))->assertOk()->assertSee('لا توجد منتجات في المفضلة')->assertSee('const GUEST = []', false);
        $this->get($this->url('favorites', ['ids' => $this->product->public_id.',bad!id']))->assertOk()
            ->assertSee('data-fav-item="'.$this->product->public_id.'"', false)->assertSee($this->product->label());
    }

    public function test_customer_toggles_a_favorite_and_variants_are_saved_by_their_template(): void
    {
        $this->signIn();
        $this->postJson($this->url('favorite'), ['product' => $this->product->public_id, 'on' => true])->assertOk()->assertJson(['ids' => [$this->product->public_id]]);
        $this->postJson($this->url('favorite'), ['product' => $this->product->public_id, 'on' => true])->assertOk()->assertJsonCount(1, 'ids');

        $shoe = Product::withTemplates()->where('establishment_id', $this->store->establishment_id)->where('sku', 'SHOE')->firstOrFail();
        $variant = Product::where('parent_id', $shoe->id)->firstOrFail();
        $this->postJson($this->url('favorite'), ['product' => $variant->public_id, 'on' => true])->assertOk()->assertJson(['ids' => [$shoe->public_id, $this->product->public_id]]);
        $this->assertDatabaseHas('store_favorites', ['online_store_id' => $this->store->id, 'party_id' => $this->customer->id, 'product_id' => $shoe->id]);

        $this->get($this->url('favorites'))->assertOk()->assertSee('data-fav-item="'.$shoe->public_id.'"', false)
            ->assertSee('data-fav-item="'.$this->product->public_id.'"', false)->assertSee('"'.$shoe->public_id.'"', false);

        $this->postJson($this->url('favorite'), ['product' => $this->product->public_id, 'on' => false])->assertOk()->assertExactJson(['ids' => [$shoe->public_id]]);
    }

    public function test_device_favorites_merge_into_the_account_and_stay_per_store(): void
    {
        $this->signIn();
        StoreFavorite::create(['online_store_id' => $this->store->id, 'party_id' => $this->customer->id, 'product_id' => $this->product->id]);
        $other = Product::where('establishment_id', $this->store->establishment_id)->whereNull('parent_id')->where('id', '!=', $this->product->id)->firstOrFail();
        $foreign = Product::withoutGlobalScopes()->where('establishment_id', '!=', $this->store->establishment_id)->value('public_id');

        $ids = $this->postJson($this->url('favorites.sync'), ['ids' => array_values(array_filter([$this->product->public_id, $other->public_id, $foreign, 'missing123']))])->assertOk()->json('ids');
        $this->assertEqualsCanonicalizing([$this->product->public_id, $other->public_id], $ids);

        // متجر آخر للمنشأة نفسها: مفضلة مستقلة
        $second = $this->store->replicate()->fill(['slug' => 'fav-shop-two', 'name' => 'متجر ثانٍ']);
        $second->save();
        $this->get(route('store.favorites', [$second->slug], false))->assertOk()->assertSee('لا توجد منتجات في المفضلة')->assertSee('SERVER = []', false);
    }

    public function test_favorites_page_shows_back_in_stock_once(): void
    {
        $this->signIn();
        StoreFavorite::create(['online_store_id' => $this->store->id, 'party_id' => $this->customer->id, 'product_id' => $this->product->id]);
        $levels = DB::table('stock_levels')->where('product_id', $this->product->id)->pluck('quantity', 'location_id');
        DB::table('stock_levels')->where('product_id', $this->product->id)->update(['quantity' => 0]);

        $this->get($this->url('favorites'))->assertOk()->assertSee('data-out="1"', false)->assertSee('data-restocked="0"', false);
        $this->assertNotNull(StoreFavorite::first()->out_seen_at);

        foreach ($levels as $id => $q) {
            DB::table('stock_levels')->where('product_id', $this->product->id)->where('location_id', $id)->update(['quantity' => $q]);
        }
        $this->get($this->url('favorites'))->assertOk()->assertSee('data-out="0"', false)->assertSee('data-restocked="1"', false);
        $this->assertNull(StoreFavorite::first()->out_seen_at);
        $this->get($this->url('favorites'))->assertOk()->assertSee('data-restocked="0"', false)->assertDontSee('data-restocked="1"', false);
    }

    public function test_favorites_page_and_menu_in_english(): void
    {
        $this->signIn();
        $this->get($this->url('favorites', ['lang' => 'en']))->assertRedirect();
        $this->get($this->url('favorites'))->assertOk()->assertSee('Wishlist')->assertSee('Your wishlist is empty');
    }
}
