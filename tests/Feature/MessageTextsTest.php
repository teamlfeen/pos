<?php

namespace Tests\Feature;

use App\Models\PayRequest;
use App\Models\User;
use App\Services\PosPayLinks;
use App\Support\MessageTexts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** نصوص الرسائل النصية للعملاء يكتبها التاجر (TAS-3280، البند 4) */
class MessageTextsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function owner(): User
    {
        return User::where('email', 'admin@lfeen.test')->first();
    }

    public function test_the_page_lists_each_kind_with_its_default_text_and_variables(): void
    {
        $this->actingAs($this->owner())->get(route('message-credits.show'))->assertOk()
            ->assertSee('نصوص الرسائل')
            ->assertSee('name="t[review_request]"', false)
            ->assertSee('كيف كانت تجربتك مع طلبك {number} من {store}؟ قيّم مشترياتك: {url}')
            ->assertDontSee('name="t[login_code]"', false);
    }

    public function test_the_merchant_text_is_saved_used_in_the_message_and_cleared_back_to_the_default(): void
    {
        $owner = $this->owner();
        $est = $owner->establishment;
        $req = new PayRequest(['establishment_id' => $est->id, 'sender_name' => 'متجر الوفرة', 'amount' => 75]);
        $req->id = 9;
        $default = PosPayLinks::message($req, 'https://pay.test/x');

        $this->actingAs($owner)->put(route('message-credits.texts'), ['t' => [
            'pay_link' => 'أهلًا {name}، مبلغ {amount} لطلبك {number} من {store}. ادفع هنا: {url}',
            'review_request' => __(MessageTexts::KINDS['review_request'][1]),
        ]])->assertRedirect(route('message-credits.show').'#texts');

        $est->refresh();
        $this->assertSame(['pay_link'], array_keys($est->settings['sms_templates']), 'النص المطابق للافتراضي لا يُحفظ');
        $this->assertSame('أهلًا عميلنا، مبلغ 75.00 ر.س لطلبك PL-9 من متجر الوفرة. ادفع هنا: https://pay.test/x', PosPayLinks::message($req, 'https://pay.test/x'));

        // حفظ قسم دون حقل لا يمحوه، والفارغ يعيد النص الافتراضي
        $this->actingAs($owner)->put(route('message-credits.texts'), ['t' => ['store_open' => '']]);
        $this->assertArrayHasKey('pay_link', $est->refresh()->settings['sms_templates']);
        $this->actingAs($owner)->put(route('message-credits.texts'), ['t' => ['pay_link' => '']]);
        $this->assertArrayNotHasKey('sms_templates', $est->refresh()->settings ?? []);
        $this->assertSame($default, PosPayLinks::message($req, 'https://pay.test/x'));
    }

    public function test_a_text_without_its_link_is_refused(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->from(route('message-credits.show'))
            ->put(route('message-credits.texts'), ['t' => ['review_request' => 'شكرًا لطلبك من {store}']])
            ->assertSessionHasErrors('t.review_request');
        $this->assertArrayNotHasKey('sms_templates', $owner->establishment->refresh()->settings ?? []);
    }

    public function test_kinds_follow_the_establishment_addons(): void
    {
        $est = $this->owner()->establishment;
        $est->forceFill(['addons' => ['online_store']])->save();

        $kinds = array_keys(MessageTexts::kindsFor($est->refresh()));
        $this->assertContains('abandoned_cart', $kinds);
        $this->assertContains('pay_link', $kinds);
        $this->assertNotContains('lab_result', $kinds);
        $this->assertNotContains('appointment_reminder', $kinds);
    }
}
