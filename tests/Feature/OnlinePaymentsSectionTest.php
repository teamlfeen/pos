<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\LfeenPay;
use App\Services\PaymentAccount;
use App\Services\StorePayments;
use App\Support\Addons;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * «الإعدادات ← الدفع الإلكتروني» قسم مستقل (TAS-3233، طلب حسن 09/12): يعمل لمنشأة بلا إضافة المتجر الإلكتروني
 * بحساب دفع داخلي لا يظهر في قوائم المتاجر، ويصير متجرها الأول إن أنشأت متجرًا.
 */
class OnlinePaymentsSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        // منشأة بلا متجر إلكتروني ولا إضافته (مثل مطعم يبيع بنقطة البيع والمنيو فقط)
        OnlineStore::where('establishment_id', $this->est->id)->get()->each->delete();
        $this->est->update(['addons' => array_values(array_diff($this->est->addons ?? array_keys(Addons::ALL), ['online_store']))]);
        $this->actingAs($this->owner);
    }

    public function test_page_opens_without_the_online_store_addon_and_creates_a_hidden_payment_account(): void
    {
        $this->assertFalse(Addons::on($this->est->fresh(), 'online_store'));
        // صفحة طرق الدفع تفتح القسم مباشرة
        $this->get(route('accounts'))->assertOk()->assertSee('data-online-payments-link', false)->assertSee(route('online-payments.index'), false);
        $this->get(route('online-payments.index'))->assertOk()
            ->assertSee('الدفع الإلكتروني')->assertDontSee('data-cod-box', false)
            // قائمة واحدة، سطر لكل طريقة بزر تشغيله (TAS-3499، «ليه ثلاث»): لا بطاقات إضافات ولا جدول ثانٍ ولا قسم LFEEN Pay مكرر
            ->assertDontSee('data-pay-addons', false)->assertDontSee('الحساب لكل طريقة')->assertDontSee('data-lfeen-settings', false)
            ->assertSee('data-pay-row="card"', false)->assertSee('data-pay-row="tabby"', false)->assertSee('data-pay-row="tamara"', false)
            // البطاقات هي LFEEN Pay عند التاجر (طلب حسن 16/12): سطر واحد لا سطران
            ->assertDontSee('data-pay-row="lfeen"', false)->assertDontSee('data-pay-switch="lfeen"', false)->assertDontSee('مدى والبطاقات')
            ->assertSee('data-pay-switch="card"', false)->assertSee('<div class="flex flex-wrap items-center gap-2 font-semibold"><bdi dir="ltr" class="whitespace-nowrap">LFEEN Pay</bdi>', false)->assertSee('مدى، فيزا، ماستركارد، Apple Pay')
            ->assertDontSee('<h3 class="font-bold">الدفع الإلكتروني</h3>', false)->assertDontSee('وApple')->assertDontSee('وLFEEN');
        $acc = PaymentAccount::store($this->est);
        $this->assertNotNull($acc);
        $this->assertTrue($acc->payment_only);
        $this->assertFalse($acc->is_active);
        // فتح الصفحة مرة أخرى لا ينشئ حسابًا ثانيًا
        $this->get(route('online-payments.index'))->assertOk();
        $this->assertSame(1, OnlineStore::where('establishment_id', $this->est->id)->count());
    }

    public function test_payment_addons_and_settings_save_back_to_the_section(): void
    {
        $this->get(route('online-payments.index'));
        $this->from(route('online-payments.index'))->put(route('online-payments.addon', 'store_online_payment'), ['on' => 1])
            ->assertRedirect(route('online-payments.index'));
        $acc = PaymentAccount::store($this->est);
        $this->assertContains('store_online_payment', $acc->fresh()->addons);
        // إضافة غير إضافات الدفع لا تُفعَّل من هنا
        $this->put(route('online-payments.addon', 'store_shipping'), ['on' => 1])->assertNotFound();
        // حفظ إعداد البطاقات يمر بمسار صفحة دفع المتجر رغم غياب إضافة المتجر، ويعود إلى القسم
        $this->from(route('online-payments.index'))->put(route('online-stores.payments.update', [$acc, 'card']), ['on' => 1, 'mode' => 'platform'])
            ->assertRedirect(route('online-payments.index'));
        $this->get(route('online-stores.wallet'))->assertOk();
    }

    public function test_each_method_is_switched_on_and_off_from_its_own_row(): void
    {
        $this->get(route('online-payments.index'));
        $acc = PaymentAccount::store($this->est);
        $on = fn (string $m) => in_array(StorePayments::METHODS[$m][1], $acc->fresh()->addons ?? [], true) && (StorePayments::setting($acc->fresh(), $m)['on'] ?? true);

        // تشغيل تابي وحده: تُفعَّل إضافة التقسيط، وتبقى تمارا متوقفة
        $this->from(route('online-payments.index'))->put(route('online-payments.switch', 'tabby'), ['on' => 1])->assertRedirect(route('online-payments.index'))->assertSessionHas('status', 'شُغّلت «تابي».');
        $this->assertTrue($on('tabby'));
        $this->assertFalse($on('tamara'));
        $this->get(route('online-payments.index'))->assertOk()->assertSee('<button class="btn !py-1 text-sm btn-primary" data-pay-switch="tamara">تشغيل</button>', false);

        $this->put(route('online-payments.switch', 'tamara'), ['on' => 1]);
        $this->assertTrue($on('tamara'));
        // إيقاف أحدهما يبقي الآخر وإضافته، وإيقاف الأخير يوقف الإضافة
        $this->put(route('online-payments.switch', 'tabby'), ['on' => 0])->assertSessionHas('status', 'أُوقفت «تابي».');
        $this->assertFalse($on('tabby'));
        $this->assertContains('store_bnpl', $acc->fresh()->addons);
        $this->put(route('online-payments.switch', 'tamara'), ['on' => 0]);
        $this->assertNotContains('store_bnpl', $acc->fresh()->addons);

        // سطر LFEEN Pay يشغّل البطاقات وروابطها معًا ويوقفهما معًا
        $this->put(route('online-payments.switch', 'card'), ['on' => 1])->assertSessionHas('status', 'شُغّلت «LFEEN Pay».');
        $this->assertTrue($on('card'));
        $this->assertContains(LfeenPay::ADDON, $acc->fresh()->addons);
        $this->get(route('online-payments.index'))->assertOk()->assertSee('data-pay-switch="card">إيقاف', false)->assertSee('data-lp-setup', false);
        $this->put(route('online-payments.switch', 'card'), ['on' => 0]);
        $this->assertFalse($on('card'));
        $this->assertNotContains(LfeenPay::ADDON, $acc->fresh()->addons ?? []);
        // الاسم القديم للسطر يعمل مثله
        $this->put(route('online-payments.switch', 'lfeen'), ['on' => 1]);
        $this->assertTrue($on('card'));
        $this->assertContains(LfeenPay::ADDON, $acc->fresh()->addons);
        $this->put(route('online-payments.switch', 'cod'), ['on' => 1])->assertNotFound();
    }

    public function test_hidden_account_is_not_listed_and_becomes_the_first_real_store(): void
    {
        $this->get(route('online-payments.index'));
        $acc = PaymentAccount::store($this->est);
        $this->est->update(['addons' => [...($this->est->fresh()->addons ?? []), 'online_store']]);
        $this->get(route('online-stores.index'))->assertOk()->assertDontSee($acc->slug);
        $this->post(route('online-stores.store'), ['name' => 'متجري', 'slug' => 'my-shop-3233', 'branch_id' => 'new', 'location_id' => $acc->location_id, 'pickup' => 1, 'is_active' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, OnlineStore::where('establishment_id', $this->est->id)->count());
        $acc->refresh();
        $this->assertFalse($acc->payment_only);
        $this->assertSame('my-shop-3233', $acc->slug);
        $this->assertTrue($acc->branch->isCloud()); // المتجر فرع مستقل (TAS-3866)
    }

    public function test_store_menu_group_stays_hidden_without_the_addon(): void
    {
        $html = $this->get(route('online-payments.index'))->getContent();
        $this->assertStringContainsString(route('online-payments.index'), $html);
        $this->assertStringNotContainsString(route('online-stores.payouts'), $html);
    }

    public function test_the_hidden_payment_account_has_no_public_store_page_and_is_not_listed_as_a_store(): void
    {
        $this->get(route('online-payments.index'));
        $acc = PaymentAccount::store($this->est);
        // رابطه ليس متجرًا: لا صفحة عامة له على المسار ولا على نطاق المتاجر (طلب حسن 12/12)
        auth()->logout();
        $this->get(route('store.show', $acc->slug))->assertNotFound();
        $this->get(route('store.show', $acc->slug).'/products')->assertNotFound();
        // ولا يظهر في «المتاجر الإلكترونية» بسجل التاجر في لوحة المنصة
        $admin = PlatformAdmin::where('email', 'platform@lfeen.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $this->est))->assertOk()
            ->assertDontSee('data-record-store="', false)->assertDontSee($acc->slug);
        auth('platform')->logout();
        $this->get('https://store.lfeen.com/'.$acc->slug)->assertNotFound();
    }
}
