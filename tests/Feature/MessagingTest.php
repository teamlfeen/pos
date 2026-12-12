<?php

namespace Tests\Feature;

use App\Mail\AccountNotice;
use App\Models\CashRegister;
use App\Models\Conversation;
use App\Models\Establishment;
use App\Models\MessageTemplate;
use App\Models\OnlineOrder;
use App\Models\OnlineStore;
use App\Models\Party;
use App\Models\PlatformAdmin;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** المراسلة (TAS-2916): العميل مع المتجر، والتاجر مع عملائه، والتاجر مع دعم المنصة */
class MessagingTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private OnlineStore $store;

    private Party $customer;

    private OnlineOrder $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake('local');
        Mail::fake();
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $this->owner->establishment;
        $est->update(['addons' => [...($est->addons ?? []), 'messages', 'online_store']]);
        $register = CashRegister::whereHas('openSession')->firstOrFail();
        $this->store = OnlineStore::create(['establishment_id' => $est->id, 'branch_id' => $register->branch_id, 'location_id' => $register->location_id, 'stock_source' => 'location',
            'slug' => 'chat-shop', 'name' => 'متجر المراسلة', 'is_active' => true, 'pickup' => true, 'delivery' => false, 'require_login' => false]);
        $this->customer = Party::create(['establishment_id' => $est->id, 'kind' => 'individual', 'code' => 'C-CHT', 'name' => 'سارة العميلة', 'phone' => '0551112299', 'email' => 'sara@example.com', 'is_customer' => true]);
        $this->order = OnlineOrder::create(['establishment_id' => $est->id, 'online_store_id' => $this->store->id, 'branch_id' => $this->store->branch_id, 'location_id' => $this->store->location_id,
            'party_id' => $this->customer->id, 'number' => 'W-CHT-1', 'customer_name' => $this->customer->name, 'customer_phone' => $this->customer->phone, 'fulfilment' => 'pickup',
            'status' => 'new', 'subtotal' => 50, 'total' => 50]);
    }

    private function asCustomer(): static
    {
        return $this->withSession(['store_customer.'.$this->store->establishment_id.'.id' => $this->customer->id]);
    }

    /** العميل يراسل المتجر من صفحة طلبه دون دخول */
    private function customerWrites(string $body = 'متى يجهز طلبي؟', array $files = []): Conversation
    {
        $this->post(route('store.order-contact.store', $this->order->public_token, false), ['body' => $body, 'files' => $files])->assertRedirect();

        return Conversation::where('online_order_id', $this->order->id)->latest('id')->firstOrFail();
    }

    public function test_customer_writes_from_the_order_page_and_the_merchant_is_notified_in_the_bell(): void
    {
        $this->get(route('store.track', $this->order->public_token, false))->assertOk()->assertSee('data-order-contact', false);
        $this->get(route('store.order-contact', $this->order->public_token, false))->assertOk()->assertSee(__('بخصوص طلبي #:n', ['n' => 'W-CHT-1']));

        $c = $this->customerWrites('متى يجهز طلبي؟', [UploadedFile::fake()->image('receipt.jpg', 400, 300)]);

        $this->assertSame('customer', $c->channel);
        $this->assertSame($this->customer->id, $c->party_id);
        $this->assertSame('customer', $c->last_sender);
        $this->assertSame(1, $c->merchant_unread);
        $msg = $c->messages()->first();
        $this->assertSame('متى يجهز طلبي؟', $msg->body);
        Storage::disk('local')->assertExists($msg->attachments[0]['path']);

        // الجرس مرة واحدة للمحادثة حتى لو كتب العميل مرة أخرى قبل أن يفتحها الموظف
        $this->post(route('store.conversation.reply', $c->access_token, false), ['body' => 'وهل التوصيل متاح؟'])->assertRedirect();
        $bell = $this->owner->unreadNotifications()->get()->filter(fn ($n) => ($n->data['ref_type'] ?? null) === 'conversation');
        $this->assertCount(1, $bell);
        $this->assertSame(2, $c->refresh()->merchant_unread);

        // فتح الجرس يوصل إلى المحادثة، وفتحها يصفّر غير المقروء ويعلّم الإشعار مقروءًا
        $this->actingAs($this->owner)->get(route('my-notifications.open', $bell->first()->id))->assertRedirect(route('inbox.show', $c));
        $this->actingAs($this->owner)->get(route('inbox.show', $c))->assertOk()->assertSee('متى يجهز طلبي؟')->assertSee('receipt.jpg');
        $this->assertSame(0, $c->refresh()->merchant_unread);
        $this->assertSame(0, $this->owner->unreadNotifications()->count());

        // صورة المرفق تُعرض للتاجر، ولا تُفتح بمحادثة أخرى
        $this->actingAs($this->owner)->get(route('inbox.file', [$c, $msg->id, 0]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $other = Conversation::create(['establishment_id' => $c->establishment_id, 'channel' => 'customer', 'subject' => 'x']);
        $this->actingAs($this->owner)->get(route('inbox.file', [$other, $msg->id, 0]))->assertNotFound();
    }

    public function test_merchant_reply_reaches_the_customer_once_by_email_and_reopens_closed_conversations(): void
    {
        $c = $this->customerWrites();
        $this->actingAs($this->owner)->post(route('inbox.reply', $c), ['body' => 'يجهز خلال ساعة، شكرًا لك.'])->assertRedirect(route('inbox.show', $c));
        $this->actingAs($this->owner)->post(route('inbox.reply', $c), ['body' => 'وسنرسل لك رسالة عند الجاهزية.', 'close' => 1]);

        $c->refresh();
        $this->assertSame('closed', $c->status);
        $this->assertSame(2, $c->other_unread);
        $this->assertSame($this->owner->id, $c->assigned_user_id); // أول من يرد يصير مسؤولها
        // بلا مزوّد رسائل نصية يصل الإشعار بالبريد، مرة واحدة لا مع كل رد
        Mail::assertSent(AccountNotice::class, 1);
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo('sara@example.com') && str_contains((string) $m->url, $c->access_token));

        // العميل يفتح الرابط: يرى الرد ويصير مقروءًا، ورده يعيد فتح المحادثة
        $this->get(route('store.conversation', $c->access_token, false))->assertOk()->assertSee('يجهز خلال ساعة، شكرًا لك.');
        $this->assertSame(0, $c->refresh()->other_unread);
        $this->post(route('store.conversation.reply', $c->access_token, false), ['body' => 'تمام، شكرًا']);
        $this->assertSame('open', $c->refresh()->status);
    }

    public function test_customer_with_email_gets_the_reply_by_email_not_sms_even_with_an_sms_provider(): void
    {
        \App\Models\PlatformSetting::put('sms', ['driver' => 'madar', 'key' => \Illuminate\Support\Facades\Crypt::encryptString('tok'), 'sender' => 'LFEEN']);
        \Illuminate\Support\Facades\Http::fake();
        $c = $this->customerWrites();
        $this->actingAs($this->owner)->post(route('inbox.reply', $c), ['body' => 'جاهز للاستلام.']);
        Mail::assertSent(AccountNotice::class, fn ($m) => $m->hasTo('sara@example.com'));
        \Illuminate\Support\Facades\Http::assertNothingSent(); // لا رسالة نصية ولا واتساب ما دام للعميل بريد

        // بلا بريد: رسالة نصية عبر المزوّد
        Mail::fake();
        $this->customer->update(['email' => null]);
        $c2 = $this->customerWrites();
        $this->actingAs($this->owner)->post(route('inbox.reply', $c2), ['body' => 'ردنا الثاني.']);
        Mail::assertNothingSent();
        $this->assertTrue(\App\Models\MessageLog::where('kind', 'chat_reply')->where('channel', 'sms')->exists()); // نصية عبر المزوّد (أو محجوبة بالرصيد)
    }

    public function test_reply_is_not_sent_to_a_customer_who_reads_it_within_the_delay(): void
    {
        $c = $this->customerWrites();
        \Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($this->owner)->post(route('inbox.reply', $c), ['body' => 'تفضل، طلبك جاهز.']);
        $job = null;
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\NotifyConversationCustomer::class, function ($j) use (&$job, $c) {
            $job = $j;

            return $j->conversationId === $c->id && $j->delay !== null;
        });
        // العميل متصل: يفتح المحادثة قبل انتهاء المهلة، فلا يصله بريد
        $this->get(route('store.conversation', $c->access_token, false))->assertOk();
        $job->handle();
        Mail::assertNothingSent();
    }

    public function test_logged_in_customer_sees_my_messages_and_starts_a_conversation_about_an_order(): void
    {
        $this->get(route('store.messages', $this->store->slug, false))->assertRedirect();
        $this->asCustomer()->get(route('store.messages', $this->store->slug, false))->assertOk()->assertSee('data-messages-empty', false);
        $this->asCustomer()->post(route('store.messages.store', $this->store->slug, false), ['order' => $this->order->public_token, 'subject' => 'المقاس', 'body' => 'هل يتوفر مقاس أكبر؟'])->assertRedirect();

        $c = Conversation::where('party_id', $this->customer->id)->firstOrFail();
        $this->assertSame($this->order->id, $c->online_order_id);
        $this->asCustomer()->get(route('store.messages', $this->store->slug, false))->assertOk()->assertSee('المقاس');
    }

    public function test_auto_reply_store_button_and_addon_switch(): void
    {
        $this->actingAs($this->owner)->put(route('inbox.settings'), ['notify' => 'none', 'store_button' => 1, 'auto_reply' => 'شكرًا لتواصلك، نرد خلال ساعة.'])->assertRedirect();
        $c = $this->customerWrites();
        $this->assertSame(['customer', 'system'], $c->messages()->pluck('sender')->all());
        $this->assertSame(1, $c->merchant_unread); // الرد الآلي لا يُعدّ ردًّا من الموظف

        // إخفاء الزر يوقف بدء محادثات جديدة، والمحادثات القائمة برابطها كذلك
        $this->actingAs($this->owner)->put(route('inbox.settings'), ['notify' => 'auto', 'store_button' => 0]);
        $this->get(route('store.track', $this->order->public_token, false))->assertOk()->assertDontSee('data-order-contact', false);
        $this->get(route('store.order-contact', $this->order->public_token, false))->assertNotFound();

        // إيقاف الإضافة يخفي صندوق الرسائل من لوحة التاجر
        $this->actingAs($this->owner)->put(route('inbox.settings'), ['notify' => 'auto', 'store_button' => 1]);
        $est = $this->owner->establishment->fresh();
        $est->update(['addons' => array_values(array_diff($est->addons, ['messages']))]);
        $this->actingAs($this->owner->fresh())->get(route('inbox.index'))->assertRedirect();
    }

    public function test_merchant_starts_a_conversation_by_phone_assigns_it_and_uses_quick_replies(): void
    {
        $this->actingAs($this->owner)->post(route('inbox.store'), ['phone' => '0500000000', 'subject' => 'عرض', 'body' => 'مرحبًا'])->assertSessionHasErrors('phone');
        $this->actingAs($this->owner)->post(route('inbox.store'), ['phone' => '0551112299', 'subject' => 'عرض خاص لك', 'body' => 'لديك خصم 10%'])->assertRedirect();
        $c = Conversation::where('subject', 'عرض خاص لك')->firstOrFail();
        $this->assertSame($this->customer->id, $c->party_id);
        $this->assertSame('merchant', $c->last_sender);

        $this->actingAs($this->owner)->post(route('inbox.templates.store'), ['title' => 'شكر', 'body' => 'شكرًا {name} على طلبك {order} من {store}.'])->assertRedirect();
        $t = MessageTemplate::where('title', 'شكر')->firstOrFail();
        $this->actingAs($this->owner)->get(route('inbox.index', ['order' => $this->order->public_id]))->assertOk()->assertSee('W-CHT-1');

        $oc = $this->customerWrites();
        $this->actingAs($this->owner)->get(route('inbox.show', $oc))->assertOk()->assertSee('شكرًا سارة العميلة على طلبك #W-CHT-1 من متجر المراسلة.');

        // الإسناد لموظف يرى الصندوق فقط، وبعده يصله الجرس وحده
        $cashier = User::where('establishment_id', $this->owner->establishment_id)->where('id', '!=', $this->owner->id)->where('is_active', true)->get()->first(fn ($u) => $u->canRoute('inbox.index'));
        $this->assertNotNull($cashier);
        $this->actingAs($this->owner)->post(route('inbox.assign', $oc), ['user' => $cashier->id])->assertRedirect();
        $this->owner->unreadNotifications()->update(['read_at' => now()]);
        $this->post(route('store.conversation.reply', $oc->access_token, false), ['body' => 'هل وصلكم سؤالي؟']);
        $this->assertSame(0, $this->owner->unreadNotifications()->count());
        $this->assertSame(1, $cashier->unreadNotifications()->count());
        $this->actingAs($this->owner)->post(route('inbox.assign', $oc), ['user' => 999999])->assertSessionHasErrors('user');
    }

    public function test_another_establishment_cannot_open_the_conversation(): void
    {
        $c = $this->customerWrites();
        $stranger = User::factory()->create(['establishment_id' => Establishment::create(['name' => 'منشأة أخرى'])->id, 'role' => 'owner']);
        $this->actingAs($stranger)->get(route('inbox.show', $c))->assertNotFound();
        $this->actingAs($stranger)->post(route('inbox.reply', $c), ['body' => 'x'])->assertNotFound();
        $this->get('/c/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_support_ticket_goes_to_the_platform_and_its_reply_back_to_the_merchant(): void
    {
        $this->actingAs($this->owner)->post(route('support.store'), [
            'subject' => 'تقرير الشبكة لا يطابق', 'category' => 'technical', 'priority' => 'high', 'body' => 'الفرق 20 ريالًا في وردية أمس.',
            'files' => [UploadedFile::fake()->create('report.pdf', 120, 'application/pdf')],
        ])->assertRedirect();
        $t = Conversation::where('channel', 'support')->firstOrFail();
        $this->assertSame($this->owner->id, $t->created_by_user_id);
        $this->actingAs($this->owner)->get(route('support.index'))->assertOk()->assertSee('تقرير الشبكة لا يطابق');

        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.support.index'))->assertOk()->assertSee('تقرير الشبكة لا يطابق');
        $this->actingAs($admin, 'platform')->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.support.index'), false);
        $this->actingAs($admin, 'platform')->get(route('admin.support.show', $t))->assertOk()->assertSee('report.pdf');
        $msg = $t->messages()->first();
        $this->actingAs($admin, 'platform')->get(route('admin.support.file', [$t, $msg->id, 0]))->assertOk();
        $this->actingAs($admin, 'platform')->post(route('admin.support.reply', $t), ['body' => 'راجعنا الوردية، والفرق من عملية مسترجعة.'])->assertRedirect();
        $this->actingAs($admin, 'platform')->put(route('admin.support.update', $t), ['status' => 'closed', 'priority' => 'normal', 'category' => 'payments'])->assertRedirect();

        $t->refresh();
        $this->assertSame(['closed', 'normal', 'payments', 'platform'], [$t->status, $t->priority, $t->category, $t->last_sender]);
        $n = $this->owner->unreadNotifications()->get()->first(fn ($n) => ($n->data['ref_type'] ?? null) === 'support');
        $this->assertNotNull($n);
        $this->actingAs($this->owner)->get(route('my-notifications.open', $n->id))->assertRedirect(route('support.show', $t));
        $this->actingAs($this->owner)->get(route('support.show', $t))->assertOk()->assertSee('راجعنا الوردية');
        $this->assertSame(0, $t->refresh()->merchant_unread);

        // تذكرة التاجر لا تظهر في صندوق رسائل العملاء، ولا يفتحها بمسار المحادثات
        $this->actingAs($this->owner)->get(route('inbox.show', $t))->assertNotFound();
    }

    public function test_attachments_are_limited_to_images_and_pdf(): void
    {
        $this->post(route('store.order-contact.store', $this->order->public_token, false), ['body' => 'ملف', 'files' => [UploadedFile::fake()->create('run.exe', 10)]])->assertSessionHasErrors('files.0');
        $this->post(route('store.order-contact.store', $this->order->public_token, false), [])->assertSessionHasErrors('body');
        $this->assertSame(0, Conversation::count());
    }

    public function test_staff_without_the_page_cannot_open_the_inbox(): void
    {
        $role = Role::create(['establishment_id' => $this->owner->establishment_id, 'name' => 'مخزن فقط', 'permissions' => ['stock']]);
        $u = User::factory()->create(['establishment_id' => $this->owner->establishment_id, 'role' => 'staff', 'role_id' => $role->id]);
        $this->actingAs($u)->get(route('inbox.index'))->assertForbidden();
        $this->actingAs($u)->get(route('support.index'))->assertForbidden();
    }
}
