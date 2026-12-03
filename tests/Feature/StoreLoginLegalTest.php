<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\OnlineStore;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

/** طلبا حسن 03/12 على المتجر: الشروط والخصوصية في نافذة منبثقة من نافذة الدخول، ورأس صفحة المنتجات فوق التصفية */
class StoreLoginLegalTest extends TestCase
{
    use RefreshDatabase;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        $est = User::where('email', 'admin@sabeel.test')->value('establishment_id');
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'legal-shop', 'name' => 'متجر الشروط', 'is_active' => true, 'pickup' => true]);
    }

    public function test_login_links_open_the_legal_text_in_a_popup_with_relative_urls(): void
    {
        $html = $this->get(route('store.login', $this->store->slug, false))->assertOk()->getContent();

        $this->assertStringContainsString('href="/terms" data-legal-peek', $html);
        $this->assertStringContainsString('href="/privacy" data-legal-peek', $html);
        $this->assertStringContainsString('id="legalDlg"', $html);
        $this->assertStringContainsString('mt-5 text-center text-xs', $html);
        $this->assertMatchesRegularExpression('/id="l-phone"[^>]*class="[^"]*text-left/', $html);

        // الصفحة نفسها تعيد جزء النافذة فقط مع هيدر X-Peek، والصفحة الكاملة بدونه
        $this->get('/terms', ['X-Peek' => '1'])->assertOk()->assertSee('data-peek-body', false)->assertDontSee('<!DOCTYPE html>', false);
        $this->get('/privacy', ['X-Peek' => '1'])->assertOk()->assertSee('data-peek-body', false);
        $this->get('/terms')->assertOk()->assertSee('<!DOCTYPE html>', false);
    }

    public function test_checkout_consent_agrees_to_the_terms_and_privacy_in_a_popup(): void
    {
        $this->store->update(['require_login' => false]);
        $html = $this->get(route('store.checkout', $this->store->slug, false))->assertOk()->getContent();
        preg_match('/<p[^>]*data-consent-note>(.*?)<\/p>/s', $html, $m);
        $this->assertNotEmpty($m, 'data-consent-note');
        $this->assertStringContainsString('بإتمام الطلب توافق على', $m[1]);
        $this->assertStringContainsString('>الشروط والأحكام</a>', $m[1]);
        $this->assertStringContainsString('href="/privacy" target="_blank" rel="noopener" data-legal-peek', $m[1]);
        $this->assertStringContainsString('id="legalDlg"', $html);

        // سياسات المتجر المنشورة هي شروطه، وتُفتح في النافذة نفسها
        if (\App\Support\SalesPolicy::for($this->store->establishment)['store']['show']) {
            $this->assertStringContainsString('/s/legal-shop/policies" target="_blank" rel="noopener" data-legal-peek', $m[1]);
            $this->get(route('store.policies', $this->store->slug, false), ['X-Peek' => '1'])->assertOk()
                ->assertSee('data-peek-body', false)->assertSee('data-store-policy="returns"', false)->assertDontSee('<!DOCTYPE html>', false);
        } else {
            $this->assertStringContainsString('href="/terms" target="_blank" rel="noopener" data-legal-peek', $m[1]);
        }
    }

    public function test_products_heading_sits_above_the_filters_on_large_screens(): void
    {
        $html = $this->get(route('store.products', $this->store->slug, false))->assertOk()->getContent();
        if (! str_contains($html, 'data-aside')) {
            $this->markTestSkipped('لا عمود جانبي في هذا المتجر');
        }
        // نسخة الشاشات الكبيرة قبل العمود الجانبي، ونسخة الجوال داخل عمود المنتجات
        $top = strpos($html, '<div class="hidden lg:block">');
        $this->assertNotFalse($top);
        $this->assertLessThan(strpos($html, 'data-aside'), $top);
        $this->assertLessThan(strpos($html, 'data-cat-head', $top + 1), $top);
        $this->assertSame(2, substr_count($html, 'data-cat-head'));
    }
}
