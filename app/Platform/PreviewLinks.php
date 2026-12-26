<?php

namespace App\Platform;

use App\Models\Branch;
use App\Models\Establishment;
use App\Models\Marketer;
use App\Models\PlatformAdmin;
use App\Models\PreviewLink;
use App\Models\User;
use App\Support\ActivityCatalog;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * روابط المعاينة (TAS-3176): لكل رابط حساب معاينة مستقل من قالب DemoAccounts للنشاط المختار، بالمتجر أو المنيو أو المنيو بالطلب،
 * بلا بيانات غير حقيقية (أرقام التواصل 0000000000، ولا رقم ضريبي ولا سجل)، ويُدخل إليه مباشرة حتى انتهاء المدة أو الإيقاف.
 */
class PreviewLinks
{
    /** قوالب لا تصلح لغير نشاطها (المعرض بأسطوله ومعاينته) */
    private const OWN_KIND_ONLY = ['cars'];

    public function __construct(private readonly DemoAccounts $demo) {}

    /**
     * الأنشطة التي لها بيانات معاينة: قالب النشاط نفسه، وإلا أول قالب من قطاعه.
     *
     * @return array<string, string> [kind => profile]
     */
    public static function profiles(): array
    {
        $byKind = $bySector = [];
        foreach (DemoAccounts::profiles() as $key => $p) {
            // also: أنشطة أخرى تُعرض ببيانات هذا القالب (الصيدلية للمستلزمات الطبية، والمجمع للعيادة والمستشفى)
            foreach ([$p['kind'], ...($p['also'] ?? [])] as $kind) {
                $byKind[$kind] ??= $key;
            }
            if (! in_array($key, self::OWN_KIND_ONLY, true)) {
                $bySector[ActivityCatalog::sectorOf($p['kind'])] ??= $key;
            }
        }
        $out = [];
        foreach (ActivityCatalog::SECTORS as $sector => $s) {
            foreach (array_keys($s['kinds']) as $kind) {
                if ($profile = $byKind[$kind] ?? $bySector[$sector] ?? null) {
                    $out[$kind] = $profile;
                }
            }
        }

        return $out;
    }

    /**
     * ما يصلح لكل نشاط حسب أصوله (TAS-3803): المطعم والمقهى بالمنيو الإلكتروني (والطلب منه محليًا واستلامًا) لا بمتجر بسلة،
     * والنادي ببوابته المستقلة على fit تُنشأ معه (لا متجر ولا منيو)، والتجزئة والخدمات بالمتجر والمنيو.
     *
     * @return list<string>
     */
    public static function allowed(string $kind): array
    {
        return match (true) {
            in_array($kind, DemoAccounts::GYM_KINDS, true) => [],
            ActivityCatalog::modeOf($kind) === 'restaurant' => ['menu', 'menu_order'],
            default => array_keys(PreviewLink::ATTACHMENTS),
        };
    }

    /** الافتراضي لكل نشاط: المنيو بالطلب للمطعم، والمتجر للتجزئة، ولا شيء للنادي (بوابته معه) */
    public static function defaults(string $kind): array
    {
        $allowed = self::allowed($kind);

        return $allowed === [] ? [] : (in_array('store', $allowed, true) ? ['store'] : ['menu_order']);
    }

    /** المرفقات كما تُنشأ: ما يصلح للنشاط فقط (وإلا الافتراضي)، وطلب منيو التجزئة يصل إلى متجر الفرع فيُرفق المتجر معه */
    public static function attachments(string $kind, array $attach): array
    {
        $attach = array_values(array_intersect($attach, self::allowed($kind))) ?: self::defaults($kind);
        if (in_array('menu_order', $attach, true) && ActivityCatalog::modeOf($kind) !== 'restaurant') {
            $attach[] = 'store';
        }

        return array_values(array_intersect(array_keys(PreviewLink::ATTACHMENTS), $attach));
    }

