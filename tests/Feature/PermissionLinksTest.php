<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** الصفحات ما تعرض روابط لصفحات المستخدم ممنوع منها (تفتح 403) */
class PermissionLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_cashier_pages_have_no_links_to_reports(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $this->assertFalse($cashier->can('reports'));
        $customer = Party::where('establishment_id', $cashier->establishment_id)->where('is_customer', true)->first();

        foreach (['/', '/parties/'.$customer->public_id, '/cheques', '/serials'] as $url) {
            $res = $this->actingAs($cashier)->get($url);
            if ($res->status() === 403) {
                continue;
            }
            $res->assertOk();
            $this->assertStringNotContainsString(url('/reports/'), $res->getContent(), $url);
        }

        // تنبيهات الهيدر كمان (أعمار الآجل) تروح لقائمة الأطراف بدل التقرير
        $links = collect(\App\Support\Alerts::for($cashier))->flatten()->filter(fn ($v) => is_string($v) && str_starts_with($v, 'http'));
        $this->assertFalse($links->contains(fn ($l) => str_contains($l, '/reports/')), $links->implode(' '));

        $owner = User::where('email', 'admin@sabeel.test')->first();
        $this->actingAs($owner)->get('/')->assertOk()->assertSee(url('/reports/stock-planning'), false);
    }
}
