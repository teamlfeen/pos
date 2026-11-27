<?php

namespace Tests\Feature;

use App\Models\Party;
use App\Models\User;
use App\Services\Birthdays;
use App\Support\Alerts;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BirthdayTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_birthdays_greeting_link_alert_and_message_template(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $estId = $owner->establishment_id;
        Party::where('establishment_id', $estId)->update(['birth_date' => null]);
        $today = now(config('app.display_timezone'));
        $a = Party::create(['establishment_id' => $estId, 'code' => 'BD-1', 'kind' => 'individual', 'name' => 'ريم الحربي', 'phone' => '0551234567', 'is_customer' => true, 'birth_date' => $today->copy()->subYears(30)->toDateString()]);
        $b = Party::create(['establishment_id' => $estId, 'code' => 'BD-2', 'kind' => 'individual', 'name' => 'سامي', 'phone' => '0559876543', 'is_customer' => true, 'birth_date' => $today->copy()->addDays(5)->subYears(40)->toDateString()]);
        Party::create(['establishment_id' => $estId, 'code' => 'BD-3', 'kind' => 'individual', 'name' => 'بعيد', 'is_customer' => true, 'birth_date' => $today->copy()->addDays(60)->subYears(20)->toDateString()]);

        $up = Birthdays::upcoming($estId, 7);
        $this->assertSame([$a->id, $b->id], $up->map(fn ($r) => $r['party']->id)->all());
        $this->assertSame([0, 30], [$up[0]['days'], $up[0]['age']]);
        $this->assertStringContainsString(rawurlencode('يا ريم'), Birthdays::whatsappUrl($owner->establishment, $a));
        $this->assertStringStartsWith('https://wa.me/966551234567', Birthdays::whatsappUrl($owner->establishment, $a));

        $this->assertContains('birthdays', array_column(Alerts::for($owner), 'key'));
        $this->actingAs($owner)->get(route('customers', ['tab' => 'birthdays']))->assertOk()->assertSee('ريم الحربي')->assertSee('سامي')->assertDontSee('BD-3')->assertSee('تهنئة واتساب');

        $this->post(route('parties.birthday-greeted', $a))->assertNoContent();
        $this->assertTrue(Birthdays::upcoming($estId, 0)->first()['greeted']);
        $this->assertNotContains('birthdays', array_column(Alerts::for($owner), 'key'));

        $this->put(route('customers.birthday-message'), ['birthday_message' => 'مبروك {name} من {store}'])->assertRedirect();
        $this->assertSame('مبروك ريم من '.$owner->establishment->name, Birthdays::message($owner->establishment->fresh(), $a));
        $this->actingAs(User::where('email', 'cashier@sabeel.test')->first())->put(route('customers.birthday-message'), ['birthday_message' => 'x'])->assertForbidden();
    }
}
