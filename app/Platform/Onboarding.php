<?php

namespace App\Platform;

use App\Models\Activity;
use App\Models\Branch;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\OnlineStore;
use App\Models\PaymentTerminal;
use App\Models\Product;
use App\Services\BranchMenu;

/**
 * إعداد التاجر الجديد (TAS-2976): خطوات بعد التسجيل، كل خطوة تُحسب من بيانات المنشأة الفعلية،
 * والتخطي والإخفاء في settings.onboarding {skipped: [...], hidden: bool}.
 */
class Onboarding
{
    /** الخطوات بالترتيب: [العنوان، الوصف، الأيقونة] */
    public const STEPS = [
        'activity' => ['نوع النشاط', 'اخترته عند التسجيل، وجهّزنا لك حسبه التصنيفات والصندوق والإضافات المناسبة.', 'bag'],
        'identity' => ['الشعار والهوية', 'شعارك واسمك التجاري ورقمك الضريبي تظهر في الفواتير والمتجر والمنيو.', 'star'],
        'branch' => ['الفرع والصندوق', 'اسم فرعك وعنوانه وموقعه على الخريطة، والصندوق الذي تبيع منه.', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5'],
        'products' => ['أول المنتجات', 'فعّل مكتبة المنتجات الجاهزة لنشاطك، أو أضف أول أصنافك بسرعة هنا، أو استوردها من ملف، أو دع مساعدك الذكي يضيفها.', 'box'],
        'payments' => ['طرق الدفع', 'جهاز الشبكة والتحويل البنكي وتابي وتمارا، إضافة إلى النقد الجاهز.', 'wallet'],
        'channel' => ['المتجر أو المنيو', 'افتح متجرك الإلكتروني أو صمّم منيو المطعم ليطلب عملاؤك عبر الإنترنت.', 'cart'],
        'sale' => ['أول عملية بيع', 'جرّب نقطة البيع وأصدر أول فاتورة.', 'receipt'],
    ];

    /**
     * المتجر السحابي (بلا محل، TAS-2866): لا فرع بعنوان ولا صندوق يُضبط، والدفع إلكتروني، وأول بيع طلب من المتجر.
     * الخطوات تُعرض بعناوين تناسبه، والمفاتيح نفسها (فالتخطي المحفوظ يبقى صالحًا).
     */
    private const CLOUD = [
        'payments' => ['الدفع الإلكتروني', 'فعّل الدفع بالبطاقات وآبل باي وتابي وتمارا في متجرك، وأضف حسابك البنكي لاستلام المبالغ.', 'wallet'],
        'channel' => ['متجرك الإلكتروني', 'افتح متجرك برابطك الخاص، وحدد طرق الشحن والتوصيل.', 'cart'],
        'sale' => ['أول طلب', 'شارك رابط متجرك واستقبل أول طلب من عملائك.', 'receipt'],
    ];

    /**
     * خطوات كل قناة (TAS-3921): المتجر وحده يفتح متجره، والمنيو وحده يصمّم منيوه، ولا تُعرض قناة لم يخترها التاجر.
     * وأول بيع من نقطة البيع لمن له محل فقط.
     */
    private const CHANNEL = [
        'store' => ['متجرك الإلكتروني', 'افتح متجرك برابطك الخاص، وحدد طرق الشحن والتوصيل.', 'cart'],
        'menu' => ['المنيو الإلكتروني', 'صمّم منيوك وحدد طرق الطلب: المحلي والاستلام والتوصيل.', 'cart'],
    ];

    private const FIRST = [
        'store' => ['أول طلب', 'شارك رابط متجرك واستقبل أول طلب من عملائك.', 'receipt'],
        'menu' => ['أول طلب', 'شارك رابط منيوك واستقبل أول طلب من عملائك.', 'receipt'],
    ];

    /** المنشأة الطبية (BUG-4572): خدماتها ورسومها بدل المنتجات، ولا متجر ولا منيو، وأول بيع زيارة مريض */
    private const MEDICAL = [
        'products' => ['الخدمات والأسعار', 'رسوم الكشف والإجراءات، والأدوية والمستلزمات، وتحاليل المختبر إن كانت عندك.', 'box'],
        'sale' => ['أول زيارة', 'سجّل أول مريض من الاستقبال، وافتح له زيارة، وأصدر فاتورتها.', 'receipt'],
    ];

    private ?bool $cloud = null;

    private ?array $channels = null;

    /** الأنشطة الفعّالة (النوع والوضع) باستعلام واحد للخطوات كلها */
    private ?\Illuminate\Support\Collection $activities = null;

    public function __construct(private Establishment $est) {}

    /** المنشأة سحابية: كل فروعها الفعّالة سحابية (بلا محل) */
    public function cloud(): bool
    {
        return $this->cloud ??= ($types = Branch::where('establishment_id', $this->est->id)->where('is_active', true)->pluck('site_type'))->isNotEmpty()
            && $types->every(fn ($t) => $t === 'cloud');
    }

    /** قنوات البيع المعتمدة للخطوات (TAS-3921): من فروع المنشأة، ونقطة البيع تتبع المحل (TAS-3920) */
    public function channels(): array
    {
        if ($this->channels !== null) {
            return $this->channels;
        }
        $channels = array_values(array_diff(\App\Services\BranchChannels::forEstablishment($this->est), ['shop']));
        if (in_array('pos', PosControls::scopes($this->est), true)) {
            array_unshift($channels, 'shop');
        }

        return $this->channels = $channels;
    }

    /**
     * من أين يأتي أول بيع: نقطة البيع لمن في فروعه محل، وإلا المنيو للمطعم (أو لمن لا متجر له) والمتجر لغيره.
     * يتبع قنوات الفروع نفسها لا خدمة الاشتراك: المطعم السحابي يستقبل أول طلب من منيوه (طلب حسن 06/12).
     */
    public function firstSale(): string
    {
        $ch = \App\Services\BranchChannels::forEstablishment($this->est);
        if (in_array('shop', $ch, true) || $ch === []) {
            return 'pos';
        }
        if (in_array('menu', $ch, true) && (! in_array('store', $ch, true) || $this->restaurant())) {
            return 'menu';
        }

        return 'store';
    }

    /** الخطوات المناسبة للمنشأة حسب قنواتها: بلا محل لا فرع ولا صندوق، ولا خطوة لقناة لم تُفعَّل */
    public function definitions(): array
    {
        $ch = $this->channels();
        $shop = in_array('shop', $ch, true);
        $steps = self::STEPS;
        if (! $shop) {
            $steps['activity'][1] = 'اخترته عند التسجيل، وجهّزنا لك حسبه التصنيفات والإضافات المناسبة.';
        }
        if ($this->cloud() || ! $shop) {
            $steps = array_replace(array_diff_key($steps, $this->cloud() ? ['branch' => 1] : []), self::CLOUD);
            if (isset($steps['branch'])) {
                $steps['branch'] = ['الفرع', 'اسم فرعك وعنوانه وموقعه على الخريطة.', $steps['branch'][2]];
            }
        }
        $online = array_values(array_intersect(['store', 'menu'], $ch));
        if ($online === [] && $ch !== []) {
            unset($steps['channel']); // محل فقط: لا يُدعى إلى متجر أو منيو لم يختره
        } elseif (count($online) === 1) {
            $steps['channel'] = self::CHANNEL[$online[0]];
        }
        if (($first = $this->firstSale()) !== 'pos') {
            $steps['sale'] = self::FIRST[$first];
        }
        if ($this->medical()) {
            unset($steps['channel']);
            $steps = array_replace($steps, self::MEDICAL);
        }
        $steps['identity'][1] = $this->est->legal_type === 'freelance'
            ? 'شعارك واسمك التجاري يظهران في :places.' : 'شعارك واسمك التجاري ورقمك الضريبي تظهر في :places.';

        return $steps;
    }

    /**
     * أين تظهر الهوية (TAS-3558): الفواتير دائمًا، والمتجر والمنيو لمن اختارهما فقط (والمنشأة الطبية بلا متجر ولا منيو).
     * يُعرض في نص خطوة الهوية وتلميح الشعار بدل «المتجر والمنيو» لكل منشأة.
     */
    public function identityPlaces(): string
    {
        $online = $this->medical() ? [] : $this->online();

        return __(match (true) {
            $online === ['store'] => 'فواتيرك ومتجرك',
            $online === ['menu'] => 'فواتيرك ومنيوك',
            $online === [] => 'فواتيرك',
            default => 'فواتيرك ومتجرك ومنيوك',
        });
    }

    /** القنوات الإلكترونية المختارة (store/menu)، وللمنشأة القديمة بلا قنوات محددة الاثنتان */
    private function online(): array
    {
        $ch = $this->channels();

        return $ch === [] ? ['store', 'menu'] : array_values(array_intersect(['store', 'menu'], $ch));
    }

    /** نشاطها الفعّال طبي (المجمع والمستشفى والعيادة والمختبر والأشعة) */
    public function medical(): bool
    {
        return $this->activities()->whereIn('kind', \App\Support\ActivityCatalog::MEDICAL_KINDS)->isNotEmpty();
    }

    public static function for(Establishment $est): self
    {
        return new self($est);
    }

    /** حالة كل خطوة: done (من البيانات) وskipped (تخطاها المالك) */
    public function steps(): array
    {
        $skipped = $this->skipped();
        $out = [];
        foreach ($this->definitions() as $key => [$title, $hint, $icon]) {
            $done = $this->done($key);
            $out[$key] = ['key' => $key, 'title' => $title, 'hint' => $hint, 'icon' => $icon, 'done' => $done, 'skipped' => ! $done && in_array($key, $skipped, true)];
        }

        return $out;
    }

    /** عدد الخطوات المكتملة فعلًا (المتخطاة لا تُحسب) */
    public function progress(?array $steps = null): array
    {
        $steps ??= $this->steps();
        $done = count(array_filter($steps, fn ($s) => $s['done']));

        return ['done' => $done, 'total' => count($steps), 'percent' => (int) round($done / count($steps) * 100)];
    }

    /** الخطوة التالية: أول خطوة لم تكتمل ولم تُتخطَّ بعد $after */
    public function next(?string $after = null, ?array $steps = null): ?string
    {
        $steps ??= $this->steps();
        $keys = array_keys($steps);
        $from = $after === null ? 0 : array_search($after, $keys, true) + 1;
        foreach (array_slice($keys, $from) as $k) {
            if (! $steps[$k]['done'] && ! $steps[$k]['skipped']) {
                return $k;
            }
        }

        return null;
    }

    /** تظهر قائمة «ابدأ هنا» حتى تكتمل الخطوات كلها أو يخفيها المالك */
    public function visible(?array $steps = null): bool
    {
        $steps ??= $this->steps();

        return ! ($this->est->settings['onboarding']['hidden'] ?? false)
            && array_filter($steps, fn ($s) => ! $s['done']) !== [];
    }

    public function skip(string $key): void
    {
        $this->save(['skipped' => array_values(array_unique([...$this->skipped(), $key]))]);
    }

    public function hide(bool $hidden = true): void
    {
        $this->save(['hidden' => $hidden]);
    }

    public function mainBranch(): ?Branch
    {
        return Branch::where('establishment_id', $this->est->id)->where('is_active', true)->orderBy('id')->first();
    }

    /** المطعم يصمّم المنيو، والتجزئة تفتح المتجر الإلكتروني */
    public function restaurant(): bool
    {
        return $this->activities()->where('mode', 'restaurant')->isNotEmpty();
    }

    private function activities(): \Illuminate\Support\Collection
    {
        return $this->activities ??= Activity::where('establishment_id', $this->est->id)->where('is_active', true)->get(['kind', 'mode']);
    }

    private function done(string $key): bool
    {
        $est = $this->est;

        return match ($key) {
            'activity' => $this->activities()->isNotEmpty(),
            'identity' => filled($est->settings['invoice']['logo'] ?? null),
            'branch' => ($b = $this->mainBranch()) !== null && (filled($b->address['city'] ?? null) || filled($b->map_url)),
            'products' => Product::where('establishment_id', $est->id)->exists() || (! empty(data_get($est->settings, 'product_libraries')) && ! data_get($est->settings, 'product_libraries_auto')),
            'payments' => FinancialAccount::where('establishment_id', $est->id)->where('is_active', true)->whereIn('type', ['bank', 'wallet', 'network', 'bnpl'])->exists()
                || PaymentTerminal::whereIn('branch_id', Branch::where('establishment_id', $est->id)->select('id'))->exists(),
            // القناة التي اختارها التاجر فقط (TAS-3558): إعداد منيو محفوظ، أو متجر روابط الدفع الداخلي، لا يُكمل خطوة متجر لم يُنشأ
            'channel' => (in_array('store', $this->online(), true) && OnlineStore::shops()->where('establishment_id', $est->id)->exists())
                || (in_array('menu', $this->online(), true) && (filled($est->settings['menu_design'] ?? null)
                    || Branch::where('establishment_id', $est->id)->whereNotNull('menu_design')->get()->contains(fn ($b) => BranchMenu::enabled($b)))),
            'sale' => Invoice::where('establishment_id', $est->id)->where('kind', 'sale')->exists()
                || ($this->firstSale() !== 'pos' && \App\Models\OnlineOrder::where('establishment_id', $est->id)->exists()),
        };
    }

    private function skipped(): array
    {
        return (array) ($this->est->settings['onboarding']['skipped'] ?? []);
    }

    private function save(array $values): void
    {
        $s = (array) $this->est->settings;
        $s['onboarding'] = $values + (array) ($s['onboarding'] ?? []);
        $this->est->forceFill(['settings' => $s])->save();
    }
}
