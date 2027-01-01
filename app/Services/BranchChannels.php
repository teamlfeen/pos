<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Establishment;
use App\Models\OnlineStore;
use App\Models\PlatformSetting;
use App\Platform\PosControls;
use App\Support\Addons;
use Illuminate\Validation\ValidationException;

/**
 * قنوات الفرع (طلبات حسن 23/12، TAS-3866): كيف يبيع الفرع. محل فعلي يزوره العملاء، ومتجر إلكتروني، ومنيو إلكتروني.
 * يجمع الفرع قناة أو اثنتين أو الثلاث، والمنصة تقصره على قناة واحدة لكل فرع (فتصير كل قناة إضافية فرعًا مستقلًا):
 * إعداد عام في «إعدادات المتاجر»، ويُثبَّت لمنشأة بعينها من ضوابطها (PosControls: branch_channels).
 * branches.channels = ['shop', 'store', 'menu'] بترتيب ثابت. «المحل» يطابق نوع المقر: بلا محل = site_type cloud.
 * وكل فرع يُحسب في الاشتراك بسعر الفرع أيًّا كانت قنواته.
 */
class BranchChannels
{
    public const CHANNELS = ['shop' => 'محل فعلي', 'store' => 'متجر إلكتروني', 'menu' => 'منيو إلكتروني'];

    public const HINTS = [
        'shop' => 'مقر يزوره العملاء ويبيع من نقطة البيع.',
        'store' => 'يبيع عبر متجر إلكتروني بالشحن أو التوصيل أو الاستلام.',
        'menu' => 'منيو برابط ورمز QR يطلب منه الزبون، ويناسب الأسر المنتجة والبيع من البيت.',
    ];

    public const MODES = ['multi' => 'الفرع يجمع أكثر من قناة', 'single' => 'قناة واحدة لكل فرع'];

    public const SETTING = 'branch_channels';

    /** إعداد المنصة العام: multi (الافتراضي) أو single */
    public static function platformMode(): string
    {
        $m = PlatformSetting::get(self::SETTING)['mode'] ?? 'multi';

        return isset(self::MODES[$m]) ? $m : 'multi';
    }

    public static function savePlatformMode(string $mode): void
    {
        PlatformSetting::put(self::SETTING, ['mode' => isset(self::MODES[$mode]) ? $mode : 'multi']);
    }

    /** الوضع المطبَّق على المنشأة: ما تثبّته المنصة لها، وإلا الإعداد العام */
    public static function mode(?Establishment $est): string
    {
        return (string) PosControls::value($est, 'branch_channels', self::platformMode());
    }

    public static function single(?Establishment $est): bool
    {
        return self::mode($est) === 'single';
    }

    /** يرتب القنوات ويحذف غير المعروف والمكرر */
    public static function clean(array $channels): array
    {
        return array_values(array_intersect(array_keys(self::CHANNELS), array_map('strval', $channels)));
    }

    /**
     * قنوات الفرع الجديد من نوع مقره: المحل بمنيوه، والفرع بلا مقر متجر إلكتروني، والمستودع والمصنع والمكتب بلا منيو
     * (وقناة واحدة إن قصرتها المنصة). والمنيو لا يظهر حتى يعمل لنشاط الفرع وإضافاته (effective)، فيعود وحده عند تفعيلها.
     */
    public static function initial(Branch $branch): array
    {
        $channels = $branch->isCloud() ? ['store'] : (in_array($branch->site_type, self::BACK_SITES, true) ? ['shop'] : ['shop', 'menu']);

        return $branch->establishment_id && self::single(Establishment::find($branch->establishment_id)) ? [$channels[0]] : $channels;
    }

    /** يوائم القنوات مع نوع المقر: الفرع بلا مقر لا يكون «محلًا»، والفرع ذو المقر «محل» دائمًا */
    public static function sync(Branch $branch): void
    {
        $channels = self::clean((array) ($branch->channels ?? self::initial($branch)));
        $channels = $branch->isCloud() ? array_values(array_diff($channels, ['shop'])) : self::clean(['shop', ...$channels]);
        $branch->channels = $channels ?: ['store'];
    }

