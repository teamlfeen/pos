<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** عدّاد الكمية في بطاقة الصنف (TAS-3395): الإضافة تظهر في البطاقة نفسها بدل شريط أعلى الشاشة، وبنمط أزرار المنيو */
class MenuCardStepperTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_cards_get_an_in_card_quantity_stepper_instead_of_a_top_toast(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signupStore([
            'store_name' => 'مطعم العدّاد', 'owner_name' => 'سالم', 'email' => 'stepper@food.test', 'phone' => '0501112299',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'stepper@food.test')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->first();
        $this->actingAs($owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->put(route('menu-settings.update', $register->branch), ['ordering' => ['pickup' => ['on' => 1]]])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/m/'.$register->branch->menu_token)->assertOk()
            ->assertSee('data-add="', false)
            ->assertSee('function paintSteps(pop)', false)
            ->assertSee('function stepLine(id, dir)', false)
            // العدّاد يأخذ شكل زر الإضافة ونمطه من تصميم المنيو، وزر السلة يرتد عند الإضافة
            ->assertSee('.md :is(.btn,[data-add],[data-step],', false)
            ->assertSee('.md-bump{animation:mdBump', false)
            ->assertDontSee("toast(MENU[id].name + ' ✓')", false)
            // زر «أضف إلى السلة» في نافذة الصنف بارتفاع 56px وخط أكبر (TAS-3434)
            ->assertSee('btn btn-primary h-14 min-w-0 flex-1 justify-between', false);
    }
}
