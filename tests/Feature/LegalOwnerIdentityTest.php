<?php

namespace Tests\Feature;

use App\Models\Establishment;
use App\Models\PlatformAdmin;
use App\Models\User;
use App\Services\LegalVerification;
use App\Services\Nafath;
use App\Support\Hijri;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** TAS-3052: بيانات المالك في توثيق العمل الحر (الميلاد وانتهاء الهوية والجنسية وصورة الهوية) */
class LegalOwnerIdentityTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '1000000008';

    private const IQAMA = '2345678904';

    private User $owner;

    private Establishment $est;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Notification::fake();
        Storage::fake('local');
        config(['nafath.mode' => 'off']);
        $this->owner = User::where('email', 'admin@sabeel.test')->firstOrFail();
        $this->est = $this->owner->establishment;
        $this->est->forceFill(['legal_status' => 'none', 'cr_number' => null])->save();
    }

    private function send(array $data = [], bool $image = true)
    {
        return $this->actingAs($this->owner->fresh())->from(route('structure'))->put(route('legal-request.update'), $data + [
            'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'id_number' => self::ID, 'id_name' => $this->owner->name, 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('fl.pdf', 60, 'application/pdf'),
            'birth_cal' => 'g', 'birth_g' => '1990-05-12', 'expiry_cal' => 'g', 'expiry_g' => now()->addYears(3)->format('Y-m-d'),
        ] + ($image ? ['id_image' => UploadedFile::fake()->image('id.jpg')] : []));
    }

    public function test_hijri_conversion(): void
    {
        $this->assertSame('2024-03-11', Hijri::toGregorian(1445, 9, 1)->format('Y-m-d'));
        $this->assertSame([1445, 9, 1], Hijri::fromGregorian(new \DateTime('2024-03-11')));
        $this->assertFalse(Hijri::valid(1445, 13, 1));
    }

    public function test_freelance_request_needs_owner_data_and_saves_it(): void
    {
        $this->send(['birth_g' => ''])->assertSessionHasErrors('birth_g');
        $this->send(['birth_g' => now()->subYears(10)->format('Y-m-d')])->assertSessionHasErrors('birth_g');
        $this->send(['expiry_g' => now()->subDay()->format('Y-m-d')])->assertSessionHasErrors('expiry_g');
        $this->send([], false)->assertSessionHasErrors('id_image');
        $this->send(['id_number' => self::IQAMA])->assertSessionHasErrors('nationality');

        $this->send()->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['1990-05-12', 'SA', 'pending'], [$est->legal_birth_date->format('Y-m-d'), $est->legal_nationality, $est->legal_status]);
        $this->assertNull($est->legal_birth_hijri);
        Storage::disk('local')->assertExists($est->legal_id_image_path);
        $this->assertSame([], LegalVerification::missing($est));

        // تظهر في «بيانات المالك» وتُفتح الصورة
        $this->actingAs($this->owner->fresh())->get(route('structure'))->assertSee('data-legal-owner', false)->assertSee('1990-05-12')->assertSee(__('سعودي'));
        $this->actingAs($this->owner->fresh())->get(route('legal-request.id-image'))->assertOk();
    }

    public function test_hijri_dates_iqama_nationality_and_changes_return_to_review(): void
    {
        $hy = Hijri::fromGregorian(now())[0];
        $this->send([
            'id_number' => self::IQAMA, 'nationality' => 'EG',
            'birth_cal' => 'h', 'birth_hy' => 1410, 'birth_hm' => 5, 'birth_hd' => 12,
            'expiry_cal' => 'h', 'expiry_hy' => $hy + 2, 'expiry_hm' => 1, 'expiry_hd' => 1,
        ])->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['1410-05-12', 'EG'], [$est->legal_birth_hijri, $est->legal_nationality]);
        $this->assertSame(Hijri::toGregorian(1410, 5, 12)->format('Y-m-d'), $est->legal_birth_date->format('Y-m-d'));
        $this->assertStringContainsString('1410', LegalVerification::date($est, 'birth'));

        // المنصة تراجع بيانات المالك ثم تعتمد، وتغيير لاحق في الجنسية يعيد الطلب إلى المراجعة
        $admin = PlatformAdmin::where('email', 'platform@sabeel.test')->firstOrFail();
        $this->actingAs($admin, 'platform')->get(route('admin.stores.show', $est))->assertOk()
            ->assertSee('data-admin-legal-owner', false)->assertSee('data-admin-legal-id-image', false)->assertSee(__('مصري'));
        $this->actingAs($admin, 'platform')->get(route('admin.stores.legal.id-image', $est))->assertOk();
        $this->actingAs($admin, 'platform')->post(route('admin.stores.legal', $est), ['action' => 'approve', 'legal_type' => 'freelance', 'freelance_number' => 'FL-891075461', 'badges' => ['freelance']])->assertSessionHasNoErrors();
        $this->assertSame('approved', $est->fresh()->legal_status);

        $this->send([
            'id_number' => self::IQAMA, 'nationality' => 'JO', 'document' => null,
            'birth_cal' => 'h', 'birth_hy' => 1410, 'birth_hm' => 5, 'birth_hd' => 12,
            'expiry_cal' => 'h', 'expiry_hy' => $hy + 2, 'expiry_hm' => 1, 'expiry_hd' => 1,
        ], false)->assertSessionHasNoErrors();
        $this->assertSame(['JO', 'pending'], [$this->est->fresh()->legal_nationality, $this->est->fresh()->legal_status]);
    }

    public function test_company_request_does_not_ask_owner_data(): void
    {
        $this->actingAs($this->owner)->from(route('structure'))->put(route('legal-request.update'), [
            'legal_type' => 'company', 'cr_number' => '1010123456', 'id_number' => self::ID, 'id_name' => $this->owner->name, 'id_role' => 'owner', 'confirm' => 1,
            'document' => UploadedFile::fake()->create('cr.pdf', 60, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $this->assertNull($this->est->fresh()->legal_birth_date);
    }

    public function test_nafath_person_claims_fill_owner_data(): void
    {
        $p = Nafath::person(['nin' => self::ID, 'dateOfBirthG' => '12-05-1990', 'dateOfBirthH' => '1410-10-17', 'idExpiryDateH' => '1450-01-01']);
        $this->assertSame('1990-05-12', $p['birth']);
        $this->assertSame('1410-10-17', $p['birth_hijri']);
        $this->assertSame(Hijri::toGregorian(1450, 1, 1)->format('Y-m-d'), $p['expiry']);
        $this->assertSame('SA', $p['nationality']);
        $this->assertSame('EG', Nafath::person(['iqamaNumber' => self::IQAMA, 'nationalityDesc' => 'مصري'])['nationality']);

        // بعد نفاذ: ما أعاده يغلب المكتوب، ولا تلزم صورة الهوية
        config(['nafath.mode' => 'mock']);
        $this->est->forceFill(['legal_nafath_id' => self::ID, 'legal_nafath_name' => $this->owner->name, 'legal_nafath_at' => now(), 'legal_nafath_data' => $p])->save();
        $this->send(['birth_g' => '', 'expiry_g' => ''], false)->assertSessionHasNoErrors();
        $est = $this->est->fresh();
        $this->assertSame(['1990-05-12', '1410-10-17', 'SA'], [$est->legal_birth_date->format('Y-m-d'), $est->legal_birth_hijri, $est->legal_nationality]);
        $this->assertNull($est->legal_id_image_path);
        $this->assertSame([], LegalVerification::missing($est));
    }
}
