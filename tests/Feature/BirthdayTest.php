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

    public function test_birthday_loyalty_gift_once_a_year_with_journal_entry(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'admin@sabeel.test')->first();
        $est = $owner->establishment;
        Party::where('establishment_id', $est->id)->update(['birth_date' => null]);
        $today = now(config('app.display_timezone'));
        $a = Party::create(['establishment_id' => $est->id, 'code' => 'BD-1', 'kind' => 'individual', 'name' => 'ريم الحربي', 'phone' => '0551234567', 'is_customer' => true, 'birth_date' => $today->copy()->subYears(30)->toDateString()]);
        $later = Party::create(['establishment_id' => $est->id, 'code' => 'BD-2', 'kind' => 'individual', 'name' => 'سامي', 'is_customer' => true, 'birth_date' => $today->copy()->addDays(2)->subYears(30)->toDateString()]);

        // الإعداد من صفحة الولاء
        $s = \App\Services\Loyalty::settings($est);
        $this->actingAs($owner)->put(route('loyalty.update'), array_merge($s, ['enabled' => 1, 'birthday_points' => 80]))->assertRedirect();
        $this->assertSame(80, \App\Services\Loyalty::settings($est->fresh())['birthday_points']);

        $this->artisan('loyalty:birthday')->assertSuccessful();
        $this->assertSame(80, $a->fresh()->loyalty_points);
        $this->assertSame(0, (int) $later->fresh()->loyalty_points);
        $tx = \App\Models\LoyaltyTransaction::where('party_id', $a->id)->where('type', 'birthday')->sole();
        $this->assertSame('4.00', $tx->value);
        $this->assertNotNull($tx->expires_on);

        // مرة وحدة في السنة
        $this->assertSame(0, app(\App\Services\Loyalty::class)->birthdayGifts());
        $this->assertSame(80, $a->fresh()->loyalty_points);

        // القيد: مصروف الولاء ↔ التزام النقاط
        $entry = \App\Models\JournalEntry::where('source_type', $tx->getMorphClass())->where('source_id', $tx->id)->with('lines.account')->sole();
        $this->assertEqualsWithDelta(4.0, (float) $entry->lines->sum('debit'), 0.001);

        $this->get(route('customers', ['tab' => 'birthdays']))->assertOk()->assertSee('🎁 +80 نقطة');
        $this->put(route('customers.birthday-message'), ['birthday_message' => 'هديتك {points} نقطة يا {name}'])->assertRedirect();
        $this->assertSame('هديتك 80 نقطة يا ريم', Birthdays::message($est->fresh(), $a));

        // الولاء موقوف أو الهدية صفر = ما فيه نقاط
        $a->update(['birth_date' => null]);
        $later->update(['birth_date' => $today->copy()->subYears(30)->toDateString()]);
        $this->put(route('loyalty.update'), array_merge($s, ['enabled' => 1, 'birthday_points' => 0]))->assertRedirect();
        $this->assertSame(0, app(\App\Services\Loyalty::class)->birthdayGifts());
    }
}
