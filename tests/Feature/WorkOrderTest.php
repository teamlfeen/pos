<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Location;
use App\Models\Product;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_receive_repair_invoice_and_deliver(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $register = CashRegister::whereHas('openSession')->whereIn('branch_id', $cashier->branchIds())->first();
        $product = Product::where('establishment_id', $owner->establishment_id)->where('is_active', true)->where('price', '>', 0)->first();

        // الاستلام: عميل غير مسجل بجواله
        $this->actingAs($owner)->post(route('work-orders.store'), [
            'branch_id' => $register->branch_id, 'customer_name' => 'ماجد', 'customer_phone' => '+966551234567',
            'item' => 'آيفون 13', 'identifier' => 'SN-778', 'problem' => 'الشاشة لا تعمل', 'estimate' => 250, 'technician_id' => $owner->id,
        ])->assertRedirect();
        $wo = WorkOrder::firstOrFail();
        $this->assertSame(['new', '0551234567', $owner->id], [$wo->status, $wo->customer_phone, $wo->technician_id]);
        $this->assertStringStartsWith('WO-', $wo->number);
        $this->get(route('work-orders.index'))->assertOk()->assertSee($wo->number)->assertSee('آيفون 13');
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('الشاشة لا تعمل')->assertSee('wa.me/966551234567', false);
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee($wo->number);

        // الحالات: لا يصير جاهزًا بلا تقرير، ولا ينتقل انتقالًا غير مسموح
        $this->post(route('work-orders.status', $wo), ['status' => 'delivered'])->assertSessionHasErrors('status');
        $this->post(route('work-orders.status', $wo), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'ready'])->assertSessionHasErrors('report');

        // التقرير والصور والقطع
        $this->put(route('work-orders.update', $wo), ['report' => 'استبدال الشاشة واختبار اللمس'])->assertSessionHasNoErrors();
        $this->post(route('work-orders.photos.store', $wo), ['photos' => [UploadedFile::fake()->image('before.jpg', 1600, 1200)], 'caption' => 'قبل'])->assertSessionHasNoErrors();
        $ph = $wo->photos()->first();
        Storage::disk('local')->assertExists($ph->path);
        $this->get(route('work-orders.photos.show', [$wo, $ph]))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->post(route('work-orders.invoice', $wo), ['cash_register_id' => $register->id])->assertSessionHasErrors('items');
        $this->put(route('work-orders.update', $wo), ['lines' => 1, 'items' => [['product_id' => $product->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->post(route('work-orders.status', $wo), ['status' => 'ready'])->assertSessionHasNoErrors();
        $this->assertNotNull($wo->fresh()->ready_at);

        // لا تسليم قبل تحصيل الفاتورة، ثم طلب الفاتورة إلى الصندوق
        $this->post(route('work-orders.status', $wo), ['status' => 'delivered'])->assertSessionHasErrors('status');
        $this->post(route('work-orders.invoice', $wo), ['cash_register_id' => $register->id])->assertSessionHasNoErrors();
        $wo->refresh();
        $req = $wo->invoiceRequest;
        $this->assertSame('pending', $req->status);
        $this->assertStringContainsString($wo->number, $req->notes);
        // بعد الإرسال لا تتعدل القطع، ولا يتكرر الطلب
        $this->put(route('work-orders.update', $wo), ['lines' => 1, 'items' => []])->assertSessionHasErrors('items');
        $this->post(route('work-orders.invoice', $wo), ['cash_register_id' => $register->id])->assertSessionHasErrors('items');

        $total = (float) $this->actingAs($cashier)->postJson(route('invoice-requests.accept', $req), ['payments' => [['method' => 'cash', 'amount' => 100000]]])->assertCreated()->json('total');
        $this->assertNotNull($wo->fresh()->invoice());
        $this->actingAs($owner)->post(route('work-orders.status', $wo), ['status' => 'delivered'])->assertSessionHasNoErrors();
        $this->assertSame('delivered', $wo->fresh()->status);
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee($wo->fresh()->invoice()->number);
        $this->artisan('accounting:check', ['establishment' => $owner->establishment_id])->assertExitCode(0);

        // الإضافة موقوفة: الشاشة تحوّل إلى قسم الإضافات
        $this->put(route('addons.update', 'workshop'), ['on' => 0]);
        $this->get(route('work-orders.index'))->assertRedirect();
    }

    public function test_other_establishment_cannot_open_the_order(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $wo = WorkOrder::create(['establishment_id' => $owner->establishment_id, 'branch_id' => $owner->branchIds()->first(), 'number' => 'WO-X-1',
            'item' => 'جهاز', 'problem' => 'عطل', 'user_id' => $owner->id]);
        $stranger = User::where('establishment_id', '!=', $owner->establishment_id)->first();
        if ($stranger) {
            $r = $this->actingAs($stranger)->get(route('work-orders.show', $wo));
            $this->assertContains($r->status(), [302, 403, 404]);
            $r->assertDontSee('WO-X-1');
        }
        $this->actingAs($owner)->get(route('work-orders.show', $wo))->assertOk();
    }

    public function test_tasks_phone_upload_and_customer_approval(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $branch = $owner->branchIds()->first();

        // بنود العمل من نافذة الإضافة (البند الفارغ يُحذف)
        $this->actingAs($owner)->post(route('work-orders.store'), [
            'branch_id' => $branch, 'customer_name' => 'سالم', 'item' => 'لابتوب', 'problem' => 'لا يشحن', 'tasks' => [['type' => 'fault', 'text' => 'فحص الشاحن'], ['type' => 'repair']],
        ])->assertRedirect();
        $wo = WorkOrder::latest('id')->firstOrFail();
        $this->assertEquals([['type' => 'fault', 'text' => 'فحص الشاحن']], $wo->tasks); // MySQL يعيد ترتيب مفاتيح JSON

        // البنود: عدة أنواع، والفارغ يُحذف، والنوع المجهول مرفوض
        $this->put(route('work-orders.update', $wo), ['task_rows' => 1, 'tasks' => [
            ['type' => 'repair', 'text' => 'تغيير منفذ الشحن'], ['type' => 'addition', 'text' => 'ذاكرة 16GB'], ['type' => 'other', 'text' => ''],
        ]])->assertSessionHasNoErrors();
        $this->assertSame(['repair', 'addition'], array_column($wo->fresh()->tasks, 'type'));
        $this->put(route('work-orders.update', $wo), ['task_rows' => 1, 'tasks' => [['type' => 'xx', 'text' => 'س']]])->assertSessionHasErrors('tasks.0.type');

        // رفع الصور من الهاتف برمز مؤقت بلا دخول
        $this->post(route('work-orders.upload-link', $wo))->assertRedirect();
        $token = $wo->fresh()->upload_token;
        $this->assertSame(40, strlen($token));
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('ارفع من الهاتف')->assertSee('data:image/', false);
        auth()->logout();
        $this->get(route('work-orders.upload', $token))->assertOk()->assertSee($wo->number);
        $this->post(route('work-orders.upload.store', $token), ['photos' => [UploadedFile::fake()->image('a.jpg', 800, 600), UploadedFile::fake()->image('b.jpg', 800, 600)]])
            ->assertRedirect(route('work-orders.upload', $token));
        $this->assertSame(2, $wo->photos()->count());
        $this->assertSame($owner->id, $wo->photos()->first()->user_id);
        $this->get(route('work-orders.upload', str_repeat('a', 40)))->assertNotFound();
        $wo->forceFill(['upload_expires_at' => now()->subMinute()])->save();
        $this->get(route('work-orders.upload', $token))->assertNotFound();

        // ورقة الموافقة بشروط المركز، وتسجيل التوقيع وإلغاؤه
        $this->actingAs($owner)->put(route('work-orders.terms'), ['terms' => "1. الضمان 30 يومًا على القطعة\n- لا ضمان على الكسر"])->assertRedirect();
        $this->assertSame(['الضمان 30 يومًا على القطعة', 'لا ضمان على الكسر'], WorkOrder::terms($owner->establishment->fresh()));
        $this->get(route('work-orders.approval', $wo))->assertOk()->assertSee('ورقة موافقة على العمل')->assertSee('تغيير منفذ الشحن')->assertSee('لا ضمان على الكسر');
        $this->post(route('work-orders.approve', $wo), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('work-orders.approve', $wo), ['name' => 'سالم'])->assertSessionHasNoErrors();
        $this->assertSame('سالم', $wo->fresh()->approved_name);
        $this->get(route('work-orders.show', $wo))->assertSee('وقّع سالم');
        $this->post(route('work-orders.approve', $wo), ['undo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($wo->fresh()->approved_at);
    }

    public function test_vehicle_intake_service_center_queue_and_priced_lines(): void
    {
        Storage::fake('local');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $branch = $owner->branchIds()->first();
        $register = CashRegister::where('branch_id', $branch)->where('is_active', true)->first();
        $part = Product::where('establishment_id', $owner->establishment_id)->where('is_active', true)->where('price', '>', 0)->first();

        // مركز صيانة سيارات نوعًا للموقع
        $this->actingAs($owner)->post(route('manage.store', 'location'), ['branch_id' => $branch, 'type' => 'service_center', 'code' => 'SC1', 'name' => 'ورشة السيارات', 'is_sellable' => 1, 'is_active' => 1])
            ->assertSessionHasErrors('service_kind');
        $this->post(route('manage.store', 'location'), ['branch_id' => $branch, 'type' => 'service_center', 'service_kind' => 'vehicle', 'code' => 'SC1', 'name' => 'ورشة السيارات', 'is_sellable' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $center = Location::where('code', 'SC1')->firstOrFail();
        $this->assertSame('vehicle', $center->service_kind);
        $this->get(route('work-orders.index'))->assertOk()->assertSee('ورشة السيارات')->assertSee('data-car', false);

        // الاستلام: النوع من المركز، والعداد والوقود والملحقات ونقاط الضرر، والبنود بسعر الأجرة
        $labor = Product::create(['establishment_id' => $owner->establishment_id, 'name' => 'أجرة فحص كمبيوتر', 'sku' => 'LAB-1', 'type' => 'service', 'price' => 0, 'unit' => 'piece', 'is_active' => true]);
        $this->post(route('work-orders.store'), [
            'branch_id' => $branch, 'location_id' => $center->id, 'customer_name' => 'فهد', 'customer_phone' => '0551112233',
            'item' => 'تويوتا كامري 2020', 'identifier' => 'أ ب ج 1234', 'problem' => 'صوت في المكابح',
            'intake' => ['odometer' => 84500, 'fuel' => 3, 'passcode' => '1111', 'accessories' => ['الإطار الاحتياطي', 'الاستمارة', ''], 'condition' => 'خدش في الباب',
                'damage' => [['v' => 'side', 'x' => 40.25, 'y' => 55, 'note' => 'خدش'], ['v' => 'front', 'x' => 99.96, 'y' => 20, 'note' => 'صدمة']]],
            'tasks' => [['type' => 'maintenance', 'text' => 'تغيير الفحمات']],
            'items' => [['product_id' => $part->id, 'quantity' => 2, 'price' => 1], ['product_id' => $labor->id, 'quantity' => 1, 'price' => 150]],
        ])->assertSessionHasNoErrors();
        $wo = WorkOrder::latest('id')->firstOrFail();
        $this->assertSame(['vehicle', $center->id, 1], [$wo->kind, $wo->location_id, $wo->queue_no]);
        $this->assertSame(84500, $wo->intake['odometer']);
        $this->assertSame(3, $wo->intake['fuel']);
        $this->assertArrayNotHasKey('passcode', $wo->intake); // رمز القفل للأجهزة فقط
        $this->assertSame(['الإطار الاحتياطي', 'الاستمارة'], $wo->intake['accessories']);
        $this->assertEquals([40.3, 100.0], [$wo->intake['damage'][0]['x'], $wo->intake['damage'][1]['x']]); // تُقرَّب وتُقصّ إلى 0–100
        // المالك يعدّل السعر؛ والأجرة (صنف بلا سعر) تُثبَّت
        $this->assertEquals([1, 150], array_column($wo->items, 'price'));

        // الأمر الثاني في اليوم = الدور 2، والجهاز بلا عداد لكن برمز قفل
        $this->post(route('work-orders.store'), ['branch_id' => $branch, 'location_id' => $center->id, 'kind' => 'device', 'customer_name' => 'نورة', 'item' => 'آيفون', 'problem' => 'الشاشة',
            'intake' => ['odometer' => 5, 'passcode' => '1234', 'damage' => [['v' => 'top', 'x' => 1, 'y' => 1]]]])->assertSessionHasNoErrors();
        $dev = WorkOrder::latest('id')->firstOrFail();
        $this->assertSame(['device', 2], [$dev->kind, $dev->queue_no]);
        $this->assertSame(['passcode' => '1234'], $dev->intake);

        // الصفحة والطباعة: الرسمة والملصق والموافقة
        $this->get(route('work-orders.show', $wo))->assertOk()->assertSee('بيانات الاستلام')->assertSee('رقم اللوحة')->assertSee('data-car', false);
        $this->get(route('work-orders.print', $wo))->assertOk()->assertSee('84,500')->assertSee('⅜')->assertSee('الإطار الاحتياطي')->assertSee('رقم الدور');
        $this->get(route('work-orders.approval', $wo))->assertOk()->assertSee('حالة المركبة عند الاستلام')->assertSee('أجرة فحص كمبيوتر')->assertSee('152.00');
        $this->get(route('work-orders.label', $dev))->assertOk()->assertSee($dev->number)->assertSee('<svg', false);

        // تحديث بيانات الاستلام من صفحة الأمر
        $this->put(route('work-orders.update', $wo), ['intake_form' => 1, 'item' => 'تويوتا كامري 2021', 'intake' => ['odometer' => 84600]])->assertSessionHasNoErrors();
        $this->assertSame([84600, 'تويوتا كامري 2021'], [$wo->fresh()->intake['odometer'], $wo->fresh()->item]);
        $this->assertArrayNotHasKey('damage', $wo->fresh()->intake);

        // صورة بمرحلتها
        $this->post(route('work-orders.photos.store', $wo), ['photos' => [UploadedFile::fake()->image('in.jpg', 400, 300)], 'stage' => 'intake'])->assertSessionHasNoErrors();
        $this->assertSame('intake', $wo->photos()->first()->stage);

        // طلب الفاتورة يحمل السعر المثبّت، والكاشير يحصّل به
        $this->post(route('work-orders.invoice', $wo), ['cash_register_id' => $register->id])->assertSessionHasNoErrors();
        $req = $wo->fresh()->invoiceRequest;
        $this->assertEquals([1, 150], array_column($req->items, 'price'));
    }

    public function test_price_without_override_permission_only_for_unpriced_items(): void
    {
        $this->seed(DatabaseSeeder::class);
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $part = Product::where('establishment_id', $cashier->establishment_id)->where('is_active', true)->where('price', '>', 0)->first();
        $labor = Product::create(['establishment_id' => $cashier->establishment_id, 'name' => 'أجرة', 'sku' => 'LAB-2', 'type' => 'service', 'price' => 0, 'unit' => 'piece', 'is_active' => true]);
        $this->assertFalse($cashier->can('price-override'));
        $this->actingAs($cashier)->post(route('work-orders.store'), ['branch_id' => $cashier->branchIds()->first(), 'customer_name' => 'خالد', 'item' => 'جوال', 'problem' => 'بطارية',
            'items' => [['product_id' => $part->id, 'quantity' => 1, 'price' => 1], ['product_id' => $labor->id, 'quantity' => 1, 'price' => 80]]])->assertSessionHasNoErrors()->assertRedirect();
        $items = WorkOrder::latest('id')->firstOrFail()->items;
        $this->assertArrayNotHasKey('price', $items[0]);
        $this->assertEquals(80, $items[1]['price']);
    }
}
