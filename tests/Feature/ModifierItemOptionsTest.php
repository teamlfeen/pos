<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use App\Services\Modifiers;
use App\Services\StockService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** خيارات الإضافات من أصناف المتجر (TAS-3647): بكج الميكس يُبنى من نكهات الكوكيز الموجودة لا بكتابتها يدويًا */
class ModifierItemOptionsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Product $box;

    private Product $lotus;

    private Product $nutella;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'كوكيز الأصناف', 'owner_name' => 'سارة', 'email' => 'items@cookie.test', 'phone' => '0501112277',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect();
        auth()->logout();
        $this->owner = User::where('email', 'items@cookie.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $add = fn (array $p) => $this->actingAs($this->owner)->post(route('products.store'), $p + ['is_active' => 1])->assertSessionHasNoErrors();
        $add(['name' => 'بكج ميكس', 'sku' => 'MIX', 'type' => 'service', 'unit' => 'علبة', 'price' => 41]);
        $add(['name' => 'كوكيز لوتس', 'name_en' => 'Lotus cookie', 'sku' => 'LOT', 'type' => 'service', 'unit' => 'حبة', 'price' => 9]);
        $add(['name' => 'كوكيز نوتيلا', 'sku' => 'NUT', 'type' => 'stock', 'unit' => 'حبة', 'price' => 10, 'cost' => 3]);
        $get = fn (string $sku) => Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => $sku])->firstOrFail();
        [$this->box, $this->lotus, $this->nutella] = [$get('MIX'), $get('LOT'), $get('NUT')];
        app(StockService::class)->move($this->register->location_id, $this->nutella, 20, 'manual_fill', null, $this->owner, 3);
    }

    private function saveGroup(array $options)
    {
        return $this->actingAs($this->owner)->post(route('restaurant.modifiers.store'), [
            'name' => 'النكهات', 'kind' => 'multiple', 'required' => '1', 'min_select' => '2', 'max_select' => '2', 'allow_qty' => '1',
            'options' => $options, 'products' => [$this->box->id],
        ]);
    }

    private function opt(Product $item): ModifierOption
    {
        return ModifierOption::where('item_id', $item->id)->firstOrFail();
    }

    public function test_an_option_picked_from_the_store_items_takes_their_names_and_the_stock_item_deducts_itself(): void
    {
        $this->actingAs($this->owner)->get(route('restaurant.modifiers.index'))->assertOk()->assertSee('صنف من المتجر')->assertSee('كوكيز لوتس');

        // الاسم المرسل يُتجاهل: الخيار يحمل اسمي الصنف، والزيادة يحددها التاجر (0 داخل البكج)
        $this->saveGroup([['item_id' => $this->lotus->id, 'name' => 'أي شيء', 'price' => ''], ['item_id' => $this->nutella->id, 'price' => '1'], ['name' => 'كلاسيك']])
            ->assertRedirect(route('restaurant.modifiers.index'))->assertSessionHasNoErrors();
        $lotus = $this->opt($this->lotus);
        $this->assertSame(['كوكيز لوتس', 'Lotus cookie', '0.00', null], [$lotus->name, $lotus->name_en, $lotus->price, $lotus->product_id]);
        $nutella = $this->opt($this->nutella);
        $this->assertSame([$this->nutella->id, 1.0, '1.00'], [$nutella->product_id, (float) $nutella->quantity, $nutella->price]);
        $this->assertNull(ModifierOption::where('name', 'كلاسيك')->value('item_id'));

        // تعديل اسم الصنف ينتقل إلى خياره
        $this->lotus->update(['name' => 'كوكيز لوتس بالكراميل', 'name_en' => 'Caramel lotus cookie']);
        $this->assertSame(['كوكيز لوتس بالكراميل', 'Caramel lotus cookie'], [$lotus->fresh()->name, $lotus->fresh()->name_en]);

        // البيع يخصم النوتيلا نفسها بعدد ما اختير منها
        $picked = Modifiers::resolve($this->box->fresh(), [$nutella->id, $nutella->id]);
        $this->assertSame([$this->nutella->id => 2.0], Modifiers::parts($picked));
    }

    public function test_a_stopped_item_hides_its_option_everywhere_and_cannot_be_sold(): void
    {
        $this->saveGroup([['item_id' => $this->lotus->id], ['item_id' => $this->nutella->id]])->assertSessionHasNoErrors();
        $lotus = $this->opt($this->lotus);
        $this->lotus->update(['is_active' => false]);

        $this->assertTrue($lotus->fresh()->isOut());
        $this->expectException(ValidationException::class);
        Modifiers::resolve($this->box->fresh(), [$lotus->id, $this->opt($this->nutella)->id]);
    }

    public function test_the_cashier_and_the_staff_app_show_the_linked_item_image(): void
    {
        $this->saveGroup([['item_id' => $this->lotus->id], ['name' => 'كلاسيك']])->assertSessionHasNoErrors();
        $this->lotus->forceFill(['image_path' => 'products/1-lotus.webp'])->saveQuietly();
        $url = $this->lotus->fresh()->imageUrl();
        $this->assertNotNull($url);

        $pos = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->viewData('products')->firstWhere('id', $this->box->id);
        $this->assertEquals(['كوكيز لوتس' => $url, 'كلاسيك' => null], collect($pos['mods'][0]['options'])->pluck('img', 'name')->all());

        auth()->logout();
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'items@cookie.test', 'password' => 'Secret123', 'device_name' => 'iPad'])->assertOk()->json('token');
        $item = collect($this->getJson('/api/v1/products?register_id='.$this->register->id, ['Authorization' => 'Bearer '.$token])->assertOk()->json('data'))->firstWhere('id', $this->box->id);
        $this->assertEquals(['كوكيز لوتس' => $url, 'كلاسيك' => null], collect($item['modifiers'][0]['options'])->pluck('image', 'name')->all());
    }

    public function test_only_sellable_items_of_the_same_store_can_be_options(): void
    {
        $other = Product::where('establishment_id', '!=', $this->owner->establishment_id)->firstOrFail();
        $this->saveGroup([['item_id' => $other->id], ['name' => 'كلاسيك']])->assertSessionHasErrors('options');
        $this->assertSame(0, ModifierGroup::where('establishment_id', $this->owner->establishment_id)->where('name', 'النكهات')->count());
    }
}
