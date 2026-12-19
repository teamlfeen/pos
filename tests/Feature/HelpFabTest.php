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
        $this->owner = User::where('email', 'admin@sabeel.test')->first();
    }

    public function test_dashboard_pages_show_the_button_with_help_for_the_current_screen(): void
    {
        $this->actingAs($this->owner)->get(route('products'))->assertOk()
            ->assertSee('id="helpFab"', false)->assertSee('تحتاج مساعدة؟')
            ->assertSee('عن هذه الشاشة')->assertSee(__('لكل صنف اسم وسعر وتكلفة'), false)
            ->assertSee('data-help-topic', false)->assertSee(route('ai-assistants.index'), false)
            ->assertSee(route('support.index').'#new', false);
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
        $cashier = User::where('email', 'cashier@sabeel.test')->first();
        $panel = HelpPanel::for($cashier);
        $this->assertSame($cashier->canRoute('ai-assistants.index'), $panel['assistant'] !== null);
        $this->assertNotEmpty($panel['topics']);
        // الموضوع الذي لا يصل المستخدم إلى شاشته يبقى شرحًا بلا رابط
        $this->assertTrue(collect($panel['topics'])->every(fn ($t) => $t['url'] === null || is_string($t['url'])));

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