    /** المنشئ مشرف المنصة أو المسوّق (TAS-3182)، والحساب حساب تجربة (is_demo) من DemoAccounts */
    public function create(string $kind, array $attach, CarbonInterface $expires, ?PlatformAdmin $admin = null, ?string $note = null, ?Marketer $marketer = null): PreviewLink
    {
        $profile = self::profiles()[$kind] ?? throw new \InvalidArgumentException("No preview data for [{$kind}]");
        $attach = self::attachments($kind, $attach);
        $r = $this->demo->create($profile, Str::password(32), ['as' => 'p'.Str::lower(Str::random(12)), 'kind' => $kind, 'store' => in_array('store', $attach, true)]);
        $owner = User::where('email', $r['email'])->where('role', 'owner')->firstOrFail();
        $est = $owner->establishment;
        $this->menu($est, $attach);
        // لا تظهر خطوات «ابدأ هنا» لزائر المعاينة
        $s = $est->settings ?? [];
        $s['onboarding'] = array_replace((array) ($s['onboarding'] ?? []), ['hidden' => true]);
        $est->update(['settings' => $s]);
        $this->demo->hideUnreal($est->refresh());

        return PreviewLink::create(['kind' => $kind, 'profile' => $profile, 'attachments' => $attach, 'secret' => Str::random(40), 'user_id' => $owner->id,
            'establishment_id' => $est->id, 'note' => $note, 'expires_at' => $expires, 'created_by' => $admin?->id, 'marketer_id' => $marketer?->id]);
    }

    /** المنيو: المطعم له منيو دائمًا، والتجزئة بإضافة digital_menu. والطلب: محلي واستلام للمطعم، واستلام للتجزئة */
    private function menu(Establishment $est, array $attach): void
    {
        $menu = array_intersect(['menu', 'menu_order'], $attach);
        if (! $menu) {
            return;
        }
        if (ActivityCatalog::modeOf($est->business_kind) !== 'restaurant' && $est->addons !== null) {
            $est->update(['addons' => array_values(array_unique([...$est->addons, 'digital_menu']))]);
        }
        if (in_array('menu_order', $attach, true)) {
            $on = ActivityCatalog::modeOf($est->business_kind) === 'restaurant' ? ['dine_in', 'pickup'] : ['pickup'];
            Branch::where('establishment_id', $est->id)->get()->each(fn (Branch $b) => $b->update(['menu_ordering' => array_fill_keys($on, ['on' => true])]));
        }
    }

    /** «ابدأ اشتراكك» من داخل المعاينة: رابط المسوّق (فيُنسب إليه المشترك) أو صفحة التسجيل، بفئة نشاط المعاينة */
    public static function signupUrl(PreviewLink $link): string
    {
        $type = ActivityCatalog::modeOf($link->kind) === 'restaurant' ? 'restaurant' : 'retail';
        $m = $link->marketer;

        return $m && $m->is_active && $m->approved() ? route('marketer.ref', ['code' => $m->code, 'type' => $type]) : route('signup', ['type' => $type]);
    }

    /** روابط ما أُرفق بالحساب: المتجر ومنيو أول فرع، وبوابة النادي */
    public static function links(PreviewLink $link): array
    {
        $out = [];
        if (in_array($link->kind, DemoAccounts::GYM_KINDS, true) && ($est = $link->establishment) && \App\Services\GymMemberships::portal($est)) {
            $out['portal'] = \App\Services\GymMemberships::portalUrl($est);
        }
        if (in_array('store', $link->attachments, true) && ($slug = \App\Models\OnlineStore::where('establishment_id', $link->establishment_id)->value('slug'))) {
            $out['store'] = \App\Support\StoreDomain::route('store.show', $slug);
        }
        if (array_intersect(['menu', 'menu_order'], $link->attachments) && ($branch = Branch::where('establishment_id', $link->establishment_id)->orderBy('id')->first())) {
            $out['menu'] = $branch->menuUrl();
        }

        return $out;
    }
}
