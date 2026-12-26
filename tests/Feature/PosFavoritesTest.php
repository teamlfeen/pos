<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\User;
use App\Services\PosFavorites;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** شريط «الأكثر استخدامًا» في نقطة البيع (TAS-3111) */
class PosFavoritesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $a;

    private Product $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        foreach (['A' => 'قهوة المفضلة', 'B' => 'شاي المفضلة'] as $sku => $name) {
            $this->actingAs($this->owner)->post(route('products.store'), ['name' => $name, 'sku' => 'FAV-'.$sku, 'type' => 'service', 'unit' => 'حبة', 'price' => 10, 'is_active' => 1])->assertSessionHasNoErrors();
        }
        [$this->a, $this->b] = [Product::where('sku', 'FAV-A')->firstOrFail(), Product::where('sku', 'FAV-B')->firstOrFail()];
        Cache::flush();
    }

    private function sell(Product $p): void
    {
        $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'cash', 'amount' => 20]],
        ])->assertSuccessful();
    }

    private function favorites(?int $branchId = null): array
    {
        Cache::flush();

        return PosFavorites::for($this->owner->establishment->fresh(), $branchId ?? (int) $this->register->branch_id);
    }

    public function test_branch_best_sellers_by_invoice_count_follow_the_pinned_items(): void
    {
        foreach ([$this->a, $this->a, $this->a, $this->b] as $p) {
            $this->sell($p);
        }
        $top = $this->favorites()['top'];
        $this->assertContains($this->a->id, $top);
        $this->assertContains($this->b->id, $top);
        $this->assertLessThan(array_search($this->b->id, $top), array_search($this->a->id, $top));

        // فرع آخر لا يرى مبيعات هذا الفرع، والمبيعات الأقدم من 30 يومًا لا تُحسب
        $other = Branch::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->register->branch_id)->value('id');
        if ($other) {
            $this->assertNotContains($this->a->id, $this->favorites((int) $other)['top']);
        }
        Invoice::whereHas('items', fn ($q) => $q->where('product_id', $this->a->id))->update(['issued_at' => now()->subDays(PosFavorites::DAYS + 1)]);
        $this->assertNotContains($this->a->id, $this->favorites()['top']);

        // المثبت أولًا ويُحذف من الأكثر مبيعًا، والصنف الموقوف يسقط من المثبتة
        $this->putJson(route('pos-favorites.update'), ['ids' => [$this->b->id, $this->a->id]])->assertOk()->assertJson(['pinned' => [$this->b->id, $this->a->id]]);
        $fav = $this->favorites();
        $this->assertSame([$this->b->id, $this->a->id], $fav['pinned']);
        $this->assertNotContains($this->b->id, $fav['top']);
        $this->b->update(['is_active' => false]);
        $this->assertSame([$this->a->id], $this->favorites()['pinned']);
    }

    public function test_pinning_needs_settings_and_the_stores_own_items(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->actingAs($cashier)->putJson(route('pos-favorites.update'), ['ids' => [$this->a->id]])->assertForbidden();

        $foreign = Product::where('establishment_id', '!=', $this->owner->establishment_id)->value('id');
        $this->actingAs($this->owner)->putJson(route('pos-favorites.update'), ['ids' => [$foreign]])->assertStatus(422);
        $this->putJson(route('pos-favorites.update'), ['ids' => range(1, PosFavorites::PINNED_MAX + 1)])->assertStatus(422);
        $this->putJson(route('pos-favorites.update'), ['ids' => []])->assertOk()->assertJson(['pinned' => []]);
    }

    public function test_pos_shows_the_bar_and_only_settings_users_can_customise_it(): void
    {
        $this->actingAs($this->owner)->putJson(route('pos-favorites.update'), ['ids' => [$this->a->id]])->assertOk();
        $this->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="favBox"', false)->assertSee('id="favDlg"', false)->assertSee('Shift+F1..F9')
            ->assertSee('"pinned":['.$this->a->id.']', false);

        $cashier = User::where('email', 'cashier@lfeen.test')->firstOrFail();
        $this->actingAs($cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()
            ->assertSee('id="favBox"', false)->assertDontSee('id="favDlg"', false);
    }

    public function test_the_staff_app_gets_the_bar_of_the_register_branch_pinned_first(): void
    {
        foreach ([$this->a, $this->a, $this->b] as $p) {
            $this->sell($p);
        }
        $this->actingAs($this->owner)->putJson(route('pos-favorites.update'), ['ids' => [$this->b->id]])->assertOk();
        Cache::flush();
        Sanctum::actingAs($this->owner);

        $row = collect($this->getJson('/api/v1/registers')->assertOk()->json('data'))->firstWhere('id', $this->register->id);
        $this->assertSame([$this->b->id], $row['favorites']['pinned']);
        $this->assertSame([$this->b->id, $this->a->id], array_slice($row['favorites']['ids'], 0, 2));
        $this->assertNotContains($this->b->id, $row['favorites']['top']);
        $this->assertLessThanOrEqual(PosFavorites::MAX, count($row['favorites']['ids']));
    }
}
