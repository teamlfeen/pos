<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Notifications\LegalDecision;
use App\Notifications\PlatformEvent;
use App\Support\SaudiId;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-2958: لا طلب توثيق بلا الوثيقة الأساسية وهوية المالك أو المفوض، ومراجعة كاملة في لوحة المنصة */
class LegalRequestTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '1000000008';

    private User $owner;

    private PlatformAdmin $admin;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Storage::fake('local');
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->forceFill(['legal_status' => 'none', 'cr_number' => null])->save();
    }

    private function send(array $data = [], bool $file = true)
    {
        return $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), $data + [
            'legal_type' => 'company', 'cr_number' => '1010123456', 'id_number' => self::ID, 'id_name' => $this->owner->name, 'id_role' => 'owner', 'confirm' => 1,
        ] + ($file ? ['document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf')] : []));
    }

    private function decide(array $data)
    {
        return $this->actingAs($this->admin, 'platform')->from(route('admin.stores.show', $this->est))->post(route('admin.stores.legal', $this->est), $data);
    }

    public function test_saudi_id_check_digit(): void
    {
        $this->assertTrue(SaudiId::valid('1000000008'));
        $this->assertTrue(SaudiId::valid('2345678904'));
        $this->assertTrue(SaudiId::valid('١٠٠٠٠٠٠٠٠٨'), 'الأرقام العربية الهندية');
        $this->assertFalse(SaudiId::valid('1000000007'), 'خانة الفحص');
        $this->assertFalse(SaudiId::valid('3000000006'), 'يبدأ بـ 1 أو 2 فقط');
        $this->assertFalse(SaudiId::valid('100000008'));
        $this->assertSame('إقامة', SaudiId::kind('2345678904'));
    }

    public function test_no_request_without_the_document_and_a_valid_id(): void
    {
        $this->send([], false)->assertSessionHasErrors('document');
        $this->send(['id_number' => ''])->assertSessionHasErrors('id_number');
        $this->send(['id_number' => '1000000007'])->assertSessionHasErrors('id_number');
        $this->send(['id_name' => ''])->assertSessionHasErrors('id_name');
        $this->send(['cr_number' => '101012345'])->assertSessionHasErrors('cr_number');
        $this->send(['legal_type' => 'freelance'])->assertSessionHasErrors('freelance_number');
        $this->send(['confirm' => null])->assertSessionHasErrors('confirm');
        $this->send(['document' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')])->assertSessionHasErrors('document');
        $this->assertSame('none', $this->est->fresh()->legal_status);
        Notification::assertNothingSent();

        // تعديل بيانات المنشأة وحده لا يصنع طلبًا
        $this->actingAs($this->owner->fresh())->put(route('manage.establishment'), ['name' => $this->est->name, 'vat_number' => '300000000000003', 'cr_number' => '1010123456'])->assertSessionHasNoErrors();
        $this->assertSame('none', $this->est->fresh()->legal_status);
        $this->get(route('structure'))->assertOk()->assertSee('id="legal"', false)->assertSee('data-missing="document"', false)->assertSee('data-missing="id_number"', false);
    }

    public function test_request_review_reject_resubmit_and_approve(): void
    {
        $this->send(['id_number' => '١٠٠٠٠٠٠٠٠٨'])->assertSessionHasNoErrors()->assertRedirect(route('structure').'#legal');
        $est = $this->est->fresh();
        $this->assertSame(['pending', 'company', '1010123456', self::ID, 'owner'], [$est->legal_status, $est->legal_type, $est->cr_number, $est->legal_id_number, $est->legal_id_role]);
        $this->assertStringStartsWith('legal/'.$est->id.'/', $est->legal_doc_path);
        Storage::disk('local')->assertExists($est->legal_doc_path);
        Notification::assertSentTo($this->admin, PlatformEvent::class);

        // التاجر يرى الحالة والرقم مخفيًا، ويفتح ملفه، والكاشير لا يصل إليه
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertOk()->assertSee('data-status="pending"', false)->assertSee('10••••••08')->assertDontSee('data-legal-missing', false);
        $this->get(route('legal-request.document'))->assertOk();
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->get(route('legal-request.document'))->assertForbidden();

        // السجل التجاري يُقفل في نافذة المنشأة ما دام الطلب قائمًا
        $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('manage.establishment'), ['name' => $est->name, 'cr_number' => '2050000000'])->assertSessionHasErrors('cr_number');
        $this->assertSame('1010123456', $est->fresh()->cr_number);

        // إرسال الطلب نفسه بلا تغيير لا يكرر المراجعة
        $this->send([], false)->assertSessionHas('status', 'لا تغيير في طلب التوثيق. عدّل ما ينقصه أو ما ذُكر في سبب الرفض ثم أرسله.');

        // المنصة: الوثيقة والهوية ومطابقة الاسم، وفتح الملف
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()
            ->assertSee('data-admin-legal-doc', false)->assertSee(self::ID)->assertSee('هوية وطنية')->assertSee('يطابق اسم المالك في الحساب')->assertDontSee('data-admin-legal-missing', false);
        $this->get(route('admin.stores.legal.document', $est))->assertOk();

        // الرفض بسبب يصل إلى التاجر
        $this->decide(['action' => 'reject', 'legal_type' => 'company', 'cr_number' => '1010123456', 'note' => 'السجل منتهي'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $est->fresh()->legal_status);
        Notification::assertSentTo($this->owner, LegalDecision::class, fn ($n) => $n->status === 'rejected' && $n->reason === 'السجل منتهي');
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertSee('data-legal-reason', false)->assertSee('السجل منتهي');

        // إعادة الإرسال بملف جديد → قيد المراجعة، والملف القديم يُحذف
        $old = $est->fresh()->legal_doc_path;
        $this->send()->assertSessionHasNoErrors();
        $this->assertSame('pending', $est->fresh()->legal_status);
        Storage::disk('local')->assertMissing($old);

        // الاعتماد
        $this->decide(['action' => 'approve', 'legal_type' => 'company', 'cr_number' => '1010123456', 'badges' => ['cr']])->assertSessionHasNoErrors();
        $this->assertSame(['approved', ['cr' => '1010123456']], [$est->fresh()->legal_status, $est->fresh()->legal_approved]);

        // تغيير الهوية بعد الاعتماد يعيد الطلب إلى المراجعة، وشارة السجل المطابقة تبقى
        $this->send(['id_number' => '2345678904', 'id_role' => 'delegate', 'id_name' => 'مفوض المنشأة'], false)->assertSessionHasNoErrors();
        $est->refresh();
        $this->assertSame(['pending', ['cr' => '1010123456']], [$est->legal_status, $est->legal_approved]);
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $est))->assertSee('إقامة')->assertSee('لا يطابق اسم المالك في الحساب');

        // تغيير نوع الكيان يحتاج وثيقته
        $this->send(['legal_type' => 'freelance', 'freelance_number' => 'FL-891075461'], false)->assertSessionHasErrors('document');
    }

    public function test_platform_cannot_approve_an_incomplete_request(): void
    {
        $this->est->forceFill(['legal_status' => 'pending', 'cr_number' => '1010123456'])->save();
        $this->actingAs($this->admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()->assertSee('data-admin-legal-missing', false);
        $this->decide(['action' => 'approve', 'legal_type' => 'company', 'cr_number' => '1010123456', 'badges' => ['cr']])->assertSessionHasErrors('action');
        $this->decide(['action' => 'approve', 'legal_type' => 'company', 'cr_number' => '12345', 'badges' => ['cr']])->assertSessionHasErrors('cr_number');
        $this->assertSame('pending', $this->est->fresh()->legal_status);
        // الرفض متاح دائمًا
        $this->decide(['action' => 'reject', 'legal_type' => 'company', 'note' => 'أرفق السجل والهوية'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $this->est->fresh()->legal_status);
    }
}
