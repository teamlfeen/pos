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

    private ?bool $cloud = null;

    public function __construct(private Establishment $est) {}

    /** المنشأة سحابية: كل فروعها الفعّالة سحابية (بلا محل) */
    public function cloud(): bool
    {
        return $this->cloud ??= ($types = Branch::where('establishment_id', $this->est->id)->where('is_active', true)->pluck('site_type'))->isNotEmpty()
            && $types->every(fn ($t) => $t === 'cloud');
    }

    /** الخطوات المناسبة للمنشأة: السحابية بلا خطوة الفرع والصندوق، وبعناوين الدفع الإلكتروني والمتجر وأول طلب */
    public function definitions(): array
    {
        if (! $this->cloud()) {
            return self::STEPS;
        }
        $steps = array_replace(array_diff_key(self::STEPS, ['branch' => 1]), self::CLOUD);
        // المطعم السحابي يستقبل طلباته من المنيو الإلكتروني لا من المتجر (طلب حسن 06/12)
        if ($this->restaurant()) {
            $steps['channel'] = ['المنيو الإلكتروني', 'صمّم منيوك وحدد طرق الطلب: التوصيل والاستلام من نقطة.', 'cart'];
            $steps['sale'] = ['أول طلب', 'شارك رابط منيوك واستقبل أول طلب من عملائك.', 'receipt'];
        }

        return $steps;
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
        return Activity::where('establishment_id', $this->est->id)->where('is_active', true)->where('mode', 'restaurant')->exists();
    }

    private function done(string $key): bool
    {
        $est = $this->est;

        return match ($key) {
            'activity' => Activity::where('establishment_id', $est->id)->where('is_active', true)->exists(),
            'identity' => filled($est->settings['invoice']['logo'] ?? null),
            'branch' => ($b = $this->mainBranch()) !== null && (filled($b->address['city'] ?? null) || filled($b->map_url)),
            'products' => Product::where('establishment_id', $est->id)->exists() || (! empty(data_get($est->settings, 'product_libraries')) && ! data_get($est->settings, 'product_libraries_auto')),
            'payments' => FinancialAccount::where('establishment_id', $est->id)->where('is_active', true)->whereIn('type', ['bank', 'wallet', 'network', 'bnpl'])->exists()
                || PaymentTerminal::whereIn('branch_id', Branch::where('establishment_id', $est->id)->select('id'))->exists(),
            'channel' => OnlineStore::where('establishment_id', $est->id)->exists()
                || filled($est->settings['menu_design'] ?? null)
                || Branch::where('establishment_id', $est->id)->whereNotNull('menu_design')->get()->contains(fn ($b) => BranchMenu::enabled($b)),
            'sale' => Invoice::where('establishment_id', $est->id)->where('kind', 'sale')->exists()
                || ($this->cloud() && \App\Models\OnlineOrder::where('establishment_id', $est->id)->exists()),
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
