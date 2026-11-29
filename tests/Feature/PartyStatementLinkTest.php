<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Services\Aging;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PartyStatementLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Party $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::with('openSession')->whereHas('openSession')->first();
        $this->client = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'company', 'code' => 'C-STL', 'name' => 'شركة الكشف', 'address' => ['city' => 'الرياض', 'district' => 'الملز', 'street' => 'شارع الستين', 'building' => '4512', 'postal_code' => '12611'],  'vat_number' => '311111111100003',
            'phone' => '0551112244', 'is_customer' => true, 'payment_terms_days' => 15]);
    }

    private function creditSale(float $amount): Invoice
    {
        $p = Product::where('type', 'stock')->first();
        $p->update(['price' => $amount]);
        DB::table('stock_levels')->where(['location_id' => $this->register->location_id, 'product_id' => $p->id])->update(['quantity' => 50]);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $this->register->id, 'party_id' => $this->client->id, 'type' => 'standard',
            'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payments' => [['method' => 'credit', 'amount' => $amount]]])->assertCreated();

        return Invoice::find($res->json('id'));
    }

    public function test_link_is_created_shared_and_shows_balance_open_invoices_and_movements(): void
    {
        $inv = $this->creditSale(230);
        $this->actingAs($this->owner)->get(route('parties.show', $this->client))->assertOk()->assertSee('إنشاء رابط الكشف');

        $this->actingAs($this->owner)->post(route('parties.statement-link', $this->client))->assertRedirect();
        $url = $this->client->refresh()->statementUrl();
        $this->assertNotNull($url);
        $this->assertArrayNotHasKey('statement_token', $this->client->toArray());

        $this->actingAs($this->owner)->get(route('parties.show', $this->client))->assertOk()->assertSee($url)->assertSee('wa.me/966551112244', false);

        auth()->logout();
        $this->get($url)->assertOk()
            ->assertSee('كشف حساب')->assertSee('شركة الكشف')->assertSee('الفواتير المفتوحة')
            ->assertSee($inv->number)->assertSee(route('invoices.public', $inv->public_token), false)
            ->assertDontSee(route('invoices.show', $inv), false)
            ->assertSee('230.00');

        $pdf = $this->get($url.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        // قالب الطباعة (بدون box-sizing وأدوات الشاشة): صفحة واحدة لكشف قصير
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf->getContent()));
    }

    public function test_period_filter_rolls_earlier_movements_into_opening_balance(): void
    {
        $old = $this->creditSale(100);
        $old->update(['issued_at' => now()->subYears(2)]);
        $this->creditSale(50);
        $url = $this->client->issueStatementToken();

        $html = $this->get($url.'?from='.now(config('app.display_timezone'))->startOfMonth()->toDateString())->assertOk()
            ->assertSee('رصيد سابق')->assertSee('150.00')->getContent();
        // القديمة غير المسددة تبقى في «الفواتير المفتوحة» فقط، وحركتها داخل الرصيد السابق
        $this->assertSame(1, substr_count($html, $old->number));
        // تاريخ غير صالح = كل الحركات بدون خطأ
        $this->get($url.'?from=oops')->assertOk()->assertSee($old->number)->assertDontSee('رصيد سابق');
    }

    public function test_renewing_or_revoking_kills_the_old_link_and_other_establishments_cannot_touch_it(): void
    {
        $first = $this->client->issueStatementToken();
        $this->actingAs($this->owner)->post(route('parties.statement-link', $this->client))->assertSessionHas('status');
        $second = $this->client->refresh()->statementUrl();
        $this->assertNotSame($first, $second);
        $this->get($first)->assertNotFound();
        $this->get($second)->assertOk();

        $this->actingAs($this->owner)->delete(route('parties.statement-link.revoke', $this->client))->assertRedirect();
        $this->assertNull($this->client->refresh()->statement_token);
        $this->get($second)->assertNotFound();

        $other = Party::create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'kind' => 'individual', 'code' => 'X1', 'name' => 'غريب', 'is_customer' => true]);
        $this->actingAs($this->owner)->post(route('parties.statement-link', $other))->assertNotFound();
        $this->assertNull($other->refresh()->statement_token);
    }

    public function test_payment_reminder_includes_the_statement_link_when_shared(): void
    {
        $inv = $this->creditSale(80);
        $inv->update(['issued_at' => now()->subDays(40), 'due_date' => now()->subDays(25)->toDateString()]);
        $aging = Aging::forParty($this->client->refresh());
        $this->assertStringNotContainsString('/st/', urldecode(Aging::reminderUrl($this->client, $aging, 'سبيل')));

        $url = $this->client->issueStatementToken();
        $this->assertStringContainsString($url, urldecode(Aging::reminderUrl($this->client, $aging, 'سبيل')));
    }

    public function test_staff_app_shows_customer_account_and_shares_the_statement_link(): void
    {
        $inv = $this->creditSale(120);
        $inv->update(['issued_at' => now()->subDays(40), 'due_date' => now()->subDays(25)->toDateString()]);
        $this->creditSale(60);

        Sanctum::actingAs(User::where('email', 'cashier@sabeel.test')->first());
        $this->getJson('/api/v1/customers?'.http_build_query(['q' => 'الكشف']))->assertOk()->assertJsonPath('data.0.balance', 180);
        $res = $this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->assertOk()
            ->assertJsonPath('data.balance', 180)->assertJsonPath('data.overdue', 120)->assertJsonPath('data.payment_terms_days', 15)
            ->assertJsonPath('data.statement_url', null)->assertJsonCount(2, 'data.open_documents')->assertJsonCount(2, 'data.movements');
        $this->assertSame($inv->number, $res->json('data.open_documents.0.number'));
        $this->assertStringStartsWith('https://wa.me/966551112244', $res->json('data.reminder_url'));
        $this->assertSame(180.0, (float) $res->json('data.movements.0.balance')); // الأحدث أولًا

        $link = $this->postJson('/api/v1/customers/'.$this->client->public_id.'/statement-link')->assertOk()->json('data');
        $this->assertSame($this->client->refresh()->statementUrl(), $link['statement_url']);
        $this->assertStringContainsString(rawurlencode($link['statement_url']), $link['whatsapp_url']);
        // بدون renew يرجّع نفس الرابط، وrenew يبدّله
        $this->assertSame($link['statement_url'], $this->postJson('/api/v1/customers/'.$this->client->public_id.'/statement-link')->json('data.statement_url'));
        $this->assertNotSame($link['statement_url'], $this->postJson('/api/v1/customers/'.$this->client->public_id.'/statement-link', ['renew' => true])->json('data.statement_url'));

        Sanctum::actingAs(User::where('email', 'employee@sabeel.test')->first());
        $this->getJson('/api/v1/customers/'.$this->client->public_id.'/account')->assertForbidden();
    }
}
