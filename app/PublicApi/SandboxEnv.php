<?php

namespace App\PublicApi;

use App\Models\ApiKey;
use App\Models\Establishment;
use App\Models\Plan;
use App\Models\User;
use App\Platform\DemoAccounts;
use App\Platform\DemoStores;
use App\Platform\StoreProvisioner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * بيئة التجربة (TAS-3371، المرحلة 6): منشأة تجريبية مرتبطة بالمنشأة (sandbox_of_id) من قوالب حسابات المعاينة،
 * بأصناف ورصيد وعملاء ومبيعات ووردية مفتوحة، أو شركة شحن بأنواعها وقوائم أسعارها. وهي is_demo، فلا رسالة ولا بريد ولا دفع حقيقي،
 * ومفاتيح lf_test_ تعمل عليها وحدها. إعادة الضبط تحذفها بكل بياناتها ومفاتيحها وتنشئ غيرها.
 */
class SandboxEnv
{
    /** نوع البيئة => [التسمية، قالب حسابات المعاينة أو null لشركة الشحن] */
    public const KINDS = [
        'retail' => ['متجر تجزئة', 'supermarket'],
        'restaurant' => ['مطعم', 'restaurant'],
        'courier' => ['شركة شحن', null],
    ];

    public function __construct(private readonly DemoAccounts $demo) {}

    public static function of(Establishment|int $est): ?Establishment
    {
        $id = $est instanceof Establishment ? $est->id : $est;

        return Establishment::query()->where('sandbox_of_id', $id)->where('is_demo', true)->latest('id')->first();
    }

    /** المنشأة ومنشأة تجربتها (المفاتيح والسجل يجمعان الاثنتين) */
    public static function ids(Establishment|int $est): array
    {
        $id = $est instanceof Establishment ? $est->id : $est;

        return array_values(array_filter([$id, self::of($id)?->id]));
    }

    public function create(Establishment $est, string $kind): Establishment
    {
        if (! isset(self::KINDS[$kind])) {
            throw ValidationException::withMessages(['kind' => __('اختر نوع بيئة التجربة.')]);
        }
        if ($est->is_demo || $est->sandbox_of_id) {
            throw ValidationException::withMessages(['kind' => __('بيئة التجربة لا تُنشأ من منشأة تجريبية.')]);
        }
        $old = self::of($est);
        $as = 'sbx'.Str::lower(Str::random(12));
        if ($profile = self::KINDS[$kind][1]) {
            $r = $this->demo->create($profile, Str::password(32), ['as' => $as, 'store' => true]);
            $sandbox = User::where('email', $r['email'])->where('role', 'owner')->firstOrFail()->establishment;
        } else {
            $plan = Plan::where('is_active', true)->orderByDesc('price_monthly')->first() ?? Plan::orderBy('sort')->firstOrFail();
            $owner = app(StoreProvisioner::class)->create(['store_name' => 'شركة الشحن التجريبية', 'owner_name' => 'مطوّر', 'email' => DemoAccounts::email($as),
                'password' => Str::password(32), 'phone' => DemoAccounts::NO_PHONE, 'business_mode' => 'courier', 'business_kind' => 'courier'], $plan, 'yearly', 365);
            $sandbox = $owner->establishment;
            DemoStores::make($sandbox, null, false);
        }
        $s = $sandbox->settings ?? [];
        $s['onboarding'] = array_replace((array) ($s['onboarding'] ?? []), ['hidden' => true]);
        $sandbox->forceFill(['sandbox_of_id' => $est->id, 'settings' => $s])->save();
        $this->demo->hideUnreal($sandbox->refresh());
        if ($old) {
            $this->destroy($old);
        }

        return $sandbox;
    }

    /** حذف بيئة التجربة بكل بياناتها، ومفاتيحها تتوقف معها */
    public function destroy(Establishment $sandbox): void
    {
        throw_unless($sandbox->is_demo && $sandbox->sandbox_of_id, \InvalidArgumentException::class, 'Not a sandbox.');
        DB::transaction(fn () => ApiKey::query()->where('establishment_id', $sandbox->id)->update(['revoked_at' => now()]));
        DemoStores::destroy($sandbox);
    }

    /** ملخص البيانات الجاهزة للتجربة */
    public static function summary(Establishment $sandbox): array
    {
        $count = fn (string $table, array $where = []) => DB::table($table)->where('establishment_id', $sandbox->id)->where($where)->count();

        return ['products' => $count('products'), 'customers' => $count('parties', ['is_customer' => true]), 'invoices' => $count('invoices'),
            'shipment_types' => $count('shipment_types'), 'dining_tables' => $count('dining_tables')];
    }
}
