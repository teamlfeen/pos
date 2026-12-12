<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Category;
use App\Models\DeliveryReceipt;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\OnlineOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** سند استلام العميل (TAS-2757): الإنشاء التلقائي واليدوي، والتوقيع أو رفع الصورة، والطباعة، والتقرير، وتسليم المندوب */
class DeliveryReceiptTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    private User $owner;

    private CashRegister $register;

    private Product $product;

    private Product $other;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $this->register = CashRegister::whereHas('openSession')->whereHas('branch', fn ($b) => $b->where('establishment_id', $this->owner->establishment_id))->firstOrFail();
        [$this->product, $this->other] = Product::where('establishment_id', $this->owner->establishment_id)->where('type', 'stock')
            ->whereNull('parent_id')->where('has_variants', false)->where('track_serials', false)->where('track_batches', false)->where('is_active', true)
            ->doesntHave('components')->orderBy('id')->take(2)->get()->all();
        $this->product->update(['price' => 100]);
        $this->other->update(['price' => 10]);
        foreach ([$this->product, $this->other] as $p) {
            DB::table('stock_levels')->where('product_id', $p->id)->delete();
            DB::table('stock_levels')->insert(['location_id' => $this->register->location_id, 'product_id' => $p->id, 'quantity' => 50, 'reorder_level' => 0]);
        }
    }

    private function settings(array $s): void
    {
        $this->actingAs($this->owner)->put(route('manage.delivery-receipt'), $s)->assertRedirect()->assertSessionHasNoErrors();
    }

    private function sell(Product $p, int $qty = 1): Invoice
    {
        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $p->id, 'quantity' => $qty]], 'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();

        return Invoice::findOrFail($res->json('id'));
    }

    public function test_no_receipt_unless_enabled_then_by_amount(): void
    {
        $this->sell($this->product, 30);
        $this->assertSame(0, DeliveryReceipt::count());

        $this->settings(['enabled' => 1, 'min_total' => 1000]);
        $small = $this->sell($this->product, 2);
        $this->assertNull($small->deliveryReceipt);

        $res = $this->actingAs($this->owner)->postJson(route('pos.store'), [
            'cash_register_id' => $this->register->id, 'items' => [['product_id' => $this->product->id, 'quantity' => 12]], 'payments' => [['method' => 'cash', 'amount' => 100000]],
        ])->assertCreated();
        $receipt = DeliveryReceipt::where('invoice_id', $res->json('id'))->firstOrFail();
        $this->assertSame('amount', $receipt->reason);
        $this->assertStringStartsWith('DLV', $receipt->number);
        $this->assertNotNull($res->json('receipt.sign_url'));
        $this->assertStringContainsString('autoprint=1', $res->json('receipt.print_url'));

        $this->get(route('invoices.show', $receipt->invoice))->assertOk()->assertSee('سند استلام العميل')->assertSee('غير مستلم')->assertSee(route('invoices.receipt.sign', $receipt->invoice), false);
    }

    public function test_product_and_category_rules(): void
    {
        $this->settings(['enabled' => 1, 'product_ids' => [$this->product->id]]);
        $this->assertSame('product', $this->sell($this->product)->deliveryReceipt->reason);
        $this->assertNull($this->sell($this->other)->deliveryReceipt);

        // التصنيف يشمل فروعه
        $parent = Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'إلكترونيات']);
        $child = Category::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'جوالات', 'parent_id' => $parent->id]);
        $this->other->update(['category_id' => $child->id]);
        $this->settings(['enabled' => 1, 'category_ids' => [$parent->id]]);
        $this->assertSame('category', $this->sell($this->other)->deliveryReceipt->reason);
    }

    public function test_settings_are_owner_only_and_validated(): void
    {
        $employee = User::where('email', 'employee@sabeel.test')->first();
        $this->actingAs($employee)->put(route('manage.delivery-receipt'), ['enabled' => 1])->assertForbidden();
        $this->actingAs($this->owner)->put(route('manage.delivery-receipt'), ['enabled' => 1, 'product_ids' => [999999]])->assertSessionHasErrors('product_ids.0');
        $this->actingAs($this->owner)->get(route('print-templates.index'))->assertOk()->assertSee('إنشاء السند تلقائيًا للفواتير التالية');
    }

    public function test_manual_receipt_signed_on_screen_then_printed_and_reset(): void
    {
        $invoice = $this->sell($this->other);
        $this->post(route('invoices.receipt.store', $invoice))->assertRedirect();
        $this->post(route('invoices.receipt.store', $invoice))->assertRedirect(); // لا يتكرر
        $receipt = DeliveryReceipt::where('invoice_id', $invoice->id)->sole();
        $this->assertSame('manual', $receipt->reason);

        $this->get(route('invoices.receipt.sign', $invoice))->assertOk()->assertSee('توقيع المستلم');
        // بلا توقيع ولا صورة، وتوقيع ليس PNG
        $this->post(route('invoices.receipt.save', $invoice), ['recipient_name' => 'سالم'])->assertSessionHasErrors('signature');
        $this->post(route('invoices.receipt.save', $invoice), ['recipient_name' => 'سالم', 'signature' => 'data:image/png;base64,aGVsbG8='])->assertSessionHasErrors('signature');

        $this->post(route('invoices.receipt.save', $invoice), ['recipient_name' => 'سالم العتيبي', 'recipient_id_number' => '1012345678', 'recipient_phone' => '0551112222', 'signature' => self::PNG])
            ->assertRedirect()->assertSessionHasNoErrors();
        $receipt->refresh();
        $this->assertTrue($receipt->isSigned());
        $this->assertSame($this->owner->id, $receipt->signed_by);
        Storage::disk('local')->assertExists($receipt->signature_path);

        $this->get(route('invoices.receipt.file', [$invoice, 'signature']))->assertOk();
        $this->get(route('invoices.receipt', [$invoice, 'format' => 'a4']))->assertOk()->assertSee('سند استلام بضاعة')->assertSee('سالم العتيبي')->assertSee('1012345678')->assertSee('data:image/png;base64', false);
        $this->get(route('invoices.receipt', [$invoice, 'format' => 'thermal', 'width' => 58]))->assertOk()->assertSee('توقيع المستلم');
        $this->assertSame(1, $receipt->fresh()->prints); // إعادة الفتح خلال دقيقتين ليست نسخة جديدة
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('سالم العتيبي')->assertSee('مستلم');

        $path = $receipt->signature_path;
        $this->post(route('invoices.receipt.reset', $invoice))->assertRedirect();
        $this->assertFalse($receipt->fresh()->isSigned());
        Storage::disk('local')->assertMissing($path);
    }

    public function test_paper_receipt_photo_upload(): void
    {
        $invoice = $this->sell($this->other);
        $this->post(route('invoices.receipt.store', $invoice));
        $this->post(route('invoices.receipt.save', $invoice), ['recipient_name' => 'نورة', 'photo' => UploadedFile::fake()->image('signed.jpg')])->assertSessionHasNoErrors();
        $receipt = DeliveryReceipt::where('invoice_id', $invoice->id)->sole();
        $this->assertTrue($receipt->isSigned());
        $this->assertNull($receipt->signature_path);
        $this->get(route('invoices.receipt.file', [$invoice, 'photo']))->assertOk();
    }

    public function test_receipt_belongs_to_the_establishment(): void
    {
        $invoice = $this->sell($this->other);
        $this->post(route('invoices.receipt.store', $invoice));
        $stranger = User::where('establishment_id', '!=', $this->owner->establishment_id)->first();
        if ($stranger) {
            $this->actingAs($stranger)->get(route('invoices.receipt', $invoice))->assertNotFound();
            $this->actingAs($stranger)->post(route('invoices.receipt.save', $invoice), ['recipient_name' => 'x', 'signature' => self::PNG])->assertNotFound();
        }
        $this->assertFalse(DeliveryReceipt::where('invoice_id', $invoice->id)->sole()->isSigned());
    }

    public function test_unsigned_report_and_invoice_filter(): void
    {
        $this->settings(['enabled' => 1, 'product_ids' => [$this->product->id]]);
        $a = $this->sell($this->product);
        $b = $this->sell($this->product);
        $this->post(route('invoices.receipt.save', $b), ['recipient_name' => 'سالم', 'signature' => self::PNG]);
        $this->get(route('invoices.show', $b))->assertSee('سالم'); // يستهلك تنبيه الحفظ (فيه رقم الفاتورة)

        $this->get(route('reports.show', 'unsigned-receipts'))->assertOk()->assertSee($a->number)->assertDontSee($b->number);
        $this->get(route('invoices.index', ['receipt' => 'pending']))->assertOk()->assertSee($a->number)->assertDontSee($b->number);
        $this->get(route('invoices.index', ['receipt' => 'signed']))->assertOk()->assertSee($b->number)->assertDontSee($a->number);
    }

    public function test_print_template_sample(): void
    {
        $this->actingAs($this->owner);
        foreach (['a4', '80', '58'] as $f) {
            $this->get(route('print-templates.sample', ['delivery_receipt', $f]))->assertOk()->assertSee('سند استلام بضاعة')->assertSee('SN-24A7731');
        }
    }

    public function test_courier_delivery_creates_receipt_signed_from_driver_app(): void
    {
        $this->settings(['enabled' => 0, 'courier' => 1]);
        $store = OnlineStore::create(['require_login' => false, 'establishment_id' => $this->owner->establishment_id, 'branch_id' => $this->register->branch_id, 'location_id' => $this->register->location_id,
            'slug' => 'rcp-shop', 'name' => 'متجر', 'is_active' => true, 'pickup' => true, 'delivery' => true, 'delivery_fee' => 10]);
        $driver = User::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'ماجد المندوب', 'email' => 'rcp-driver@test.sa', 'role' => 'employee',
            'role_id' => Role::where('establishment_id', $this->owner->establishment_id)->where('name', 'مندوب توصيل')->value('id'), 'password' => 'Driver@123', 'phone' => '0550001112']);
        $driver->branches()->attach($this->register->branch_id);
        $svc = app(OnlineOrderService::class);
        $order = $svc->place($store, ['name' => 'هند', 'phone' => '0551234567', 'fulfilment' => 'delivery', 'address' => 'حي الورود', 'items' => [['product_id' => $this->other->id, 'quantity' => 1]]]);
        $svc->accept($order, $this->owner);
        $order = $svc->dispatch($order, $this->owner, $driver->id);

        Sanctum::actingAs($driver);
        $this->postJson("/api/v1/deliveries/{$order->public_id}/deliver", ['method' => 'cash'])->assertOk()
            ->assertJsonPath('data.receipt.signed', false);
        $invoice = Invoice::findOrFail($order->fresh()->invoice_id);
        $this->assertSame('courier', $invoice->deliveryReceipt->reason);

        $this->postJson("/api/v1/deliveries/{$order->public_id}/receipt", ['recipient_name' => 'هند'])->assertUnprocessable();
        $this->postJson("/api/v1/deliveries/{$order->public_id}/receipt", ['recipient_name' => 'هند', 'recipient_phone' => '0551234567', 'signature' => self::PNG])
            ->assertOk()->assertJsonPath('data.receipt.signed', true)->assertJsonPath('data.receipt.recipient_name', 'هند');
        $this->postJson("/api/v1/deliveries/{$order->public_id}/receipt", ['recipient_name' => 'هند', 'signature' => self::PNG])->assertUnprocessable();
        $this->assertSame($driver->id, $invoice->deliveryReceipt()->first()->signed_by);
    }
}
