<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-2908: البطاقات بالارتفاع الكامل، ووضع ملء الشاشة، واختصارات تعمل على ويندوز */
class PosFocusModeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    private function pos(): string
    {
        $register = CashRegister::whereHas('openSession')->first();

        return $this->actingAs($this->owner)->get(route('pos', ['register' => $register->id]))->assertOk()->getContent();
    }

    public function test_focus_bar_shows_store_identity_register_shift_and_cashier(): void
    {
        $html = $this->pos();
        $register = CashRegister::whereHas('openSession')->first();
        $bar = substr($html, strpos($html, 'id="focusBar"'), 3000);

        $this->assertStringContainsString($this->owner->establishment->name, $bar);
        $this->assertStringContainsString($register->name, $bar);
        $this->assertStringContainsString('وردية منذ', $bar);
        $this->assertStringContainsString($this->owner->name, $bar);
        $this->assertStringContainsString('POS.focusMode(false)', $bar);
        $this->assertStringContainsString('id="focusBtn"', $html);
        // يُخفي القائمة الجانبية والرأس، ويحجز مفاتيح F في ملء الشاشة، ويُحفظ لكل جهاز
        $this->assertStringContainsString('html.pos-focus .side-rail, html.pos-focus #topBar', $html);
        $this->assertStringContainsString("localStorage.getItem('pos.focus')", $html);
        $this->assertStringContainsString('navigator.keyboard?.lock?.(LOCK_KEYS)', $html);
    }

    public function test_cards_fill_the_screen_height_with_the_cart_scrolling_inside(): void
    {
        $html = $this->pos();

        foreach (['id="posGrid"', 'id="cartCard"', 'id="sideCard"', 'id="sideFoot"', '#posGrid { height: calc(100dvh - var(--posTop'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        $this->assertStringNotContainsString('lg:max-h-[calc(100dvh-16rem)]', $html);
        // أزرار الدفع داخل الذيل الثابت
        $foot = substr($html, strpos($html, 'id="sideFoot"'), 4000);
        $this->assertStringContainsString('id="payBtn"', $foot);
    }

    public function test_shortcuts_use_key_codes_and_have_alt_alternatives(): void
    {
        $html = $this->pos();
        $dialog = substr($html, strpos($html, 'id="keysDlg"'), strpos($html, '</dialog>', strpos($html, 'id="keysDlg"')) - strpos($html, 'id="keysDlg"'));

        foreach (['Alt+S', 'Alt+C', 'Alt+H', 'Alt+L', 'Alt+R', 'Alt+Q', 'Alt+M', 'Alt+Enter', 'ملء الشاشة', 'البديل بـ Alt'] as $needle) {
            $this->assertStringContainsString($needle, $dialog);
        }
        // الحروف بـ e.code (تعمل بالتخطيط العربي)، وAltGr لا يُعدّ Alt
        $this->assertStringContainsString("!e.getModifierState?.('AltGraph')", $html);
        $this->assertStringContainsString('alt ? byAlt[e.code]', $html);
        $this->assertStringNotContainsString("e.key === 'ح'", $html);
        // حقل المسح (فيه التركيز دائمًا) يترك Alt+Enter لملء الشاشة بدل أن يفتح الدفع
        $this->assertStringContainsString("if (e.key !== 'Enter' || e.altKey) return;", $html);

        // الإنجليزية
        $html = $this->actingAs($this->owner)->withSession(['locale' => 'en'])->get(route('pos', ['register' => CashRegister::whereHas('openSession')->first()->id]))->getContent();
        $this->assertStringContainsString('Exit full screen', $html);
        $this->assertStringContainsString('use the Alt alternative', $html);
    }
}