    /**
     * يتحقق من القنوات التي اختارها التاجر قبل الحفظ (الخادم هو الحكم، لا النافذة):
     * قناة واحدة على الأقل، وقناة واحدة فقط إن قصرتها المنصة (ما لم تبقَ قنوات الفرع القائم كما هي)،
     * ولا تُزال قناة المتجر عن فرع عليه متجر.
     */
    public static function assertValid(Establishment $est, array $channels, ?Branch $branch = null): void
    {
        $channels = self::clean($channels);
        if (! $channels) {
            throw ValidationException::withMessages(['channels' => __('اختر قناة بيع واحدة على الأقل للفرع.')]);
        }
        $same = $branch && self::clean((array) $branch->channels) === $channels;
        if (count($channels) > 1 && ! $same && self::single($est)) {
            throw ValidationException::withMessages(['channels' => __('المنصة تسمح بقناة بيع واحدة لكل فرع: اختر قناة واحدة، وأضف للقناة الأخرى فرعًا مستقلًا.')]);
        }
        if ($branch && ! in_array('store', $channels, true) && OnlineStore::query()->shops()->where('branch_id', $branch->id)->exists()) {
            throw ValidationException::withMessages(['channels' => __('على هذا الفرع متجر إلكتروني: انقل المتجر إلى فرع آخر أولًا، ثم أزل قناة المتجر.')]);
        }
    }

    /** نوع المقر بعد اختيار القنوات: بلا محل = cloud، والمحل على نوع مقره (أو «محل» إن كان بلا مقر) */
    public static function siteType(array $channels, ?string $siteType): string
    {
        if (! in_array('shop', $channels, true)) {
            return 'cloud';
        }

        return $siteType && $siteType !== 'cloud' ? $siteType : 'store';
    }

    /** @var \WeakMap<Establishment, list<string>>|null قنوات المنشأة لكل نسخة محمّلة، فلا تتكرر الاستعلامات في الصفحة الواحدة */
    private static ?\WeakMap $memo = null;

    /**
     * قنوات المنشأة (TAS-3920): اتحاد القنوات التي تعمل فعلًا في فروعها الفعّالة (TAS-3969) بالترتيب الثابت. المصدر الواحد لما تبيع به المنشأة،
     * فتتبعه القائمة ولوحة التحكم والإعدادات بدل التخمين من الإضافات.
     *
     * @return list<string>
     */
    public static function forEstablishment(Establishment $est): array
    {
        self::$memo ??= new \WeakMap;

        return self::$memo[$est] ??= self::clean(Branch::query()->with('activity')->where('establishment_id', $est->id)->where('is_active', true)->get()
            ->each(fn (Branch $b) => $b->setRelation('establishment', $est))->flatMap(fn (Branch $b) => self::effective($b))->all());
    }

    /** يمسح الذاكرة بعد تغيير قنوات فرع أو حالته */
    public static function forget(?Establishment $est = null): void
    {
        PosControls::$posMemo = null;
        if ($est && self::$memo) {
            unset(self::$memo[$est]);
        } else {
            self::$memo = null;
        }
    }

    /** مقار لا يزورها العملاء للشراء: نوع مقرها يظهر بدل «محل فعلي» (طلب حسن 27/12، TAS-3969) */
    public const BACK_SITES = ['warehouse', 'factory', 'office'];

    /**
     * هل تعمل القناة فعلًا للفرع (طلب حسن 27/12، TAS-3969): المنيو لفرع مطعم بإضافة المطعم أو فرع تجزئة بإضافة منيو التجزئة
     * (كما في BranchMenu::enabled). فلا يظهر «منيو إلكتروني» لتاجر لم يفعّله، ولو بقي محفوظًا على الفرع من قنواته الأولى.
     */
    public static function works(Branch $branch, string $channel): bool
    {
        return $channel !== 'menu' || RestaurantOrders::branchOn($branch) || BranchMenu::retail($branch);
    }

    /** قنوات الفرع التي تعمل فعلًا، بالترتيب الثابت */
    public static function effective(Branch $branch): array
    {
        return array_values(array_filter($branch->salesChannels(), fn ($c) => self::works($branch, $c)));
    }

    /** القنوات التي تُعرض للاختيار في نافذة الفرع: ما يعمل لأنشطة المنشأة وإضافاتها */
    public static function offered(Establishment $est): array
    {
        $modes = Activity::activeModes($est);
        $menu = (in_array('restaurant', $modes, true) && Addons::on($est, 'restaurant')) || (in_array('retail', $modes, true) && Addons::on($est, 'digital_menu'));

        return self::clean(['shop', 'store', $menu ? 'menu' : '']);
    }

    /** أسماء القنوات للعرض: الفعّالة فقط، و«المحل» لا يُكتب لمستودع أو مصنع أو مكتب (نوع مقره ظاهر بجانبه) */
    public static function labels(Branch $branch): array
    {
        $back = in_array($branch->site_type, self::BACK_SITES, true);

        return array_values(array_map(fn ($c) => __(self::CHANNELS[$c]), array_filter(self::effective($branch), fn ($c) => ! ($back && $c === 'shop'))));
    }
}
