<?php

namespace Tests\Feature;

use App\Mcp\Explain;
use App\Models\Establishment;
use App\Models\User;
use App\Platform\PosControls;
use App\Services\BranchChannels;
use App\Support\EmptyState;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** الشاشات والكلمات تتبع قنوات المنشأة (TAS-3922): لا ذكر للصندوق ولا الوردية ولا الكاشير ولا نقطة البيع لمن لا يملك محلًا */
class ChannelWordsTest extends TestCase
{
    use RefreshDatabase;

    /** كلمات المحل التي لا يراها من لا يبيع من نقطة البيع */
    private const POS_WORDS = ['نقطة البيع', 'الصندوق', 'صندوق', 'صناديق', 'الوردية', 'الورديات', 'وردية', 'الكاشير', 'كاشير'];

    /** نصوص تشرح قناة «المحل» نفسها عند اختيار قنوات الفرع، و«صندوق الرسائل» ليس صندوق نقد، فتبقى */
    private const ALLOWED = ['مقر يزوره العملاء ويبيع من نقطة البيع.', 'صندوق رسائل', 'صناديق بلاستيكية', 'صناديق خشبية'];

    /** صفحات لوحة التحكم التي يراها التاجر في يومه */
    private const PAGES = [
        '/', '/invoices', '/reports', '/reports/sales-summary', '/online-orders', '/settings/sales-policies', '/customers', '/promotions', '/gift-cards', '/products', '/getting-started',
        '/quotations', '/vouchers', '/accounting', '/settings', '/settings/accounts', '/settings/branches', '/settings/loyalty', '/settings/online-stores', '/settings/menu', '/settings/online-payments', '/digital', '/price-lists', '/settings/addons',
        // من مسح المنشآت الأربع (TAS-3927)
        '/kitchen', '/purchase-requests', '/labels', '/account-transfers',
    ];

    private User $trial;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->trial = User::where('email', 'trial@lfeen.test')->first();
    }

    private function channels(array $channels): Establishment
    {
        $est = $this->trial->establishment;
        $est->forceFill(['addons' => null])->save();
        DB::table('branches')->where('establishment_id', $est->id)->update(['channels' => json_encode($channels), 'site_type' => in_array('shop', $channels, true) ? 'store' : 'cloud']);
        BranchChannels::forget();

        return $est->refresh();
    }

    /** النص الظاهر في الصفحة: بلا سكربتات ولا أنماط ولا وسوم */
    private function visibleText(string $html): string
    {
        $html = preg_replace(['#<script\b.*?</script>#si', '#<style\b.*?</style>#si', '#<template\b.*?</template>#si'], ' ', $html);

        return html_entity_decode(preg_replace('/\s+/u', ' ', strip_tags($html)), ENT_QUOTES);
    }

    /** @return array<string, list<string>> الصفحة => كلمات المحل الظاهرة فيها */
    private function sweep(): array
    {
        $found = [];
        foreach (self::PAGES as $url) {
            $res = $this->actingAs($this->trial->fresh())->get($url);
            if ($res->status() !== 200) {
                continue; // صفحة إضافة غير مفعّلة أو تحويل
            }
            $text = str_replace(self::ALLOWED, ' ', $this->visibleText($res->getContent()));
            $words = implode('|', array_map(fn ($w) => preg_quote($w, '/'), self::POS_WORDS));
            if (preg_match_all('/.{0,40}(?:'.$words.').{0,40}/u', $text, $m)) {
                $found[$url] = array_map('trim', $m[0]);
            }
        }

        return $found;
    }

    public function test_store_only_establishment_never_reads_register_shift_or_cashier(): void
    {
        $est = $this->channels(['store']);
        $this->assertFalse(PosControls::sellsPos($est));

        $this->assertSame([], $this->sweep());
    }

    public function test_menu_only_establishment_never_reads_register_shift_or_cashier(): void
    {
        $est = $this->channels(['menu']);
        $this->assertFalse(PosControls::sellsPos($est));

        $this->assertSame([], $this->sweep());
    }

    public function test_shop_keeps_its_point_of_sale_words_and_reports(): void
    {
        $est = $this->channels(['shop']);
        $this->assertTrue(PosControls::sellsPos($est));

        $this->actingAs($this->trial->fresh())->get('/invoices')->assertOk()->assertSee('الفرع / الصندوق')->assertSee('الكاشير');
        $this->get('/reports')->assertOk()->assertSee(route('reports.show', 'sales-by-cashier'), false);
        $this->get('/reports/sales-by-cashier')->assertOk();
        $this->get('/settings/sales-policies')->assertOk()->assertSee('الدفع في نقطة البيع');
        $this->assertArrayHasKey('pos', Explain::topics($est));
    }

    public function test_cashier_and_register_reports_are_closed_without_a_shop(): void
    {
        $this->channels(['store']);

        $this->actingAs($this->trial->fresh())->get('/reports')->assertOk()->assertDontSee(route('reports.show', 'sales-by-cashier'), false)->assertDontSee(route('reports.show', 'sales-by-register'), false);
        $this->get('/reports/sales-by-cashier')->assertNotFound();
        $this->get('/reports/sales-by-register')->assertNotFound();
        $this->get('/reports/pos-voids')->assertNotFound();
        $this->get('/reports/sales-summary')->assertOk()->assertDontSee('name="cashier"', false)->assertDontSee('name="register"', false);
    }

    public function test_invoices_show_their_channel_when_the_establishment_sells_on_several(): void
    {
        $this->channels(['shop', 'store']);

        $this->actingAs($this->trial->fresh())->get('/invoices')->assertOk()->assertSee('المصدر')->assertSee('name="channel"', false);
        $this->get('/invoices?channel=store')->assertOk();

        $this->channels(['store']);
        $this->get('/invoices')->assertOk()->assertDontSee('name="channel"', false)->assertSee('الموظف');
    }

    public function test_assistant_and_empty_states_follow_the_channels(): void
    {
        $est = $this->channels(['store']);

        $this->assertArrayNotHasKey('pos', Explain::topics($est));
        $this->assertArrayNotHasKey('cash', Explain::topics($est));
        foreach (Explain::topics($est) as $t) {
            $this->assertDoesNotMatchRegularExpression('/نقطة البيع|الصندوق|وردية|الكاشير/u', $t[0].' '.$t[2]);
        }
        $this->assertStringNotContainsString('نقطة البيع', EmptyState::kind('invoices.index', false)[1]);
        $this->assertStringContainsString('نقطة البيع', EmptyState::kind('invoices.index')[1]);
    }
}
