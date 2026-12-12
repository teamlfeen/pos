<?php

namespace Tests\Feature;

use App\Support\MapLink;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** لصق رابط Google Maps في بحث الخريطة (BUG-3296): الكامل يُقرأ مباشرة، والمختصر تُتبع تحويلاته داخل نطاقات Google فقط */
class MapLinkTest extends TestCase
{
    public function test_full_links_give_the_place_coordinates(): void
    {
        $this->getJson(route('maps.link', ['u' => 'https://www.google.com/maps/place/Cookie+Me/@24.77,46.73,17z/data=!3m1!4b1!4m6!3m5!1s0x0:0x1!8m2!3d24.7743!4d46.7386']))
            ->assertOk()->assertExactJson(['lat' => 24.7743, 'lng' => 46.7386]);
        $this->assertSame('كوكي مي', MapLink::placeName('https://www.google.com/maps/place/%D9%83%D9%88%D9%83%D9%8A+%D9%85%D9%8A/data=!4m2'));
        $this->getJson(route('maps.link', ['u' => 'https://www.google.com/maps/place/%D9%83%D9%88%D9%83%D9%8A+%D9%85%D9%8A/data=!4m2']))->assertOk()->assertExactJson(['name' => 'كوكي مي']);
    }

    public function test_short_link_follows_google_redirects_only(): void
    {
        Http::fake([
            'maps.app.goo.gl/abc' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/X/@24.8,46.6,17z/data=!3d24.81!4d46.61']),
            'maps.app.goo.gl/evil' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest']),
        ]);
        $this->getJson(route('maps.link', ['u' => 'https://maps.app.goo.gl/abc']))->assertOk()->assertExactJson(['lat' => 24.81, 'lng' => 46.61]);
        $this->getJson(route('maps.link', ['u' => 'https://maps.app.goo.gl/evil']))->assertStatus(422);
        $this->getJson(route('maps.link', ['u' => 'http://127.0.0.1/maps']))->assertStatus(422);
        Http::assertSentCount(2); // العنوان الداخلي لم يُطلب
    }
}
