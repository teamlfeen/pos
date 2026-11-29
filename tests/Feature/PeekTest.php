<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** نوافذ التفاصيل المنبثقة (X-Peek) من القوائم: العميل/المورد، والفاتورة، والصنف */
class PeekTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_party_peek_shows_balance_and_open_documents(): void
    {
        $party = Party::where('establishment_id', $this->owner->establishment_id)->where('is_customer', true)->firstOrFail();
        $this->actingAs($this->owner)->get(route('parties.show', $party), ['X-Peek' => '1'])->assertOk()
            ->assertSee('data-peek-title', false)->assertSee($party->name)->assertSee('المتأخر عن الاستحقاق')->assertDontSee('<html', false);
        $this->actingAs($this->owner)->get(route('customers'))->assertSee('data-peek="'.route('parties.show', [$party, 'as' => 'customer']).'"', false);
    }

    public function test_invoice_peek_and_due_badge(): void
    {
        $register = \App\Models\CashRegister::whereHas('openSession')->first();
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->first();
        \Illuminate\Support\Facades\DB::table('stock_levels')->where(['location_id' => $register->location_id, 'product_id' => $p->id])->update(['quantity' => 10]);
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), ['cash_register_id' => $register->id, 'items' => [['product_id' => $p->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 1000]]])->assertCreated();
        $inv = Invoice::findOrFail($res->json('id'));
        $this->actingAs($this->owner)->get(route('invoices.show', $inv), ['X-Peek' => '1'])->assertOk()
            ->assertSee($inv->number)->assertSee('الأصناف')->assertSee('الملف الكامل');
        $this->actingAs($this->owner)->get(route('invoices.index'))->assertSee('data-peek="'.route('invoices.show', $inv).'"', false);

        Carbon::setTestNow(now());
        $inv->forceFill(['total' => 100, 'paid' => 40, 'due_date' => now(config('app.display_timezone'))->subDays(3)->toDateString()]);
        $this->assertSame(['bad', 'متأخرة 3 يوم'], $inv->dueBadge());
        $inv->due_date = now(config('app.display_timezone'))->addDays(5)->toDateString();
        $this->assertSame('warn', $inv->dueBadge()[0]);
        $inv->paid = 100;
        $this->assertNull($inv->dueBadge());
        Carbon::setTestNow();
    }

    public function test_product_peek_shows_prices_stock_and_redirects_without_header(): void
    {
        $p = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')->firstOrFail();
        $this->actingAs($this->owner)->get(route('products.show', $p), ['X-Peek' => '1'])->assertOk()
            ->assertSee($p->name)->assertSee('سعر البيع')->assertSee('الرصيد حسب الموقع')->assertSee('مبيع 30 يومًا');
        $this->actingAs($this->owner)->get(route('products.show', $p))->assertRedirect(route('products', ['q' => $p->sku]));
        $this->actingAs($this->owner)->get(route('products'))->assertSee('data-peek="'.route('products.show', $p).'"', false);

        $other = User::where('email', 'restaurant@sabeel.test')->first();
        $this->actingAs($other)->get(route('products.show', $p), ['X-Peek' => '1'])->assertNotFound();
    }

    public function test_tab_title_is_the_store_name_and_icon_is_its_logo_or_initial(): void
    {
        $est = $this->owner->establishment;
        $name = $est->brand_name ?: $est->name;
        $this->actingAs($this->owner)->get(route('invoices.index'))->assertSee('<title>'.e($name).'</title>', false)->assertDontSee('brand/favicon.png')->assertSee('data:image/svg+xml', false);
        $this->get(route('brand.logo', ['establishment' => $est->public_id]))->assertNotFound();

        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::disk('local')->put('logos/x.png', 'png');
        $est->update(['settings' => array_replace_recursive($est->settings ?? [], ['invoice' => ['logo' => 'logos/x.png']])]);
        $url = $est->fresh()->logoUrl();
        $this->actingAs($this->owner->fresh())->get(route('invoices.index'))->assertSee($url, false);

        // الأيقونة عامة بمعرّف المنشأة العام وبلا جلسة: طلب بلا دخول لا يُحوَّل إلى الدخول ولا يضع كوكي، ويُخزَّن طويلًا
        \Illuminate\Support\Facades\Auth::logout();
        $res = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('immutable', $res->headers->get('Cache-Control'));
        $this->assertSame([], $res->headers->getCookies());
        $this->get('/brand/'.str_repeat('a', 20).'/logo')->assertNotFound();
    }
}
