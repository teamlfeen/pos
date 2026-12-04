<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Product;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\RentalCatalog;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TAS-3019: معدات الإيجار أصناف في المخزون — بطاقة الصنف مصدر الاسم والصور والوصف والمواصفات، وقسم «الإيجار» فيها
 * يُنشئ إعداد المعدة (الأسعار والتأمين والقطع والملحقات)، والمعدات القديمة تحصل على بطاقة دون مساس بعقودها وأسعارها.
 */
class RentalCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    private function product(array $extra = []): array
    {
        return $extra + ['name' => 'درل كهربائي', 'sku' => 'DRL-1', 'type' => 'service', 'unit' => 'حبة', 'price' => 0, 'is_active' => 1,
            'description' => 'درل احترافي للخرسانة والحديد', 'specs_form' => 1, 'specs' => [['label' => 'القدرة', 'value' => '850 واط', 'label_en' => 'Power', 'value_en' => '850 W']],
            'rental_form' => 1, 'rental' => 'rent', 'rental_rate_day' => 40, 'rental_rate_week' => 200, 'rental_deposit' => 150, 'rental_tracking' => 'serial', 'rental_serials' => "DR-01\nDR-02"];
    }

    private function itemFor(string $sku): RentalItem
    {
        $p = Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('sku', $sku)->firstOrFail();

        return RentalItem::where('card_product_id', $p->id)->firstOrFail();
    }

    public function test_rental_section_of_the_product_card_creates_and_updates_the_equipment(): void
    {
        $this->post(route('products.store'), $this->product())->assertSessionHasNoErrors();
        $item = $this->itemFor('DRL-1');
        $card = $item->card;
        $this->assertSame(['درل كهربائي', 'rent', 2, 40.0, 150.0], [$item->name, $card->rental, $item->fleet(), (float) $item->rate_day, (float) $item->deposit]);
        $this->assertSame('850 واط', $card->specs[0]['value']);
        // صنف الفاتورة المخفي غير بطاقة الصنف
        $this->assertNotSame($item->product_id, $item->card_product_id);
        $this->assertSame('RENT-'.$item->public_id, Product::withTemplates()->find($item->product_id)->sku);

        // تعديل الاسم والأسعار من البطاقة، وبلا سعر = خطأ على حقل البطاقة
        $this->put(route('products.update', $card), $this->product(['name' => 'درل بوش', 'rental_rate_day' => 45, 'rental_serials' => "DR-01\nDR-02\nDR-03"]))->assertSessionHasNoErrors();
        $item->refresh();
        $this->assertSame(['درل بوش', 45.0, 3], [$item->name, (float) $item->rate_day, $item->fleet()]);
        $this->assertSame(['DR-01', 'DR-02', 'DR-03'], $item->units()->pluck('serial')->all()); // القطع القائمة تبقى بأرقامها
        $this->put(route('products.update', $card), $this->product(['rental_rate_day' => '', 'rental_rate_week' => '']))->assertSessionHasErrors('rental_rate_day');

        // إيقاف الإيجار يوقف المعدة ولا يحذفها، والاسم يتزامن ولو حُفظت البطاقة بلا قسم الإيجار
        $this->put(route('products.update', $card), $this->product(['rental' => 'none']))->assertSessionHasNoErrors();
        $this->assertFalse($item->fresh()->is_active);
        $this->assertNull($card->fresh()->rental);
        $plain = collect($this->product(['name' => 'درل ماكيتا']))->except(['rental_form', 'rental'])->all();
        $this->put(route('products.update', $card), $plain)->assertSessionHasNoErrors();
        $this->assertSame('درل ماكيتا', $item->fresh()->name);
    }

    public function test_equipment_added_from_the_equipment_page_gets_a_product_card_kept_in_sync(): void
    {
        $this->post(route('rentals.items.store'), ['name' => 'سقالة حديد', 'category' => 'سقالات', 'tracking' => 'quantity', 'quantity' => 10, 'rate_day' => 25, 'notes' => 'تُسلَّم مفككة'])->assertSessionHasNoErrors();
        $item = RentalItem::where('establishment_id', $this->owner->establishment_id)->where('name', 'سقالة حديد')->firstOrFail();
        $card = $item->card;
        $this->assertSame(['سقالة حديد', 'سقالات', 'rent', false], [$card->name, $card->category->name, $card->rental, (bool) $card->is_sellable]);
        $this->put(route('rentals.items.update', $item), ['name' => 'سقالة 2م', 'category' => 'سقالات', 'tracking' => 'quantity', 'quantity' => 10, 'rate_day' => 25])->assertSessionHasNoErrors();
        $this->assertSame('سقالة 2م', $card->fresh()->name);
        $this->get(route('rentals.items'))->assertOk()->assertSee('بطاقة الصنف');
    }

    public function test_existing_equipment_is_migrated_to_product_cards_without_touching_prices(): void
    {
        $item = RentalItem::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مولد 5 ك.ف', 'category' => 'مولدات', 'tracking' => 'quantity', 'quantity' => 2,
            'rate_day' => 300, 'deposit' => 500, 'notes' => 'يعمل بالديزل']);
        $this->assertNull($item->card_product_id);
        RentalItem::query()->whereNull('card_product_id')->each(fn (RentalItem $i) => RentalCatalog::card($i));
        $item->refresh();
        $this->assertNotNull($item->card_product_id);
        $this->assertSame(['مولد 5 ك.ف', 'مولدات', 'يعمل بالديزل'], [$item->card->name, $item->card->category->name, $item->card->description]);
        $this->assertSame([300.0, 500.0, 2], [(float) $item->rate_day, (float) $item->deposit, $item->fleet()]);
        // تشغيل الترحيل مرة أخرى لا يُنشئ بطاقة ثانية
        RentalCatalog::card($item);
        $this->assertSame(1, Product::withTemplates()->where('establishment_id', $this->owner->establishment_id)->where('name', 'مولد 5 ك.ف')->count());
    }

    public function test_menu_and_rental_point_show_details_and_suggest_accessories(): void
    {
        $this->post(route('products.store'), ['name' => 'سلك توصيل 20م', 'sku' => 'CBL-1', 'type' => 'service', 'unit' => 'حبة', 'price' => 0, 'is_active' => 1,
            'rental_form' => 1, 'rental' => 'rent', 'rental_rate_day' => 10, 'rental_tracking' => 'quantity', 'rental_quantity' => 5])->assertSessionHasNoErrors();
        $cable = $this->itemFor('CBL-1');
        $this->post(route('products.store'), $this->product(['rental_accessories' => [$cable->id], 'rental_notes' => 'ملاحظة داخلية للفريق']))->assertSessionHasNoErrors();
        $drill = $this->itemFor('DRL-1');
        $this->assertSame([$cable->id], $drill->accessories->pluck('id')->all());

        // المعدة لا تكون ملحقًا لنفسها، والملحق من منشأة أخرى يُتجاهل
        RentalCatalog::syncAccessories($drill, [$drill->id, $cable->id, 999999]);
        $this->assertSame([$cable->id], $drill->fresh()->accessories->pluck('id')->all());

        $this->put(route('rentals.settings.menu'), ['on' => 1, 'pickup' => 1, 'delivery' => 0, 'delivery_fee' => 0, 'lead_hours' => 2])->assertSessionHasNoErrors();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->owner->branchIds())->firstOrFail();
        $branch = Branch::findOrFail($register->branch_id);
        $token = $branch->menu_token ?: tap($branch)->renewMenuToken()->menu_token;

        $pos = $this->get(route('rentals.pos', ['register' => $register->id]))->assertOk()->getContent();
        $this->assertStringContainsString('acc\\u0022:['.$cable->id.']', $pos);
        $this->assertStringContainsString('accHint', $pos);

        auth()->logout();
        $this->withHeader('Accept-Language', 'ar')->get(route('rental.menu', $token))->assertOk()
            ->assertSee('درل احترافي للخرسانة والحديد')->assertSee('850 واط')->assertSee('يُستأجر معها عادة')->assertSee('+ سلك توصيل 20م', false)
            ->assertDontSee('ملاحظة داخلية للفريق');
        $this->withHeader('Accept-Language', 'en')->get(route('rental.menu', $token))->assertOk()->assertSee('Power')->assertSee('850 W');
    }
}
