<?php

namespace Tests\Feature;

use App\Http\Controllers\PosController;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use App\Services\Aging;
use App\Support\Currency;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** TAS-3280: رسائل العميل (واتساب وSMS) تذكر عملة المتجر لا «ر.س» ثابتة */
class CurrencyMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    public function test_message_currency_text(): void
    {
        $this->assertSame('ر.س', Currency::text('SAR'));
        $this->assertSame('ر.س', Currency::text(null));
        $this->assertSame('AED', Currency::text('aed'));
        app()->setLocale('en');
        $this->assertSame('SAR', Currency::text('SAR'));
    }

    public function test_customer_messages_follow_store_currency(): void
    {
        $party = Party::create(['establishment_id' => $this->owner->establishment_id, 'kind' => 'individual', 'code' => 'C-CUR', 'name' => 'عميل العملة',
            'phone' => '0551112299', 'is_customer' => true]);
        $aging = ['side' => 'customers', 'overdue' => 120, 'total' => 150, 'docs' => [['number' => 'INV-1', 'open' => 120, 'due' => '2026-12-01', 'days' => 21]]];
        $invoice = (new Invoice(['number' => 'INV-MAIN-000001', 'total' => 57.5]))->setRelation('establishment', $this->owner->establishment)
            ->setRelation('branch', null)->setRelation('party', $party);

        $this->assertStringContainsString(rawurlencode('120.00 ر.س'), Aging::reminderUrl($party, $aging, 'المتجر'));
        $this->assertStringContainsString('ر.س.', PosController::shareText($invoice));

        $this->owner->establishment->update(['currency' => 'AED']);
        $party = $party->fresh();
        $invoice->setRelation('establishment', $this->owner->establishment->fresh());

        $url = Aging::reminderUrl($party, $aging, 'المتجر');
        $this->assertStringContainsString(rawurlencode('120.00 AED'), $url);
        $this->assertStringNotContainsString(rawurlencode('ر.س'), $url);
        $this->assertStringContainsString('AED.', PosController::shareText($invoice));
        $this->assertStringNotContainsString('ر.س', PosController::shareText($invoice));
    }
}
