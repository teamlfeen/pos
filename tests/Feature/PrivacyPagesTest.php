<?php

namespace Tests\Feature;

use App\Models\DataRequest;
use App\Models\PlatformAdmin;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PrivacyPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_policies_are_public_in_both_languages_and_linked_from_the_footer(): void
    {
        config(['platform.company.cr' => '1010123456']);
        $this->get(route('privacy'))->assertOk()->assertSee('سياسة الخصوصية')->assertSee('حقوقك')->assertSee('الأطفال');
        $this->get(route('privacy.en'))->assertOk()->assertSee('Privacy policy', false)->assertSee('Your rights');
        $this->get(route('cookies'))->assertOk()->assertSee(config('session.cookie'))->assertSee('XSRF-TOKEN');
        $this->get(route('cookies.en'))->assertOk()->assertSee('What we do not use');
        // التذييل: السياسات وبيانات الجهة، وتنبيه الكوكيز
        $this->get(route('terms'))->assertOk()->assertSee(route('privacy'))->assertSee(route('data-request'))->assertSee('1010123456')->assertSee('cookieNotice');
        $this->get(route('welcome'))->assertOk()->assertSee(route('privacy'))->assertSee('cookieNotice');
        $this->get(route('login'))->assertOk()->assertSee(route('privacy'));
    }

    public function test_policy_links_open_in_a_popup_and_the_page_still_works_on_its_own(): void
    {
        // الدخول والتسجيل: الروابط تفتح نافذة منبثقة (data-peek) ويبقى الرابط نفسه احتياطًا
        $this->get(route('login'))->assertOk()->assertSee('data-peek="'.route('terms').'"', false)->assertSee('data-peek="'.route('privacy').'"', false);
        $this->get(route('signup'))->assertOk()->assertSee('data-peek="'.route('terms').'"', false);
        $this->get(route('welcome'))->assertOk()->assertSee('data-peek="'.route('terms').'#refund"', false);
        // بطاقة ضمان الاسترداد في الأسعار وشريط الكوكيز (لا التذييل وحده)
        foreach (['welcome' => '', 'welcome.en' => '.en'] as $page => $sfx) {
            $this->get(route($page))->assertOk()
                ->assertSee('#refund" data-peek="'.route('terms'.$sfx).'#refund" class="underline"', false)
                ->assertSee('class="font-medium underline" href="'.route('cookies'.$sfx).'" data-peek="'.route('cookies'.$sfx).'"', false);
        }
        $this->get(route('login'))->assertOk()->assertSee('class="font-medium underline" href="'.route('cookies').'" data-peek="'.route('cookies').'"', false);

        // طلب النافذة: جزء بلا صفحة كاملة، وفيه الأقسام وزر الصفحة المستقلة
        $peek = $this->get(route('terms'), ['X-Peek' => '1'])->assertOk()
            ->assertSee('data-peek-title', false)->assertSee('id="refund"', false)->assertSee('ضمان الاسترداد الكامل')->assertSee('فتح في صفحة مستقلة');
        $this->assertStringNotContainsString('<html', $peek->getContent());
        $this->get(route('privacy.en'), ['X-Peek' => '1'])->assertOk()->assertSee('Your rights')->assertSee(route('privacy.en'));
        // الطلب العادي صفحة كاملة كما كان
        $this->assertStringContainsString('<html', $this->get(route('terms'))->getContent());
    }

    public function test_data_request_is_stored_mailed_and_handled_by_platform_admins(): void
    {
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
        $this->get(route('data-request'))->assertOk()->assertSee('طلب حذف البيانات');
        $this->post(route('data-request.store'), ['type' => 'delete', 'name' => 'سارة', 'email' => 'sara@example.com'])->assertSessionHasErrors('confirm');
        $this->post(route('data-request.store'), ['type' => 'delete', 'name' => 'سارة', 'email' => 'sara@example.com', 'confirm' => 1, 'website' => 'x'])->assertStatus(422);
        $this->post(route('data-request.store'), ['type' => 'delete', 'name' => 'سارة', 'email' => 'sara@example.com', 'store_name' => 'متجر النخبة', 'confirm' => 1])
            ->assertRedirect(route('data-request'))->assertSessionHas('status');
        $req = DataRequest::firstOrFail();
        $this->assertSame(['delete', 'new', 'متجر النخبة'], [$req->type, $req->status, $req->store_name]);

        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->first();
        $this->actingAs($admin, 'platform')->get(route('admin.data-requests.index'))->assertOk()->assertSee('sara@example.com');
        $this->actingAs($admin, 'platform')->put(route('admin.data-requests.update', $req), ['status' => 'done', 'note' => 'حُذف الحساب'])->assertSessionHas('status');
        $this->assertNotNull($req->fresh()->handled_at);
        auth('platform')->logout();
        $this->get(route('admin.data-requests.index'))->assertRedirect();
    }
}
