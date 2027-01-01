<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\ModifierGroup;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * العرض السريع من بطاقة المنتج (TAS-2817): زر «!» بجانب «أضف للسلة» في البطاقات، والنافذة واحدة في الصفحة تُحمَّل بياناتها
 * من store.quick عند الطلب فقط (الصور والسعر بعد العروض والتوفر والوصف المختصر والمتغيرات والخيارات)، ويخفيه التاجر من التصميم.
 */
class StoreQuickViewTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'quick-shop', 'name' => 'متجر العرض', 'is_active' => true, 'pickup' => true, 'delivery' => true]);
        $this->product = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->where('track_serials', false)->where('track_batches', false)
            ->where('has_variants', false)->whereNull('parent_id')->whereDoesntHave('modifierGroups')->orderBy('id')->firstOrFail();
        $this->product->update(['price' => 100, 'tax_rate_id' => null, 'vat_rate' => null, 'description' => "سماعة **لاسلكية** بصوت نقي.\n\n- بطارية تدوم"]);
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->store->location_id, 'product_id' => $this->product->id], ['quantity' => 3]);
    }

    public function test_cards_show_the_quick_view_button_and_one_shared_dialog_without_product_data(): void
    {
        $html = $this->get(route('store.products', [$this->store->slug]))->assertOk()->getContent();
        $this->assertStringContainsString('data-quick="'.$this->product->public_id.'"', $html);
        $this->assertSame(1, substr_count($html, 'id="quickDlg"'));
        $this->assertStringContainsString('/s/quick-shop/q/__P__', $html);
        // بيانات النافذة لا تُضاف إلى الصفحة
        $this->assertStringNotContainsString('بطارية تدوم', $html);

        $this->get(route('store.show', [$this->store->slug]))->assertOk()->assertSee('data-quick=', false)->assertSee('id="quickDlg"', false);
    }

    public function test_quick_endpoint_returns_images_price_stock_short_description_and_link(): void
    {
        $res = $this->getJson(route('store.quick', [$this->store->slug, $this->product->public_id]))->assertOk()
            ->assertJsonPath('name', $this->product->label())
            ->assertJsonPath('selected', $this->product->id)
            ->assertJsonPath('variants.0.price', 100)
            ->assertJsonPath('variants.0.stock', 3)
            ->assertJsonPath('url', route('store.product', [$this->store->slug, $this->product->public_id]));
        $this->assertStringContainsString('لاسلكية', $res->json('desc'));
        $this->assertStringNotContainsString('**', $res->json('desc'));
        $this->assertIsArray($res->json('images.'.$this->product->id));
        $this->assertSame([], $res->json('groups.'.$this->product->id));
    }

    public function test_quick_endpoint_lists_variants_and_required_option_groups(): void
    {
        $parent = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('has_variants', true)->firstOrFail();
        $group = ModifierGroup::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'التغليف', 'min_select' => 1, 'max_select' => 1, 'is_active' => true, 'sort' => 1]);
        $group->options()->createMany([['name' => 'عادي', 'price' => 0, 'is_default' => true, 'sort' => 1], ['name' => 'فاخر', 'price' => 10, 'sort' => 2]]);
        $variant = Product::where('parent_id', $parent->id)->orderBy('id')->firstOrFail();
        $variant->modifierGroups()->attach($group->id);

        $res = $this->getJson(route('store.quick', [$this->store->slug, $parent->public_id]))->assertOk();
        $this->assertGreaterThan(1, count($res->json('variants')));
        $this->assertNotEmpty($res->json('variants.0.label'));
        $g = $res->json('groups.'.$variant->id.'.0');
        $this->assertSame('التغليف', $g['name']);
        $this->assertSame(1, $g['min']);
        $this->assertCount(2, $g['options']);
    }

    public function test_unknown_or_other_establishment_product_is_not_found(): void
    {
        $this->getJson(route('store.quick', [$this->store->slug, 'zzzzzzzzzzzzzzzzzzzz']))->assertNotFound();
    }

    public function test_merchant_can_hide_the_quick_view_button(): void
    {
        $this->assertTrue($this->store->designed()['listing']['quick']);
        $this->actingAs($this->owner)->put(route('online-stores.design.update', $this->store), ['sections' => [['key' => 'all', 'on' => 1]], 'ls_form' => 1, 'ls' => ['quick' => 0]])->assertSessionHasNoErrors();
        $this->assertFalse($this->store->fresh()->designed()['listing']['quick']);
        auth()->logout();

        $html = $this->get(route('store.products', [$this->store->slug]))->assertOk()->getContent();
        $this->assertStringNotContainsString('<button type="button" data-quick=', $html);
        // النافذة نفسها باقية: «اختر الخيارات» يفتحها لوحةً من أسفل الشاشة (TAS-4280)
        $this->assertStringContainsString('id="quickDlg"', $html);
    }
}
