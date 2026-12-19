<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\KitchenTicket;
use App\Models\Plan;
use App\Models\Product;
use App\Models\RestaurantOrder;
use App\Models\TableRequest;
use App\Models\User;
use App\Services\MenuOrdering;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * مواعيد محددة للطلب المجدول (TAS-3639): يضع التاجر أوقاتًا بأسمائها، ولكل موعد إقفال في يومه أو في اليوم السابق،
 * وأيام وطرق وسعة. الطلب بعد الإقفال لا يرى الموعد ويذهب إلى أقرب موعد متاح ولو في الغد، والخادم يتحقق من ذلك.
 */
class MenuFixedTimesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private CashRegister $register;

    private Branch $branch;

    private Product $burger;

    protected function setUp(): void
    {
        parent::setUp();
        // الثلاثاء 12:00 بتوقيت العرض
        $this->travelTo(Carbon::create(2026, 12, 1, 12, 0, 0, config('app.display_timezone')));
        $this->seed(DatabaseSeeder::class);
        $this->signupStore([
            'store_name' => 'مطعم المواعيد', 'owner_name' => 'سالم', 'email' => 'fixed@food.test', 'phone' => '0501112288',
            'password' => 'Secret123', 'password_confirmation' => 'Secret123', 'plan' => Plan::SINGLE, 'cycle' => 'monthly', 'terms' => '1', 'business_mode' => 'restaurant',
        ])->assertRedirect(route('onboarding', 'identity'));
        $this->owner = User::where('email', 'fixed@food.test')->first();
        $this->register = CashRegister::whereHas('branch', fn ($q) => $q->where('establishment_id', $this->owner->establishment_id))->first();
        $this->branch = $this->register->branch;
        $this->actingAs($this->owner)->post(route('products.store'), ['name' => 'برجر لحم', 'sku' => 'B1', 'type' => 'service', 'unit' => 'حبة', 'price' => 30, 'is_active' => 1])->assertSessionHasNoErrors();
        $this->burger = Product::where(['establishment_id' => $this->owner->establishment_id, 'sku' => 'B1'])->first();
        auth()->logout();
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9');
    }

    private function enable(array $ordering): void
    {
        $this->actingAs($this->owner)->put(route('menu-settings.update', $this->branch), ['ordering' => $ordering])->assertSessionHasNoErrors();
        auth()->logout();
        $this->branch->refresh();
    }

    private function order(array $data)
    {
        return $this->postJson(route('branch.menu.order', $this->branch->menu_token), $data + ['items' => [['product_id' => $this->burger->id, 'quantity' => 2]]]);
    }

    private function accept(int $id)
    {
        return $this->actingAs($this->owner)->postJson(route('restaurant.requests.accept', TableRequest::findOrFail($id)), ['register' => $this->register->id])->assertOk();
    }

    private function hours(string $from, string $to): void
    {
        $layout = (array) $this->branch->menu_layout;
        $layout['hours'] = ['on' => true, 'from' => $from, 'to' => $to, 'days' => [0, 1, 2, 3, 4, 5, 6]];
        $this->branch->forceFill(['menu_layout' => $layout])->save();
    }

    private function fixed(array $times, array $extra = []): void
    {
        $this->enable(['delivery' => ['on' => 1, 'timing' => 'scheduled'], 'pickup' => ['on' => 1, 'timing' => 'both'],
            'schedule' => ['mode' => 'fixed', 'times_sent' => 1, 'times' => $times, 'ahead' => 7, 'unit' => 'day', 'lead' => 30, 'hours' => 0] + $extra]);
    }

    private function ats(string $way, ?string $date = null): array
    {
        return collect(MenuOrdering::slots($this->branch->refresh(), $way, null, $date))->pluck('slots')->flatten(1)->pluck('at')->all();
    }

    public function test_cutoff_moves_the_order_to_the_nearest_time_even_tomorrow(): void
    {
        // الثلاثاء 12:00: الظهر 13:00 يُقفل 11:00 (مضى)، والمغرب 18:00 يُقفل 15:00
        $this->fixed([
            ['time' => '18:00', 'name' => 'المغرب', 'name_en' => 'Evening', 'cutoff' => '15:00'],
            ['time' => '13:00', 'name' => 'الظهر', 'cutoff' => '11:00'],
        ]);
        $sch = MenuOrdering::schedule($this->branch);
        $this->assertSame('fixed', $sch['mode']);
        $this->assertSame(['13:00', '18:00'], array_column($sch['times'], 'time')); // مرتبة بالوقت
        $first = MenuOrdering::slots($this->branch, 'delivery')[0];
        $this->assertSame(['اليوم', '2026-12-01 18:00', 'المغرب · 18:00'], [$first['label'], $first['slots'][0]['at'], $first['slots'][0]['label']]);
        $this->assertNotContains('2026-12-01 13:00', $this->ats('delivery'));
        $this->assertContains('2026-12-02 13:00', $this->ats('delivery'));

        // بعد إقفال المغرب: أقرب موعد ظهر الغد
        $this->travelTo(Carbon::create(2026, 12, 1, 15, 30, 0, config('app.display_timezone')));
        $first = MenuOrdering::slots($this->branch->refresh(), 'delivery')[0];
        $this->assertSame(['غدًا', '2026-12-02 13:00'], [$first['label'], $first['slots'][0]['at']]);
        $this->assertSame('غدًا الظهر · 13:00', MenuOrdering::forMenu($this->branch)['methods']['delivery']['next']);

        // الخادم يرفض الموعد المقفل، ويقبل التالي ويحفظ اسمه في الطلب
        $base = ['method' => 'pickup', 'name' => 'هند', 'phone' => '0551235555', 'when' => 'scheduled'];
        $this->order($base + ['at' => '2026-12-01 18:00'])->assertStatus(422)->assertJsonValidationErrors('at');
        $this->order($base + ['at' => '2026-12-01 18:30'])->assertStatus(422)->assertJsonValidationErrors('at'); // ليس من المواعيد
        $id = $this->order($base + ['at' => '2026-12-02 18:00'])->assertCreated()->json('id');
        $this->assertSame('غدًا المغرب · 18:00', TableRequest::findOrFail($id)->contact['time']);

        // بالإنجليزية اسم الموعد الإنجليزي
        app()->setLocale('en');
        $this->assertSame('Evening · 18:00', MenuOrdering::slots($this->branch, 'delivery')[0]['slots'][1]['label']);
    }

    public function test_previous_day_cutoff_days_methods_and_capacity(): void
    {
        // الشحن: موعد 10:00 يُقفل 20:00 في اليوم السابق، أيام الأحد إلى الخميس، للتوصيل فقط، بسعة طلب واحد
        $this->fixed([['time' => '10:00', 'name' => 'شحنة الصباح', 'cutoff' => '20:00', 'cutoff_day' => 1, 'days' => [0, 1, 2, 3, 4], 'methods' => ['delivery'], 'capacity' => 1]]);
        // الثلاثاء 12:00: اليوم مضى، والأربعاء مفتوح حتى 20:00 الليلة
        $this->assertSame('2026-12-02 10:00', $this->ats('delivery')[0]);
        $this->assertNotContains('2026-12-04 10:00', $this->ats('delivery')); // الجمعة
        $this->assertNotContains('2026-12-05 10:00', $this->ats('delivery')); // السبت
        // الاستلام بلا مواعيد محددة له فيعود إلى النوافذ المتتالية
        $this->assertContains('2026-12-01 13:00', $this->ats('pickup'));

        // السعة: طلب واحد يملأ موعد الأربعاء
        $this->enable(['delivery' => ['on' => 1, 'timing' => 'scheduled', 'fee' => 0, 'min' => 0], 'schedule' => ['times_sent' => 1, 'mode' => 'fixed', 'times' => MenuOrdering::schedule($this->branch)['times'], 'ahead' => 7, 'unit' => 'day', 'hours' => 0]]);
        $this->order(['method' => 'delivery', 'name' => 'هند', 'phone' => '0551235555', 'when' => 'scheduled', 'at' => '2026-12-02 10:00', 'address' => 'حي النرجس'])->assertCreated();
        $this->assertNotContains('2026-12-02 10:00', $this->ats('delivery'));

        // بعد 20:00 الثلاثاء يُقفل الأربعاء أيضًا
        $this->travelTo(Carbon::create(2026, 12, 1, 20, 5, 0, config('app.display_timezone')));
        $this->assertSame('2026-12-03 10:00', $this->ats('delivery')[0]);
    }

    public function test_settings_page_validation_and_the_assistant_tool(): void
    {
        $this->actingAs($this->owner)->get(route('menu-settings.index'))->assertOk()
            ->assertSee('data-fixed-times', false)->assertSee('مواعيد محددة، ولكل موعد وقت إقفال')->assertSee('data-time-tpl', false);
        $this->put(route('menu-settings.update', $this->branch), ['ordering' => ['schedule' => ['mode' => 'fixed', 'times_sent' => 1, 'times' => [['time' => '25:00']]]]])
            ->assertSessionHasErrors('ordering.schedule.times.0.time');
        auth()->logout();
        // الطريقة الثابتة بلا مواعيد تعود إلى النوافذ، والقائمة الفارغة تمسح المواعيد
        $this->fixed([]);
        $this->assertSame(['slots', []], [MenuOrdering::schedule($this->branch)['mode'], MenuOrdering::schedule($this->branch)['times']]);
        $this->fixed([['time' => '18:00', 'cutoff' => '15:00']]);
        $this->actingAs($this->owner)->get(route('menu-settings.index', ['branch' => $this->branch->id]))->assertOk()->assertSee('value="18:00"', false)->assertSee('value="15:00"', false);
        // تعديل إعداد آخر دون إرسال المواعيد لا يمسحها
        auth()->logout();
        $this->enable(['delivery' => ['on' => 1, 'timing' => 'scheduled'], 'schedule' => ['ahead' => 3, 'unit' => 'day']]);
        $this->assertSame('18:00', MenuOrdering::schedule($this->branch)['times'][0]['time']);
        $this->assertSame('fixed', MenuOrdering::schedule($this->branch)['mode']);
    }
}
