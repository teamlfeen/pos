<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\User;
use App\Services\CustomerScreens;
use App\Support\CustomerScreenDesign;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** تخصيص شاشة العميل لكل تاجر (TAS-3478): التصميم العام والخاص بالفرع، والشرائح، والمعاينة، والشاشة المربوطة */
class CustomerScreenDesignTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->register = CashRegister::forUser($this->owner)->where('is_active', true)->orderBy('id')->firstOrFail();
    }

    private function form(array $over = []): array
    {
        return array_replace_recursive([
            'branch' => 'default', 'template' => 'auto', 'color' => null, 'seconds' => 8, 'done_seconds' => 45,
            'show' => array_fill_keys(array_keys(CustomerScreenDesign::SHOW), 1),
        ], $over);
    }

    private function display()
    {
        return $this->actingAs($this->owner)->get(route('pos.display', ['register' => $this->register->id]))->assertOk();
    }

    public function test_the_screen_keeps_its_old_look_until_the_merchant_designs_it(): void
    {
        $this->display()->assertSee(__('أهلًا بك في'))->assertSee(__('شكرًا لك'))->assertSee('id="vat"', false)
            ->assertSee(__('سجّل بجوالك'))->assertDontSee('cs-slide absolute', false);
        $this->get(route('customer-screen.edit'))->assertOk()->assertSee(__('شرائح وقت الانتظار'))->assertSee(__('بهوية المتجر'));
    }

    public function test_the_general_design_shows_on_every_screen_with_its_texts_slides_and_hidden_parts(): void
    {
        $this->actingAs($this->owner)->put(route('customer-screen.save'), $this->form([
            'template' => 'brand', 'color' => '#0F766E', 'welcome' => 'حياك الله في', 'welcome_en' => 'Welcome to',
            'tagline' => 'قهوة مختصة تُحمَّص يوميًا', 'thanks' => 'شكرًا لزيارتك', 'thanks_note' => 'نسعد بك مرة أخرى',
            'done_seconds' => 15, 'show' => ['vat' => 0, 'qr' => 0],
            'slides_add' => [UploadedFile::fake()->image('a.jpg', 1600, 900), UploadedFile::fake()->image('b.png', 1600, 900)],
        ]))->assertRedirect(route('customer-screen.edit'))->assertSessionHas('status');

        $d = CustomerScreenDesign::defaults($this->owner->establishment->fresh());
        $this->assertSame('brand', $d['template']);
        $this->assertSame('#0f766e', $d['color']);
        $this->assertCount(2, $d['slides']);
        $this->assertFalse($d['show']['vat']);
        foreach ($d['slides'] as $p) {
            Storage::disk('local')->assertExists($p);
        }

        // الشرائح تحل محل الترحيب، ونصوص الشكر وما أُخفي ولون المتجر
        $this->display()->assertSee('cs-slide absolute', false)->assertSee(route('menu.media', basename($d['slides'][0])), false)
            ->assertSee('شكرًا لزيارتك')->assertSee('نسعد بك مرة أخرى')->assertDontSee('id="vat"', false)
            ->assertSee('--color-brand-600:#0f766e', false)->assertSee('DONE_MS = 15000', false)
            ->assertSee("classList.toggle('dark', false)", false);

        // بلا شرائح: عبارة الترحيب والسطر التعريفي، وبالإنجليزية نصها
        $this->put(route('customer-screen.save'), $this->form(['template' => 'dark', 'welcome' => 'حياك الله في', 'welcome_en' => 'Welcome to', 'tagline' => 'قهوة مختصة', 'slides_keep' => []]));
        foreach ($d['slides'] as $p) {
            Storage::disk('local')->assertMissing($p); // الشرائح المحذوفة لا تبقى في التخزين
        }
        $this->display()->assertSee('حياك الله في')->assertSee('قهوة مختصة')->assertDontSee('cs-slide absolute', false)->assertSee("classList.toggle('dark', true)", false);
    }

    public function test_a_branch_can_have_its_own_design_or_follow_the_general_one(): void
    {
        $branch = $this->register->branch;
        $this->actingAs($this->owner)->put(route('customer-screen.save'), $this->form(['welcome' => 'أهلًا في كل فروعنا']));
        $this->put(route('customer-screen.save'), $this->form(['branch' => $branch->public_id, 'mode_follow' => 'custom', 'welcome' => 'أهلًا في فرعنا']))
            ->assertRedirect(route('customer-screen.edit', ['branch' => $branch->public_id]));
        $this->assertTrue(CustomerScreenDesign::custom($branch->fresh()));
        $this->display()->assertSee('أهلًا في فرعنا')->assertDontSee('أهلًا في كل فروعنا');

        // فرع آخر يتبع التصميم العام
        $other = Branch::where('establishment_id', $branch->establishment_id)->whereKeyNot($branch->id)->first();
        if ($other) {
            $this->assertSame('أهلًا في كل فروعنا', CustomerScreenDesign::for($other)['welcome']);
        }

        // العودة إلى العام تحذف شريحة الفرع
        $this->put(route('customer-screen.save'), $this->form(['branch' => $branch->public_id, 'mode_follow' => 'custom', 'slides_add' => [UploadedFile::fake()->image('c.jpg', 1280, 720)]]));
        $slide = CustomerScreenDesign::for($branch->fresh())['slides'][0];
        $this->put(route('customer-screen.save'), ['branch' => $branch->public_id, 'mode_follow' => 'default'])->assertSessionHas('status');
        $this->assertNull($branch->fresh()->customer_screen);
        Storage::disk('local')->assertMissing($slide);
        $this->display()->assertSee('أهلًا في كل فروعنا');
    }

    public function test_the_paired_screen_on_another_device_uses_the_design(): void
    {
        $this->actingAs($this->owner)->put(route('customer-screen.save'), $this->form(['thanks' => 'ممتنون لك', 'show' => ['join' => 0]]));
        $p = CustomerScreens::open('Android');
        CustomerScreens::claim($this->register, $this->owner, $p->short_code);
        auth()->logout();
        $this->get(route('screens.show', $p->fresh()->secret))->assertOk()->assertSee('ممتنون لك')->assertDontSee(__('امسح الرمز وسجّل اسمك وجوالك لتُحفظ فاتورتك باسمك.'));
    }

    public function test_the_preview_renders_each_state_with_the_draft_and_rejects_bad_input(): void
    {
        $this->actingAs($this->owner);
        $this->post(route('customer-screen.preview'), $this->form(['welcome' => 'مسودة الترحيب', 'state' => 'idle']))->assertOk()->assertSee('مسودة الترحيب');
        $this->post(route('customer-screen.preview'), $this->form(['state' => 'sale', 'lang' => 'en']))->assertOk()->assertSee('Specialty coffee')->assertSee('"type":"cart"', false);
        $this->post(route('customer-screen.preview'), $this->form(['state' => 'done', 'thanks' => 'شكر المسودة']))->assertOk()->assertSee('شكر المسودة')->assertSee('INV-1024');
        // صورة مختارة قبل الحفظ تظهر ولا تُحفظ
        $this->post(route('customer-screen.preview'), $this->form(['slides_add' => [UploadedFile::fake()->image('d.jpg', 800, 450)]]))->assertOk()->assertSee('data:image/webp;base64,', false);
        $this->assertSame([], CustomerScreenDesign::defaults($this->owner->establishment->fresh())['slides']);
        $this->postJson(route('customer-screen.preview'), $this->form(['template' => 'neon']))->assertStatus(422)->assertJsonValidationErrors('template');
        $this->put(route('customer-screen.save'), $this->form(['color' => 'red']))->assertSessionHasErrors('color');
    }

    public function test_slides_are_limited_and_only_settings_users_can_design(): void
    {
        $this->actingAs($this->owner)->put(route('customer-screen.save'), $this->form([
            'slides_add' => array_map(fn ($i) => UploadedFile::fake()->image("s$i.jpg", 640, 360), range(1, CustomerScreenDesign::SLIDES_MAX + 1)),
        ]))->assertSessionHasErrors('slides_add');

        $cashier = User::where('email', 'cashier@sabeel.test')->firstOrFail();
        $this->actingAs($cashier)->get(route('customer-screen.edit'))->assertForbidden();
        $this->put(route('customer-screen.save'), $this->form())->assertForbidden();
        $this->post(route('customer-screen.preview'), $this->form())->assertForbidden();
    }
}
