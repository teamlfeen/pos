<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** «تذكرني» في لوحة التحكم: 90 يومًا، مفعّل افتراضيًا، ويتمدد مع كل عودة */
class RememberLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_remember_is_checked_by_default_and_lasts_ninety_days(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="remember" class="rounded" checked', false);

        $res = $this->post('/login', ['email' => 'admin@sabeel.test', 'password' => 'Admin@123', 'remember' => 'on'])->assertRedirect('/');
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === Auth::guard('web')->getRecallerName());
        $this->assertNotNull($cookie);
        $this->assertEqualsWithDelta(90, now()->diffInDays(\Illuminate\Support\Carbon::createFromTimestamp($cookie->getExpiresTime())), 0.01);
    }

    public function test_returning_within_ninety_days_signs_in_and_renews_the_cookie(): void
    {
        $user = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $user->forceFill(['remember_token' => 'rt-'.str_repeat('a', 56)])->save();
        $name = Auth::guard('web')->getRecallerName();
        $value = $user->id.'|'.$user->remember_token.'|'.hash_hmac('sha256', $user->getAuthPassword(), config('app.key'));

        $this->travel(80)->days();
        $res = $this->withCookie($name, $value)->get('/');
        $this->assertAuthenticatedAs($user);
        $cookie = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === $name);
        $this->assertNotNull($cookie, 'الكوكي يُجدَّد');
        $this->assertEqualsWithDelta(90, now()->diffInDays(\Illuminate\Support\Carbon::createFromTimestamp($cookie->getExpiresTime())), 0.01);
    }

    private function recaller(User $user, string $token): array
    {
        return [Auth::guard('web')->getRecallerName(), $user->id.'|'.$token.'|'.hash_hmac('sha256', $user->getAuthPassword(), config('app.key'))];
    }

    public function test_idle_session_lasts_a_full_day_by_default(): void
    {
        $this->assertStringContainsString("env('SESSION_LIFETIME', 1440)", file_get_contents(config_path('session.php')));
        $this->assertStringContainsString("SESSION_LIFETIME=1440\n", file_get_contents(base_path('.env.example')));
    }

    public function test_logout_is_recorded_and_ends_remember_on_other_devices_with_a_logged_reason(): void
    {
        $user = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $user->forceFill(['remember_token' => 'rt-'.str_repeat('b', 56)])->save();
        [$name, $value] = $this->recaller($user, $user->remember_token);

        // جهاز آخر يسجّل الخروج: يُسجَّل، ولا يُعدّ طلبه «تذكرني» مرفوضًا
        $this->withCookie($name, $value)->get('/')->assertOk();
        $this->post('/logout')->assertRedirect('/login');
        $this->assertDatabaseHas('login_events', ['guard' => 'web', 'user_id' => $user->id, 'event' => 'logout']);
        $this->assertDatabaseMissing('login_events', ['event' => 'remember_rejected']);

        // الجهاز الأول يعود بكوكيه القديم: يُطلب الدخول، ويُسجَّل السبب مرة واحدة ويُحذف الكوكي
        Auth::forgetGuards();
        $this->flushSession();
        $this->app['cookie']->flushQueuedCookies();
        // وسيط auth يسبق بالأولوية، فيُرصد الكوكي في صفحة الدخول التي يتبعها المتصفح ومعه الكوكي نفسه
        $this->withCookie($name, $value)->get('/settings/home')->assertRedirect('/login');
        $res = $this->withCookie($name, $value)->get('/login')->assertOk();
        $this->assertGuest();
        $this->assertDatabaseHas('login_events', ['guard' => 'web', 'user_id' => $user->id, 'event' => 'remember_rejected', 'method' => 'cycled']);
        $forget = collect($res->headers->getCookies())->first(fn ($c) => $c->getName() === $name);
        $this->assertTrue($forget && $forget->getExpiresTime() < time(), 'الكوكي المرفوض يُحذف');
        $this->assertSame(1, DB::table('login_events')->where('event', 'remember_rejected')->count());
    }

    public function test_remember_cleared_by_password_change_is_logged_as_cleared(): void
    {
        $user = User::where('email', 'admin@sabeel.test')->firstOrFail();
        [$name, $value] = $this->recaller($user, 'rt-'.str_repeat('c', 56));
        $user->forceFill(['remember_token' => null])->save();

        $this->withCookie($name, $value)->get('/login')->assertOk();
        $this->assertGuest();
        $this->assertSame(1, DB::table('login_events')->where(['user_id' => $user->id, 'event' => 'remember_rejected', 'method' => 'cleared'])->count());
    }
}
