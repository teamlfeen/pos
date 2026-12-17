<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\FinancialAccount;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** TAS-2900: حقل طريقة الدفع في نقطة البيع، والتقسيم على عدة طرق، وإخفاء «على الحساب» و«اشترِ الآن وادفع لاحقًا» */
class PosPaymentPickerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->first();
    }

    private function dialog(): string
    {
        $html = $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertOk()->getContent();
        $at = strpos($html, 'id="payDlg"');

        return substr($html, $at, strpos($html, '</dialog>', $at) - $at);
    }

    private function sale(array $payments, ?int $party = null)
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $price = (float) $product->price;

        return $this->actingAs($this->owner->fresh())->postJson(route('pos.store'), array_filter([
            'cash_register_id' => $this->register->id,
            'party_id' => $party,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => $price]],
            // المبلغ الصغير للطريقة المختبرة والباقي نقد (النقد يقبل الزيادة ويرجع الباقي)
            'payments' => [...array_map(fn ($p) => $p + ['amount' => 1], $payments), ['method' => 'cash', 'amount' => 100000]],
        ]));
    }

    public function test_payment_dialog_has_one_method_picker_instead_of_a_button_row(): void
    {
        $dialog = $this->dialog();
        foreach (['id="qPick"', 'aria-haspopup="listbox"', 'id="qList"', 'role="listbox"', 'id="qSplit"', 'id="qAddPay"', 'id="qMoreHint"'] as $needle) {
            $this->assertStringContainsString($needle, $dialog);
        }
        $this->assertStringNotContainsString('id="qMethods"', $dialog);
        $this->assertStringNotContainsString("POS.addPay('cash')", $dialog); // أزرار «+ نقد» القديمة صارت في القائمة
    }

    public function test_owner_hides_credit_and_bnpl_from_the_pos(): void
    {
        $this->actingAs($this->owner)->get(route('sales-policies.index'))->assertOk()->assertSee('data-policy="pos"', false)->assertSee('الدفع في نقطة البيع');
        $this->get(route('pos', ['register' => $this->register->id]))->assertSee('"credit":true,"bnpl":true', false);

        $this->put(route('sales-policies.update', 'pos'), ['credit' => 0, 'bnpl' => 0, 'customer_prompt' => 'off'])->assertSessionHasNoErrors();
        $pos = $this->owner->establishment->fresh()->settings['policies']['pos'];
        $this->assertFalse($pos['credit']);
        $this->assertFalse($pos['bnpl']);
        $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertSee('"credit":false,"bnpl":false', false);

        // المبلغ إجباري حين يكون التنبيه للفواتير فوق مبلغ
        $this->put(route('sales-policies.update', 'pos'), ['credit' => 1, 'bnpl' => 1, 'customer_prompt' => 'above'])->assertSessionHasErrors('customer_prompt_min');
    }

    public function test_server_rejects_hidden_methods(): void
    {
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-PK', 'name' => 'عميل آجل', 'is_customer' => true]);
        $bnpl = FinancialAccount::where('establishment_id', $this->owner->establishment_id)->where('type', 'bnpl')->first()
            ?? FinancialAccount::create(['establishment_id' => $this->owner->establishment_id, 'type' => 'bnpl', 'name' => 'تابي', 'is_active' => true]);
        $est = $this->owner->establishment;
        $est->update(['settings' => array_merge($est->settings ?? [], ['policies' => ['pos' => ['credit' => false, 'bnpl' => false]]])]);

        $this->sale([['method' => 'credit']], $party->id)->assertStatus(422)->assertJsonValidationErrors('payments.0.method');
        $this->sale([['method' => 'transfer', 'financial_account_id' => $bnpl->id, 'reference' => 'T-1']])->assertStatus(422)->assertJsonValidationErrors('payments.0.method');

        // ظاهرة ← تُقبل
        $est->update(['settings' => array_merge($est->settings ?? [], ['policies' => ['pos' => ['credit' => true, 'bnpl' => true]]])]);
        $this->sale([['method' => 'credit']], $party->id)->assertCreated();
    }

    public function test_sale_split_across_several_methods_is_accepted(): void
    {
        $product = Product::where('type', 'stock')->where('track_serials', false)->where('track_batches', false)->where('has_variants', false)->first();
        DB::table('stock_levels')->updateOrInsert(['location_id' => $this->register->location_id, 'product_id' => $product->id], ['quantity' => 10]);
        $terminal = DB::table('payment_terminals')->where('is_active', true)->value('id');

        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id,
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'price' => 50]],
            'payments' => [['method' => 'cash', 'amount' => 40], ['method' => 'card', 'amount' => 75, 'payment_terminal_id' => $terminal, 'reference' => 'A1']],
        ])->assertCreated();
        $invoice = \App\Models\Invoice::find($res->json('id'));
        $this->assertSame(['card', 'cash'], $invoice->payments()->pluck('method')->sort()->values()->all());
    }

    /** TAS-2889: خطوة «لم تُضف عميلًا» قبل نافذة الدفع، وإعدادها في «الدفع في نقطة البيع» */
    public function test_no_customer_reminder_follows_the_pos_setting(): void
    {
        $dialog = fn () => $this->actingAs($this->owner->fresh())->get(route('pos', ['register' => $this->register->id]))->assertOk();
        $dialog()->assertSee('id="custAsk"', false)->assertSee('متابعة بلا عميل')->assertSee('"customer_prompt":"always"', false);

        $this->put(route('sales-policies.update', 'pos'), ['credit' => 1, 'bnpl' => 1, 'customer_prompt' => 'above', 'customer_prompt_min' => 1000])->assertSessionHasNoErrors();
        $dialog()->assertSee('"customer_prompt":"above","customer_prompt_min":1000', false);
        $this->get(route('sales-policies.index'))->assertSee('للفواتير من 1,000.00');

        $this->put(route('sales-policies.update', 'pos'), ['credit' => 1, 'bnpl' => 1, 'customer_prompt' => 'off', 'customer_prompt_min' => 50])->assertSessionHasNoErrors();
        $this->assertNull($this->owner->establishment->fresh()->settings['policies']['pos']['customer_prompt_min']);
        $this->put(route('sales-policies.update', 'pos'), ['customer_prompt' => 'never'])->assertSessionHasErrors('customer_prompt');
    }
}
