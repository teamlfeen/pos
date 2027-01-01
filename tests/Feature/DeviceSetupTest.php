<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Plan;
use App\Models\Printer;
use App\Models\User;
use App\Services\Printing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** إعداد الأجهزة (TAS-3383): شاشة أول فتح لنقطة البيع، واختبار الطابعة لمن يبيع، وصفحة خطوات التركيب العامة */
class DeviceSetupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $cashier;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
        $this->cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereIn('branch_id', $this->cashier->branchIds())->first();
    }

    private function devicePrinter(string $name = 'طابعة الإيصالات', string $paper = 'thermal80'): Printer
    {
        $this->actingAs($this->owner)->post(route('printers.store'), ['name' => $name, 'connection' => 'device', 'paper' => $paper])->assertSessionHasNoErrors();

        return Printer::where('establishment_id', $this->owner->establishment_id)->latest('id')->firstOrFail();
    }

    public function test_cashier_sees_every_device_with_the_register_print_settings(): void
    {
        $html = $this->actingAs($this->cashier)->get(route('pos.devices', ['register' => $this->register->id, 'first' => 1]))->assertOk()
            ->assertSee(__('إعداد الأجهزة'))->assertSee(__('طابعة الإيصالات'))->assertSee(__('قارئ الباركود'))->assertSee(__('درج النقود'))
            ->assertSee(__('طابعة ملصقات الباركود'))->assertSee(__('جهاز الشبكة (مدى)'))->assertSee(__('شاشة العميل'))
            ->assertSee(__('لم تُحدد طابعة للفواتير في هذا الصندوق'))
            ->assertSee(__('إنهاء الإعداد'))->assertSee(__('إكمال الإعداد لاحقًا'))
            ->assertSee(route('devices.guide').'#drawer', false)
            ->getContent();
        $this->assertStringContainsString('window.PRINT_CFG', $html);
        $this->assertStringContainsString($this->register->public_id, $html);
        $this->assertStringContainsString('<svg', $html); // رمز QR لصفحة الشرح
        // بعد الإعداد يعود إلى نقطة البيع على الصندوق نفسه، ولا روابط لإعدادات المدير
        $this->assertStringContainsString('href="'.e(route('pos', ['register' => $this->register->id])).'"', $html);
        $this->assertStringNotContainsString(route('printers.index'), $html);
    }

    public function test_the_pos_opens_device_setup_on_phones_too_and_lists_it_in_the_phone_actions_menu(): void
    {
        $html = $this->actingAs($this->cashier)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $menu = substr($html, strpos($html, 'data-pos-actions'), 6000); // قائمة «الإجراءات» على الجوال
        $this->assertStringContainsString('href="'.e(route('pos.devices', ['register' => $this->register->id])).'"', $menu);
        $this->assertStringContainsString(__('إعداد الأجهزة'), $menu);
        // التحويل عند أول فتح لا يشترط عرض الشاشة (أجهزة سونمي اليدوية بعرض 360)
        $this->assertMatchesRegularExpression("/getItem\('lfeen\.devices\.setup'\) && navigator\.onLine && !new URLSearchParams/", $html);
    }

    public function test_receipt_and_label_printers_can_be_tested_by_the_cashier_but_not_by_another_store(): void
    {
        $receipt = $this->devicePrinter();
        $label = $this->devicePrinter('ملصقات المستودع', 'thermal58');
        Printing::save($this->register->loadMissing('branch'), ['invoice' => ['printer_id' => $receipt->id, 'mode' => 'direct'], 'label' => ['printer_id' => $label->id]]);

        $html = $this->actingAs($this->cashier)->get(route('pos.devices', ['register' => $this->register->id]))->assertOk()
            ->assertSee('طابعة الإيصالات')->assertSee('ملصقات المستودع')
            ->assertSee('data-test="'.$receipt->id.'"', false)->assertSee('data-test="'.$label->id.'"', false)
            ->assertSee('data-pair="usb"', false)
            ->getContent();
        $this->assertStringContainsString('devices\/test\/'.$receipt->public_id, $html); // رابط صفحة الاختبار في سكربت الصفحة

        $this->actingAs($this->cashier)->get(route('pos.devices.test', $receipt))->assertOk()->assertSee('طابعة الإيصالات');

        auth()->logout();
        $this->signupStore([
            'store_name' => 'متجر آخر', 'owner_name' => 'خالد', 'email' => 'other@shop.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'retail',
        ])->assertRedirect();
        $other = User::where('email', 'other@shop.test')->first();
        $this->actingAs($other)->get(route('pos.devices.test', $receipt))->assertNotFound();
        $this->actingAs($other)->get(route('pos.devices'))->assertOk()->assertDontSee('طابعة الإيصالات «')->assertDontSee('data-test="'.$receipt->id.'"', false);
    }

    public function test_next_link_stays_inside_the_site(): void
    {
        $in = '/pos?register='.$this->register->id.'&tables=1';
        $this->actingAs($this->cashier)->get(route('pos.devices', ['register' => $this->register->id, 'next' => $in]))
            ->assertOk()->assertSee('data-next="'.e(url($in)).'"', false);
        foreach (['//evil.test/x', 'https://evil.test', '/\\evil.test'] as $bad) {
            $html = $this->actingAs($this->cashier)->get(route('pos.devices', ['register' => $this->register->id, 'next' => $bad]))->assertOk()->getContent();
            $this->assertStringNotContainsString('evil.test"', $html);
            $this->assertStringContainsString('data-next="'.e(route('pos', ['register' => $this->register->id])).'"', $html);
        }
    }

    public function test_pos_opens_the_setup_once_per_device_and_links_it_from_the_menu(): void
    {
        $html = $this->actingAs($this->owner)->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $this->assertStringContainsString("localStorage.getItem('lfeen.devices.setup')", $html);
        $this->assertStringContainsString('devices?register='.$this->register->id, $html); // التحويل إلى شاشة الإعداد عند أول فتح
        $this->assertStringContainsString('!window.LfeenApp && !window.LfeenPrint', $html); // لا تظهر داخل التطبيق (BUG-4671)
        $this->assertStringContainsString('href="'.e(route('pos.devices', ['register' => $this->register->id])).'"', $html);
        $this->assertStringContainsString('function cashDrawer()', $html);
        $this->assertStringContainsString(__('فتح الدرج'), $html); // المالك له صلاحية الحركات النقدية
    }

    public function test_user_without_sell_permission_cannot_open_it(): void
    {
        $user = User::where('establishment_id', $this->owner->establishment_id)->get()->first(fn (User $u) => ! $u->can('sell'));
        if (! $user) {
            $this->markTestSkipped('لا يوجد مستخدم بلا صلاحية البيع في بيانات التجربة');
        }
        $this->actingAs($user)->get(route('pos.devices'))->assertForbidden();
    }

    public function test_guide_is_public_in_arabic_and_english(): void
    {
        $this->get(route('devices.guide'))->assertOk()->assertSee(__('تركيب أجهزة نقطة البيع'))
            ->assertSee('id="printer"', false)->assertSee('id="drawer"', false)->assertSee('DK أو Cash Drawer');
        $this->get(route('devices.guide.en'))->assertOk()->assertSee('Setting up POS devices')->assertSee('Cash drawer')->assertDontSee('درج النقود');
    }
}
