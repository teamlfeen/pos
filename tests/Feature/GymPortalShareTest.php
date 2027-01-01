<?php

namespace Tests\Feature;

use App\Models\User;
use App\Platform\DemoAccounts;
use App\Services\GymMemberships;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** معاينة رابط بوابة النادي (طلب حسن #19): عبارة النادي وغلافه، لا «اطلب واستلم من الفرع» */
class GymPortalShareTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_club_portal_link_preview_uses_the_club_text_and_cover(): void
    {
        $this->seed(DatabaseSeeder::class);
        $r = app(DemoAccounts::class)->create('gym', 'Secret123', ['as' => 'portal-share']);
        $est = User::where('email', $r['email'])->sole()->establishment;
        $slug = GymMemberships::portal($est)->slug;

        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()
            ->assertDontSee('واستلم من الفرع')->assertSee('og:description', false)->assertSee('واحجز حصصك ومدربك');

        GymMemberships::saveLook($est, ['subline' => 'أقوى نادٍ في الحي', 'cover' => 'gym/cover.jpg'] + GymMemberships::look($est));
        $this->followingRedirects()->get(route('store.membership', [$slug], false))->assertOk()
            ->assertSee('content="أقوى نادٍ في الحي"', false)->assertSee('cover.jpg')->assertSee('summary_large_image');
    }
}
