<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\StaffUpdate;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TAS-3235 (طلب حسن 09/12): الإشعار المفتوح يبقى في الجرس 24 ساعة بعد فتحه بشكل «مقروء»،
 * والعدد على الجرس للجديد فقط، و«تعليم الكل كمقروء» لا يُخلي القائمة.
 */
class BellNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->owner->notifications()->delete();
    }

    private function notify(string $title): string
    {
        $this->travel(1)->minutes(); // ترتيب ثابت بين إشعارين في الثانية نفسها
        $this->owner->notify(new StaffUpdate('subscription', $title, 'تفاصيل', 'subscription', 0));

        return $this->owner->notifications()->latest()->value('id');
    }

    public function test_an_opened_notification_stays_in_the_bell_for_24_hours_as_read(): void
    {
        $opened = $this->notify('اشتراكك يتجدد غدًا');
        $this->notify('طلب منيو جديد');
        $this->actingAs($this->owner)->get(route('my-notifications.open', $opened))->assertRedirect();

        $page = $this->get(route('dashboard'))->assertOk();
        $page->assertSee('اشتراكك يتجدد غدًا')->assertSee('طلب منيو جديد')
            ->assertSee('data-notif="read"', false)->assertSee('data-notif="unread"', false)->assertSee('تعليم الكل كمقروء');
        // الجديد قبل المقروء
        $page->assertSeeInOrder(['طلب منيو جديد', 'اشتراكك يتجدد غدًا']);

        // بعد 24 ساعة من فتحه يخرج من الجرس
        $this->travel(25)->hours();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('اشتراكك يتجدد غدًا')->assertSee('طلب منيو جديد');
    }

    public function test_mark_all_read_keeps_the_list_and_clears_the_count(): void
    {
        $this->notify('إشعار أول');
        $this->notify('إشعار ثان');
        $this->actingAs($this->owner)->from(route('dashboard'))->post(route('my-notifications.read-all'))->assertRedirect();

        $this->assertSame(2, $this->owner->bellNotifications()->count());
        $this->assertSame(0, $this->owner->unreadNotifications()->count());
        $this->get(route('dashboard'))->assertOk()->assertSee('إشعار أول')->assertSee('إشعار ثان')
            ->assertDontSee('data-notif="unread"', false)->assertDontSee('تعليم الكل كمقروء');
    }
}
