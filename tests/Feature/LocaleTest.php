<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** زر اللغة في الرأس، وزر التنقل الواحد بين لوحة التحكم والإعدادات */
class LocaleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_arabic_by_default_and_the_choice_is_saved_on_the_account(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('name="locale" value="en"', false);

        $this->from(route('dashboard'))->post(route('locale'), ['locale' => 'en'])->assertRedirect(route('dashboard'));
        $this->assertSame('en', $this->owner->fresh()->ui_prefs['locale']);
        $this->get(route('dashboard'))->assertOk()->assertSee('<html lang="en" dir="ltr">', false)->assertSee('name="locale" value="ar"', false);

        $this->post(route('locale'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
        $this->post(route('locale'), ['locale' => 'ar']);
        $this->assertSame('ar', $this->owner->fresh()->ui_prefs['locale']);
    }

    public function test_guest_choice_lives_in_the_session(): void
    {
        $this->post(route('locale'), ['locale' => 'en'])->assertRedirect();
        $this->assertSame('en', session('locale'));
    }

    public function test_header_has_one_switch_between_dashboard_and_settings(): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->assertSee('title="الإعدادات"', false)->assertDontSee('>التشغيل<', false);
        $this->get(route('settings.home'))->assertOk()->assertSee('title="لوحة التحكم"', false);
    }

    public function test_english_login_and_forgot_password_links_set_the_language(): void
    {
        $this->get(route('login.en'))->assertRedirect(route('login'));
        $this->assertSame('en', session('locale'));
        $this->get(route('login'))->assertOk()->assertSee('<html lang="en" dir="ltr">', false);
        $this->get(route('password.request.en'))->assertRedirect(route('password.request'));
        $this->get(route('welcome.en'))->assertOk()->assertSee(route('login.en'), false);
    }
}
