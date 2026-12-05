<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Establishment;
use App\Models\User;
use App\Support\AiSetupPrompt;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** برومبت الإعداد بالذكاء الاصطناعي حسب نشاط التاجر (TAS-3049) */
class AiSetupPromptTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->est = $this->owner->establishment;
    }

    /** يجعل أنشطة المنشأة الفعّالة هي المطلوبة فقط ([mode, kind]…) */
    private function activities(array ...$acts): void
    {
        DB::table('activities')->where('establishment_id', $this->est->id)->update(['is_active' => false]);
        foreach ($acts as [$mode, $kind]) {
            DB::table('activities')->insert(['establishment_id' => $this->est->id, 'name' => $kind, 'mode' => $mode, 'kind' => $kind, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function prompt(string $lang = 'ar'): string
    {
        return AiSetupPrompt::for($this->est->refresh())->build($lang);
    }

    public function test_profile_follows_the_active_activity(): void
    {
        foreach ([[['retail', 'supermarket'], 'grocery'], [['restaurant', 'cafe'], 'restaurant'], [['retail', 'tailoring'], 'tailoring'],
            [['retail', 'event_rental'], 'rental'], [['retail', 'flowers'], 'gifting'], [['retail', 'car_dealer'], 'vehicles'], [['retail', 'electronics'], 'retail']] as [$act, $profile]) {
            $this->activities($act);
            $this->assertSame($profile, AiSetupPrompt::for($this->est->refresh())->profile(), $act[1]);
        }
    }

    public function test_restaurant_prompt_has_menu_steps_and_real_data(): void
    {
        $this->activities(['restaurant', 'cafe']);
        $text = $this->prompt();

        $this->assertStringContainsString('«'.$this->est->name.'»', $text);
        foreach (['`get_menu_design`', '`update_menu_design`', '`get_branch_menu`', '`get_menu_link`', '`update_menu_link`', '`save_category`', '`save_product`', 'dry_run', 'مقهى'] as $s) {
            $this->assertStringContainsString($s, $text, $s);
        }
        $this->assertStringContainsString(\App\Models\Branch::where('establishment_id', $this->est->id)->where('is_active', true)->value('name'), $text);
        $this->assertStringNotContainsString('`library_search`', $text);
        $this->assertStringNotContainsString('`create_store`', $text); // المتجر للتجزئة فقط
    }

    public function test_each_activity_gets_its_own_tools(): void
    {
        $this->activities(['retail', 'tailoring']);
        $this->assertStringContainsString('`save_order_field`', $t = $this->prompt());
        $this->assertStringNotContainsString('`update_menu_link`', $t);

        $this->activities(['retail', 'supermarket']);
        $this->assertStringContainsString('`library_add`', $t = $this->prompt());
        $this->assertStringContainsString('`update_prices`', $t);

        $this->activities(['retail', 'car_dealer']);
        $this->assertStringContainsString('`save_vehicle`', $this->prompt());

        $this->activities(['retail', 'flowers']);
        $this->assertStringContainsString('`update_gifting_settings`', $this->prompt());

        $this->activities(['retail', 'electronics']);
        $this->assertStringContainsString('`update_store_design`', $t = $this->prompt()); // المتجر الإلكتروني مفعّل
        $this->assertStringNotContainsString('`get_menu_design`', $t);
    }

    public function test_addons_limit_the_steps(): void
    {
        $this->activities(['retail', 'electronics']);
        $this->est->forceFill(['addons' => ['promotions']])->save();
        $t = $this->prompt();

        $this->assertStringContainsString('`save_promotion`', $t);
        $this->assertStringNotContainsString('`update_store_design`', $t);
        $this->assertStringNotContainsString('`update_loyalty_settings`', $t);
    }

    public function test_english_prompt_and_signup_brief(): void
    {
        $this->activities(['restaurant', 'cafe']);
        $settings = (array) $this->est->settings;
        $settings['onboarding']['brief'] = 'مقهى مختص في حي الملقا';
        $this->est->forceFill(['settings' => $settings])->save();

        $en = $this->prompt('en');
        $this->assertStringContainsString('You are my assistant', $en);
        $this->assertStringContainsString('Café', $en); // اسم النشاط مترجم
        $this->assertStringContainsString('`update_menu_link`', $en);
        $this->assertStringNotContainsString('أنت مساعدي', $en);
        $this->assertStringContainsString('مقهى مختص في حي الملقا', $this->prompt());
    }

    public function test_shown_on_ai_assistants_and_getting_started(): void
    {
        $this->activities(['restaurant', 'cafe']);
        $this->actingAs($this->owner);

        $this->get(route('ai-assistants.index'))->assertOk()->assertSee('data-ai-prompt', false)
            ->assertSee('data-prompt-text="ar"', false)->assertSee('data-prompt-text="en"', false)
            ->assertSee('https://claude.ai/new', false)->assertSee('https://chatgpt.com/', false)->assertSee('`update_menu_link`', false);

        $this->get(route('onboarding', 'products'))->assertOk()->assertSee('data-ai-prompt', false);
        $this->get(route('onboarding', 'payments'))->assertOk()->assertDontSee('data-ai-prompt', false);

        // من اختار الإعداد بالذكاء الاصطناعي يراه في كل خطوة
        $settings = (array) $this->est->settings;
        $settings['onboarding']['brief'] = 'مقهى';
        $this->est->forceFill(['settings' => $settings])->save();
        $this->get(route('onboarding', 'payments'))->assertOk()->assertSee('data-ai-prompt', false);
    }
}
