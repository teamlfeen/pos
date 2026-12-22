<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\User;
use App\Support\HelpPanel;
use App\Support\UserPrefs;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** زر «تحتاج مساعدة؟» العائم (TAS-3634) */
class HelpFabTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->owner = User::where('email', 'admin@lfeen.test')->first();
    }

    public function test_dashboard_pages_show_the_button_and_the_panel_loads_help_for_that_screen(): void
    {
        // الصفحة ترسم الزر ورابط محتوى اللوحة فقط، والمحتوى يُطلب عند الفتح
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('id="helpFab"', false)->assertSee('تحتاج مساعدة؟')
            ->assertSee('help?screen=products', false)->assertDontSee('data-help-topic data-search', false)->assertDontSee('عن هذه الشاشة')
            // يرتفع فوق أزرار شريط الحفظ الثابت ولا يغطيها (TAS-3771)
            ->assertSee("main [class*=\"sticky\"][class*=\"bottom-\"], [data-fab-avoid]", false)->assertSee("classList.toggle('is-lifted'", false);

        $this->get(route('me.help', ['screen' => 'products.edit']))->assertOk()->assertHeader('Cache-Control')
            ->assertSee('عن هذه الشاشة')->assertSee(__('لكل صنف اسم وسعر وتكلفة'), false)
            ->assertSee('data-help-topic', false)->assertSee(route('ai-assistants.index'), false)
            ->assertSee(route('support.index').'#new', false)->assertDontSee('<html', false);
        $this->get(route('me.help'))->assertOk()->assertDontSee('عن هذه الشاشة')->assertSee('data-help-topic', false);
    }

    public function test_topics_follow_the_users_menu(): void
    {
        $topics = fn (User $u) => collect(HelpPanel::for($u)['topics'])->keyBy('key');
        $this->assertSame(route('hr.index'), $topics($this->owner)['hr']['url']);

        // إضافة موقوفة: شرح شاشتها لا يظهر، كما تختفي من القائمة
        $this->actingAs($this->owner)->put(route('addons.update', 'hr'), ['on' => 0])->assertRedirect();
        $this->assertArrayNotHasKey('hr', $topics($this->owner->fresh())->all());
        $this->get(route('me.help'))->assertOk()->assertDontSee(route('hr.index'), false);

        // الموظف بلا الإعدادات ولا المحاسبة لا يرى شرحها، ويرى ما يصل إليه
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $this->actingAs($cashier)->get(route('me.help'))->assertOk()->assertDontSee(route('accounting.home'), false);
        $this->assertTrue($topics($cashier)->every(fn ($t) => $t['url'] === null || $cashier->canRoute(\Illuminate\Support\Facades\Route::getRoutes()->match(request()->create($t['url']))->getName())));
    }

    public function test_the_badge_counts_what_waits_and_is_cached_briefly(): void
    {
        Conversation::create(['establishment_id' => $this->owner->establishment_id, 'channel' => 'support', 'subject' => 'الطابعة لا تطبع', 'category' => 'technical', 'priority' => 'normal',
            'status' => 'open', 'merchant_unread' => 3, 'created_by_user_id' => $this->owner->id]);
        $this->assertGreaterThanOrEqual(3, HelpPanel::badge($this->owner));
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('min-w-5', false);
    }

    public function test_the_point_of_sale_has_no_button(): void
    {
        $this->actingAs($this->owner)->get(route('pos'))->assertOk()->assertDontSee('id="helpFab"', false);
    }

    public function test_the_user_can_hide_it_and_show_it_again(): void
    {
        $this->actingAs($this->owner)->postJson(route('me.preferences'), ['help_fab' => false])->assertNoContent();
        $this->assertFalse(UserPrefs::value($this->owner->fresh(), 'help_fab'));
        $this->actingAs($this->owner->fresh())->get(route('products'))->assertOk()->assertDontSee('id="helpFab"', false);
        $this->get(route('preferences'))->assertOk()->assertSee('زر «تحتاج مساعدة؟» العائم');

        $this->actingAs($this->owner)->postJson(route('me.preferences'), ['help_fab' => true])->assertNoContent();
        $this->actingAs($this->owner->fresh())->get(route('products'))->assertSee('id="helpFab"', false);
    }

    public function test_sections_follow_the_users_permissions_and_count_what_waits(): void
    {
        $cashier = User::where('email', 'cashier@lfeen.test')->first();
        $panel = HelpPanel::for($cashier);
        $this->assertSame($cashier->canRoute('ai-assistants.index'), $panel['assistant'] !== null);
        $this->assertNotEmpty($panel['topics']);

        Conversation::create(['establishment_id' => $this->owner->establishment_id, 'channel' => 'support', 'subject' => 'الطابعة لا تطبع', 'category' => 'technical', 'priority' => 'normal',
            'status' => 'open', 'merchant_unread' => 2, 'created_by_user_id' => $this->owner->id]);
        $panel = HelpPanel::for($this->owner);
        $this->assertSame('الطابعة لا تطبع', $panel['support']['open'][0]['subject']);
        $this->assertGreaterThanOrEqual(2, $panel['badge']);
    }

    public function test_current_topic_matches_the_screen_and_its_sub_pages(): void
    {
        $this->assertSame('products', HelpPanel::currentTopic('products'));
        $this->assertSame('products', HelpPanel::currentTopic('products.edit'));
        $this->assertSame('invoices', HelpPanel::currentTopic('invoices.show'));
        $this->assertNull(HelpPanel::currentTopic('no-such-screen'));
        $this->assertNull(HelpPanel::currentTopic(null));
    }

    public function test_english_interface(): void
    {
        $this->owner->forceFill(['ui_prefs' => ['locale' => 'en']])->save();
        $this->actingAs($this->owner)->get(route('products'))->assertOk()->assertSee('Need help?')->assertSee('Help center')->assertDontSee('تحتاج مساعدة؟');
    }
}
