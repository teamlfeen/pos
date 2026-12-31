<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** طريقة التحضير في المنيو (TAS-4284): الجاهز يُسخَّن ويُكسر ويؤكل، والمفرزن يُفتح ويُخبز، بقصة متحركة في نافذة الصنف */
class MenuPrepStoryTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Branch $branch;

    private Product $cookie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مخبز القصص', 'owner_name' => 'سالم', 'email' => 'prep@cookies.test', 'phone' => '0501114284',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'prep@cookies.test')->first();
        $est = $this->owner->establishment_id;
        $this->branch = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $est))->first()->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'كوكيز ريد فلفت', 'sku' => 'RV', 'type' => 'service', 'unit' => 'حبة', 'price' => 7, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->cookie = Product::where(['establishment_id' => $est, 'sku' => 'RV'])->firstOrFail();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function values(): array
    {
        return collect($this->cookie->load('units', 'barcodes', 'branchPrices', 'components')->formValues())
            ->only(['name', 'name_en', 'sku', 'type', 'unit', 'price', 'cost', 'category_id'])->all() + ['is_active' => 1, 'menu_form' => 1];
    }

    private function menu()
    {
        return $this->get(route('branch.menu', $this->branch->fresh()->menu_token ?: tap($this->branch)->renewMenuToken()->menu_token))->assertOk();
    }

    public function test_product_form_saves_prep_with_kind_defaults_and_clears_it(): void
    {
        $this->get(route('products'))->assertOk()->assertSee('name="prep_kind"', false)->assertSee('name="prep_minutes"', false)->assertSee('name="prep_temp"', false)
            ->assertSee('مفرزن: يُفتح ويُخبز في الفرن');

        // الجاهز بلا مدة: دقيقة واحدة، والحرارة لا تُحفظ له
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_kind' => 'ready', 'prep_temp' => 200])->assertSessionHasNoErrors();
        $this->assertSame(['kind' => 'ready'], $this->cookie->fresh()->prep);
        $this->assertSame(['kind' => 'ready', 'minutes' => 1, 'temp' => null], $this->cookie->fresh()->prepInfo());

        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_kind' => 'frozen', 'prep_minutes' => 14])->assertSessionHasNoErrors();
        $this->assertSame(['kind' => 'frozen', 'minutes' => 14, 'temp' => 180], $this->cookie->fresh()->prepInfo());
        $this->assertEquals(['prep_kind' => 'frozen', 'prep_minutes' => 14, 'prep_temp' => null], array_intersect_key($this->cookie->fresh()->formValues(), array_flip(['prep_kind', 'prep_minutes', 'prep_temp'])));

        // حفظ بلا قسم المنيو لا يمس الإعداد، وبلا نوع يمحوه
        $this->put(route('products.update', $this->cookie), array_diff_key($this->values(), ['menu_form' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('frozen', $this->cookie->fresh()->prep['kind']);
        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_kind' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->cookie->fresh()->prep);

        $this->put(route('products.update', $this->cookie), $this->values() + ['prep_kind' => 'grill', 'prep_minutes' => 999, 'prep_temp' => 20])->assertSessionHasErrors(['prep_kind', 'prep_minutes', 'prep_temp']);
    }

    public function test_menu_item_carries_prep_and_the_story_with_both_kinds(): void
    {
        $this->menu()->assertDontSee('\u0022prep\u0022:{', false);
        $this->cookie->forceFill(['prep' => ['kind' => 'frozen', 'minutes' => 12, 'temp' => 190]])->save();
        $this->menu()->assertSee('\u0022prep\u0022:{\u0022kind\u0022:\u0022frozen\u0022,\u0022minutes\u0022:12,\u0022temp\u0022:190}', false)
            ->assertSee('id="mPrepBtn"', false)->assertSee('id="mStory"', false)
            ->assertSee('data-ps="ready-1"', false)->assertSee('data-ps="frozen-2"', false)
            ->assertSee('سخّنها :n في المايكرويف')->assertSee('اخبزها على :temp° لمدة :n')->assertSee('شاهد طريقة الخَبز في البيت');

        $en = json_decode(file_get_contents(lang_path('en.json')), true);
        foreach (['اشتريتها جاهزة', 'سخّنها :n في المايكرويف', 'اكسرها نصفين', 'قطعة قطعة… بالهناء', 'افتح الكيس', 'صفّها على الصينية', 'اخبزها على :temp° لمدة :n', 'اتركها دقيقتين ثم قدّمها',
            'شاهد طريقة التسخين والأكل', 'شاهد طريقة الخَبز في البيت', 'أعد القصة', 'طريقة التحضير في المنيو', 'جاهز: يُسخَّن في المايكرويف ويؤكل', 'مفرزن: يُفتح ويُخبز في الفرن'] as $k) {
            $this->assertArrayHasKey($k, $en, $k);
        }
    }
}
