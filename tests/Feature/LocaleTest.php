<?php

namespace Tests\Feature;

use App\Models\Employee;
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

    private function linkEmployee(string $nationality): Employee
    {
        return Employee::create([
            'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->owner->establishment->branches()->value('id'), 'user_id' => $this->owner->id,
            'code' => 'EMP-LANG', 'name' => 'موظف اللغة', 'nationality' => $nationality, 'hire_date' => '2026-01-01', 'basic_salary' => 3000,
            'housing_allowance' => 0, 'transport_allowance' => 0, 'other_allowance' => 0, 'shift_start' => '09:00', 'shift_end' => '17:00', 'weekly_off' => [5],
        ]);
    }

    public function test_nationality_language_appears_only_for_a_linked_indian_or_bangladeshi_employee(): void
    {
        // بلا ملف موظف: العربية والإنجليزية فقط، والهندية مرفوضة
        $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()->assertDontSee('हिन्दी')->assertDontSee('বাংলা');
        $this->post(route('locale'), ['locale' => 'hi'])->assertSessionHasErrors('locale');

        // موظف هندي: قائمة فيها العربية والإنجليزية والهندية، لا البنغالية
        $emp = $this->linkEmployee('IN');
        $this->owner->unsetRelation('employee');
        $this->get(route('dashboard'))->assertOk()->assertSee('हिन्दी')->assertSee('English')->assertDontSee('বাংলা');
        $this->post(route('locale'), ['locale' => 'bn'])->assertSessionHasErrors('locale');
        $this->post(route('locale'), ['locale' => 'hi'])->assertSessionHasNoErrors();
        $this->assertSame('hi', $this->owner->fresh()->ui_prefs['locale']);

        $hi = json_decode(file_get_contents(lang_path('hi.json')), true);
        $this->get(route('dashboard'))->assertOk()->assertSee('<html lang="hi" dir="ltr">', false)->assertSee($hi['تسجيل الخروج']);

        // تغيّرت جنسيته إلى بنغلاديشي: تسقط الهندية إلى العربية، وتظهر البنغالية
        $emp->update(['nationality' => 'BD']);
        $this->owner->unsetRelation('employee');
        $this->get(route('dashboard'))->assertOk()->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('বাংলা')->assertDontSee('हिन्दी');
        $this->post(route('locale'), ['locale' => 'bn'])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertSee('<html lang="bn" dir="ltr">', false);

        // جنسية أخرى: العربية والإنجليزية فقط
        $emp->update(['nationality' => 'PK']);
        $this->owner->unsetRelation('employee');
        $this->get(route('dashboard'))->assertOk()->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('name="locale" value="en"', false)->assertDontSee('বাংলা');
    }

    public function test_untranslated_text_falls_back_to_english_not_arabic(): void
    {
        \Illuminate\Support\Facades\Lang::addLines(['*.نص تجريبي :n' => 'Sample text :n'], 'en');
        app()->setLocale('hi');
        $this->assertSame('Sample text 3', __('نص تجريبي :n', ['n' => 3]));
        $this->assertSame('The x field is required.', __('validation.required', ['attribute' => 'x']));
        app()->setLocale('ar');
        $this->assertSame('نص تجريبي 3', __('نص تجريبي :n', ['n' => 3]));
    }

    public function test_error_page_follows_the_interface_language(): void
    {
        $e = new \Symfony\Component\HttpKernel\Exception\HttpException(403);
        app()->setLocale('hi');
        $html = view('errors.403', ['exception' => $e])->render();
        $this->assertStringContainsString('<html lang="hi" dir="ltr">', $html);
        $this->assertStringContainsString(json_decode(file_get_contents(lang_path('hi.json')), true)['لا تملك صلاحية'], $html);
        app()->setLocale('ar');
        $this->assertStringContainsString('لا تملك صلاحية', view('errors.403', ['exception' => $e])->render());
    }
}
