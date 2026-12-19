<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** عناصر الإضافات في نافذة الصنف (BUG-4005): الاختيارية مربعات تُلغى ولو بخيار واحد، والراديو للإجبارية فقط، وبحجم مريح للمس */
class MenuModifierPickTest extends TestCase
{
    use RefreshDatabase;

    public function test_optional_groups_use_checkboxes_with_the_group_limit_and_larger_controls(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->signupStore([
            'store_name' => 'مطعم الإضافات', 'owner_name' => 'سالم', 'email' => 'mods@food.test', 'phone' => '0501112377',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $owner = User::where('email', 'mods@food.test')->first();
        $register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $owner->establishment_id))->first();
        auth()->logout();

        $this->get('/m/'.$register->branch->menu_token)->assertOk()
            ->assertSee('radio = single && g.min > 0', false)
            ->assertSee("type=\"\${radio ? 'radio' : 'checkbox'}\"", false)
            ->assertSee('function limitMods(g, changed = null)', false)
            ->assertSee('if (g) limitMods(g, e.target);', false)
            ->assertSee('.md-pick{width:1.375rem;height:1.375rem;', false)
            ->assertDontSee("type=\"\${single ? 'radio' : 'checkbox'}\"", false);
    }

    /** نقطة البيع على قاعدة المنيو (TAS-3603): الدائري للإجباري بخيار واحد، والاختيارية مربعات تُلغى، والخيار الواحد يلغي ما قبله */
    public function test_pos_modifier_dialog_follows_the_menu_rule(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $owner->branchIds())->firstOrFail();

        $this->actingAs($owner)->get(route('pos', ['register' => $register->id]))->assertOk()
            ->assertSee("type=\"\${one && g.min > 0 ? 'radio' : 'checkbox'}\"", false)
            ->assertSee("if (g?.max === 1 && !g.qty && e.target.checked) fs.querySelectorAll(':checked')", false)
            ->assertDontSee("type=\"\${one ? 'radio' : 'checkbox'}\"", false);
    }
}
