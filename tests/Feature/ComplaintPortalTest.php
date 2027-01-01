<?php

namespace Tests\Feature;

use App\Models\CashRegister;
use App\Models\Complaint;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Notifications\ComplaintAlert;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3766: بوابة الشكاوى — التقديم والتحقق برمز والمتابعة برقم، وإدارتها من لوحة المنصة، وحماية البيانات */
class ComplaintPortalTest extends TestCase
{
    use RefreshDatabase;

    private PlatformAdmin $admin;

    private OnlineStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Storage::fake('local');
        config(['sms.driver' => 'log']);
        $this->admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => \App\Models\User::where('email', 'admin@lfeen.test')->value('establishment_id'), 'branch_id' => $register->branch_id, 'location_id' => $register->location_id,
            'slug' => 'complaint-shop', 'name' => 'متجر الوفاء', 'is_active' => true, 'pickup' => true]);
    }

    private function submit(array $data = [])
    {
        return $this->post(route('complaints.store'), $data + [
            'role' => 'customer', 'type' => 'order', 'store' => 'https://store.lfeen.com/s/complaint-shop', 'subject' => 'لم يصل طلبي', 'body' => 'طلبت منذ أسبوعين ولم يصل الطلب رقم 1234 ولم يرد المتجر.',
            'name' => 'سارة', 'channel' => 'phone', 'phone' => '0551234567', 'agree' => 1,
            'files' => [UploadedFile::fake()->image('invoice.jpg')],
        ]);
    }

    private function verified(): Complaint
    {
        $this->submit()->assertSessionHasNoErrors()->assertRedirect(route('complaints.verify'));
        $this->get(route('complaints.verify'))->assertOk()->assertSee('055•••••67');
        $this->post(route('complaints.verify.check'), ['code' => session('complaint_debug_code')])->assertSessionHasNoErrors();

        return Complaint::latest('id')->firstOrFail();
    }

    public function test_submit_verify_and_track_by_reference(): void
    {
        $this->get(route('complaints.create'))->assertOk()->assertSee('data-complaint-form', false);
        $this->get(route('complaints.en.create'))->assertOk()->assertSee('Submit a complaint');

        // قبل التحقق لا رقم ولا وصول للفريق
        $this->submit();
        $c = Complaint::latest('id')->first();
        $this->assertSame(['unverified', null, $this->store->id], [$c->status, $c->reference, $c->online_store_id]);
        $this->assertSame(0, $this->actingAs($this->admin, 'platform')->get(route('admin.complaints.index'))->viewData('complaints')->total());
        $this->post(route('complaints.verify.check'), ['code' => '000000'])->assertSessionHasErrors('code');

        $this->post(route('complaints.verify.check'), ['code' => session('complaint_debug_code')])->assertSessionHasNoErrors()->assertRedirect(route('complaints.show', $c->token));
        $c->refresh();
        $this->assertSame('new', $c->status);
        $this->assertMatchesRegularExpression('/^C\d{8}$/', $c->reference);
        $this->assertNotNull($c->due_at);
        Notification::assertSentTo($this->admin, ComplaintAlert::class);

        // المتابعة بالرقم والجوال بصيغة أخرى، ورقم بجوال آخر لا يكشف شيئًا
        $this->post(route('complaints.track.find'), ['reference' => strtolower($c->reference), 'contact' => '+966551234567'])->assertRedirect(route('complaints.show', $c->token));
        $this->post(route('complaints.track.find'), ['reference' => $c->reference, 'contact' => '0559999999'])->assertSessionHasErrors('reference');
        $this->get(route('complaints.show', $c->token))->assertOk()->assertSee($c->reference)->assertSee('متجر الوفاء')
            ->assertSee('invoice.jpg')->assertDontSee('0551234567')->assertDontSee('سارة');
        $msg = $c->messages()->first();
        $this->get(route('complaints.file', [$c->token, $msg->id, 0]))->assertOk();
    }

    public function test_admin_replies_notes_and_status_reach_the_complainant_and_rating(): void
    {
        $c = $this->verified();
        $this->actingAs($this->admin, 'platform')->get(route('admin.complaints.index'))->assertOk()->assertSee($c->reference);
        $this->get(route('admin.complaints.index', ['type' => 'fraud']))->assertDontSee($c->reference);
        $this->get(route('admin.complaints.show', $c))->assertOk()->assertSee('0551234567');

        // ملاحظة داخلية لا يراها، ورد عام يراه وينتظر رده
        $this->post(route('admin.complaints.reply', $c), ['body' => 'تواصلت مع المتجر هاتفيًا', 'internal' => 1])->assertSessionHasNoErrors();
        $this->post(route('admin.complaints.reply', $c), ['body' => 'أرسل لنا صورة الفاتورة من فضلك', 'wait' => 1])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['waiting', $this->admin->id], [$c->status, $c->assigned_admin_id]);
        $this->assertNotNull($c->first_response_at);
        $page = route('complaints.show', $c->token);
        $this->get($page)->assertSee('أرسل لنا صورة الفاتورة من فضلك')->assertDontSee('تواصلت مع المتجر هاتفيًا')->assertSee('data-complaint-waiting', false);

        // رده يعيدها إلى المعالجة
        $this->post(route('complaints.reply', $c->token), ['body' => 'أرفقت الفاتورة', 'files' => [UploadedFile::fake()->create('inv.pdf', 30, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('open', $c->fresh()->status);
        $this->post(route('complaints.reply', $c->token), ['files' => [UploadedFile::fake()->create('x.exe', 5)]])->assertSessionHasErrors('files.0');

        // لا تقييم قبل الحل، ثم الحل والتقييم مرة واحدة
        $this->post(route('complaints.rate', $c->token), ['rating' => 5])->assertSessionHasErrors('rating');
        $this->actingAs($this->admin, 'platform')->put(route('admin.complaints.update', $c), ['status' => 'resolved', 'priority' => 'high', 'assigned_admin_id' => $this->admin->id])->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(['resolved', 'high'], [$c->status, $c->priority]);
        $this->assertNotNull($c->resolved_at);
        $this->get($page)->assertSee('data-complaint-rate', false)->assertSee('تغيّرت الحالة إلى «حُلّت»');
        $this->post(route('complaints.rate', $c->token), ['rating' => 4, 'note' => 'سريع'])->assertSessionHasNoErrors();
        $this->post(route('complaints.rate', $c->token), ['rating' => 1])->assertSessionHasErrors('rating');
        $this->assertSame(4, $c->fresh()->rating);
        $this->actingAs($this->admin, 'platform')->get(route('admin.complaints.show', $c))->assertSee('data-admin-rating', false);

        // الإغلاق يمنع الردود
        $this->put(route('admin.complaints.update', $c), ['status' => 'closed', 'priority' => 'high'])->assertSessionHasNoErrors();
        $this->post(route('complaints.reply', $c->token), ['body' => 'شيء آخر'])->assertSessionHasErrors('body');
    }

    public function test_guards_against_spam_and_bad_input(): void
    {
        $this->submit(['website' => 'http://spam.example'])->assertSessionHasErrors('website');
        $this->submit(['store' => ''])->assertSessionHasErrors('store'); // شكوى طلب بلا متجر
        $this->submit(['channel' => 'email', 'email' => 'not-an-email'])->assertSessionHasErrors('email');
        $this->submit(['files' => [UploadedFile::fake()->create('a.zip', 10)]])->assertSessionHasErrors('files.0');
        $this->assertSame(0, Complaint::count());

        // شكوى على النظام بلا متجر، بالبريد
        $this->submit(['type' => 'platform', 'store' => '', 'channel' => 'email', 'email' => 'Sara@Example.com', 'files' => []])->assertSessionHasNoErrors();
        $c = Complaint::latest('id')->first();
        $this->assertSame(['email', 'sara@example.com', null], [$c->channel, $c->contact, $c->online_store_id]);

        // خمس محاولات خاطئة تُنهي الرمز
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('complaints.verify.check'), ['code' => '111111']);
        }
        $good = session('complaint_debug_code');
        $this->post(route('complaints.verify.check'), ['code' => $good])->assertSessionHasErrors('code');
        $this->assertSame('unverified', $c->fresh()->status);
        // لا تُفتح صفحة شكوى غير مؤكدة برابطها
        $this->get(route('complaints.show', $c->token))->assertNotFound();
    }
}
