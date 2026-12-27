<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Support\Brand;
use App\Support\LogoBackground;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class Establishment extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    /** نوع الكيان (TAS-2787) */
    public const LEGAL_TYPES = ['company' => 'منشأة بسجل تجاري', 'freelance' => 'عمل حر (وثيقة العمل الحر)'];

    /** حالة التوثيق: [التسمية، الشارة] */
    public const LEGAL_STATES = [
        'none' => ['بلا توثيق', 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300'],
        'pending' => ['قيد المراجعة', 'border border-slate-400 text-slate-700 dark:border-slate-500 dark:text-slate-200'],
        'approved' => ['موثّقة', 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'],
        'rejected' => ['لم يُعتمد', 'border border-dashed border-slate-400 text-slate-600 dark:text-slate-300'],
    ];

    /** تفعيل إضافة الورشة (من أي طريق: التسجيل، أو صفحة الإضافات، أو الاشتراك) يُنشئ دور «موظف استقبال» الجاهز (TAS-3286) */
    protected static function booted(): void
    {
        static::saved(function (Establishment $est) {
            if (! $est->wasChanged('addons') && ! $est->wasRecentlyCreated) {
                return;
            }
            $before = $est->wasRecentlyCreated ? [] : $est->getOriginal('addons');
            $had = $before === null || in_array('workshop', (array) $before, true);
            if (! $had && ($est->addons === null || in_array('workshop', $est->addons, true))) {
                Role::seedWorkshop($est->id);
            }
        });
    }

    /** المنشآت الحقيقية: إحصاءات المنصة وإيراداتها لا تحسب المنشأة التجريبية (TAS-3043) */
    public function scopeReal($query)
    {
        return $query->where('is_demo', false);
    }

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'marketer_at' => 'datetime',
            'settings' => 'array',
            'addons' => 'array',
            'branch_brands' => 'array',
            'activity_access' => 'array',
            'vat_rate' => 'decimal:2',
            'prices_include_vat' => 'boolean',
            'is_demo' => 'boolean',
            'prepayment_invoice' => 'boolean',
            'legal_approved' => 'array',
            'legal_submitted_at' => 'datetime',
            'legal_nafath_at' => 'datetime',
            'legal_nafath_data' => 'array',
            'legal_absher_at' => 'datetime',
            'legal_birth_date' => 'date',
            'legal_id_expiry' => 'date',
            'legal_reviewed_at' => 'datetime',
        ];
    }

    /**
     * رابط عام لشعار المنشأة (أيقونة التبويب وشاشة العميل): بمعرّفها العام وبصمة الملف، بلا جلسة،
     * فيُخزَّن طويلًا في المتصفح وCloudflare ولا يُحوَّل طلب بلا كوكي إلى صفحة الدخول.
     */
    public function logoUrl(): ?string
    {
        $path = $this->settings['invoice']['logo'] ?? null;

        return $path && $this->public_id ? route('brand.logo', ['establishment' => $this->public_id, 'v' => substr(md5($path), 0, 8)]) : null;
    }

    /** إصدار رسم الأيقونة: يتغير مع كل تعديل في LogoBackground::tabIcon فيتجدد رابطها المخزّن سنة في المتصفح */
    public const TAB_ICON_VERSION = 2;

    /** أيقونة التبويب لشريط فاتح أو داكن (LogoBackground::tabIcon) */
    public function tabIconUrl(string $theme): ?string
    {
        $url = $this->logoUrl();

        return $url ? $url.'&theme='.($theme === 'dark' ? 'dark' : 'light').'&i='.self::TAB_ICON_VERSION : null;
    }

    /**
     * الشعار مقصوصًا بلا خلفية ليملأ صورة القسم التي لا صورة لها (LogoBackground::fill)، ويُحفظ مرة لكل شعار.
     *
     * @return array{url: string, square: bool}|null
     */
    public function logoFill(): ?array
    {
        return once(function () {
            $url = $this->logoUrl();
            if (! $url) {
                return null;
            }
            $path = $this->settings['invoice']['logo'];
            $square = Cache::rememberForever('logo-fill-square:'.md5($path), fn () => (bool) (self::logoFillPng($path)['square'] ?? false));

            return ['url' => $url.'&theme=fill', 'square' => $square];
        });
    }

    /** @return array{png: string, square: bool}|null */
    public static function logoFillPng(string $path): ?array
    {
        $cached = Cache::rememberForever('logo-fill:'.md5($path), function () use ($path) {
            $fill = Storage::disk('local')->exists($path) ? LogoBackground::fill(Storage::disk('local')->get($path)) : null;

            return $fill ? ['png' => base64_encode($fill['png']), 'square' => $fill['square']] : [];
        });

        return $cached ? ['png' => base64_decode($cached['png']), 'square' => $cached['square']] : null;
    }

    /** اسم العلامة التجارية بلغة الواجهة (عنوان التبويب وصفحة الدخول على نطاقها)، وإلا اسم المنشأة */
    public function brandLabel(?string $locale = null): string
    {
        return $this->displayBrand($locale);
    }

    /** العلامة مختصرة لرأس الجوال (TAS-2849): كما هي إن قصرت، بلا كلمة الكيان في أوله، وإلا كلماتها الأولى في حدود 10 أحرف، وإلا أول 8 أحرف */
    public function shortBrand(?string $locale = null, int $max = 10): string
    {
        $locale ??= app()->getLocale();
        // علامة مزدوجة «في اي بي | VIP»: الجزء المكتوب بحروف لغة الواجهة، وإلا الأول
        $parts = array_values(array_filter(array_map('trim', preg_split('/[|｜]/u', $this->displayBrand($locale)))));
        $brand = collect($parts)->first(fn ($p) => self::isArabic($p) === ($locale === 'ar')) ?? $parts[0] ?? $this->displayBrand($locale);
        // كلمة الكيان في أوله لا تميّز العلامة: «مؤسسة لفين التجارية» ← «لفين التجارية»
        $brand = trim(preg_replace('/^(مؤسسة|شركة|مجموعة|مصنع|متاجر|establishment|est\.?|company|co\.?|group)\s+(?=\S)/iu', '', $brand)) ?: $brand;
        if (mb_strlen($brand) <= $max) {
            return $brand;
        }
        $short = '';
        foreach (preg_split('/\s+/u', $brand) as $word) {
            $next = trim($short.' '.$word);
            if (mb_strlen($next) > $max) {
                break;
            }
            $short = $next;
        }

        return $short !== '' ? $short : mb_substr($brand, 0, $max - 2).'…';
    }

    /** في النص حرف عربي؟ */
    public static function isArabic(?string $text): bool
    {
        return (bool) preg_match('/\p{Arabic}/u', (string) $text);
    }

    /**
     * اسم المنشأة بلغة الواجهة (TAS-2748): بالعربية name، وبغيرها name_en إن وُجد وإلا name.
     * كل شاشة تعرض اسم المنشأة تستعمل هذه الدالة، والمستندات الرسمية تبقى بالاسم القانوني.
     */
    public function displayName(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $name = $locale === 'ar' ? $this->name : ($this->name_en ?: $this->name);

        return trim((string) $name) ?: (string) Brand::name();
    }

    /**
     * العلامة التجارية بلغة الواجهة: المقابل المحفوظ (brand_name_en) أو الجزء المكتوب بحروف تلك اللغة
     * من علامة مزدوجة مثل «في اي بي | VIP»، وإلا العلامة كما هي (والعربية في واجهة غير عربية يحل محلها name_en)،
     * وبلا علامة اسم المنشأة بلغة الواجهة.
     */
    public function displayBrand(?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $brand = trim((string) $this->brand_name);
        if ($brand === '' && blank($this->brand_name_en)) {
            return $this->displayName($locale);
        }
        // العلامة تُعرض كما كُتبت في حقلها كاملة (طلب حسن 30/11)
        if ($locale === 'ar') {
            return $brand ?: $this->displayName($locale);
        }

        // الإنجليزية: العلامة الإنجليزية، ثم العلامة نفسها إن فيها حروف لاتينية، وإلا الاسم الإنجليزي للمنشأة
        return trim((string) $this->brand_name_en) ?: ($brand !== '' && preg_match('/[A-Za-z]/', $brand) ? $brand : (trim((string) $this->name_en) ?: $brand));
    }

    /** الاسم القانوني تحت العلامة (رأس القائمة)، إن اختلف عنها */
    public function displaySubtitle(?string $locale = null): ?string
    {
        $name = $this->displayName($locale);

        return filled($this->brand_name) && $name !== $this->displayBrand($locale) ? $name : null;
    }

    /** أيقونة تبويب بلا شعار: أول حرف من العلامة، داكن على شريط فاتح وفاتح على شريط داكن */
    public function letterIconUrl(): string
    {
        return 'data:image/svg+xml,'.rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><style>rect{fill:#0f172a}text{fill:#fff}@media (prefers-color-scheme:dark){rect{fill:#fff}text{fill:#0f172a}}</style><rect width="64" height="64" rx="14"/><text x="32" y="44" font-family="Arial,sans-serif" font-size="34" font-weight="700" text-anchor="middle">'.e(mb_substr($this->brandLabel(), 0, 1)).'</text></svg>');
    }

    /** الشعار المرفوع بلون واحد؟ (يُعكس أبيض على الخلفيات الداكنة: CSS ‎.logo-mono وبطاقة المحفظة) */
    public function logoMono(): bool
    {
        $path = $this->settings['invoice']['logo'] ?? null;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return false;
        }

        return Cache::rememberForever('logo-mono:'.md5($path),
            fn () => LogoBackground::isMonochrome(Storage::disk('local')->get($path))) && ! $this->logoLight();
    }

    /** شعار خطّي فاتح (كريمي أو أبيض على شفاف)؟ يختفي فوق الخلفيات الفاتحة، فيظهر أسود عليها ولا يُعكس في الداكن */
    public function logoLight(): bool
    {
        return self::logoInk($this->settings['invoice']['logo'] ?? null) === 'light';
    }

    /** كلاس شعار المنشأة في الواجهات: logo-mono للأحادي الداكن (يُعكس في الداكن)، وlogo-ink-light للفاتح (أسود في الفاتح، app.css) */
    public function logoTone(): string
    {
        return $this->logoMono() ? 'logo-mono' : ($this->logoLight() ? 'logo-ink-light' : '');
    }

    /** حبر الشعار الخطّي (LogoBackground::ink) لمسار شعار المنشأة أو الفرع، محفوظ لكل ملف */
    public static function logoInk(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        $ink = Cache::rememberForever('logo-ink:'.md5($path), fn () => LogoBackground::ink(Storage::disk('local')->get($path)) ?? 'none');

        return $ink === 'none' ? null : $ink;
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** النطاقات الخاصة لكل غرض (TAS-2730) */
    public function domains(): HasMany
    {
        return $this->hasMany(EstablishmentDomain::class);
    }

    /** النطاق المفعّل لغرض (main/store/menu)، أو null */
    public function verifiedDomain(string $purpose): ?EstablishmentDomain
    {
        return $this->domains->first(fn (EstablishmentDomain $d) => $d->purpose === $purpose && $d->verified_at);
    }

    /** طلبات فتح فئات النشاط (TAS-2972) */
    public function sectorRequests(): HasMany
    {
        return $this->hasMany(SectorRequest::class);
    }

    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    public function locations(): HasManyThrough
    {
        return $this->hasManyThrough(Location::class, Branch::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function parties(): HasMany
    {
        return $this->hasMany(Party::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function financialAccounts(): HasMany
    {
        return $this->hasMany(FinancialAccount::class);
    }

    /**
     * هل تحصّل المنشأة ضريبة القيمة المضافة: المسجلة برقم ضريبي، أو المعاينة التي أُخفي رقمها لأنه غير حقيقي (preview_vat، TAS-3952)
     * فتبقى أسعارها شاملة الضريبة بتفصيلها كمعرض حقيقي، بلا رقم ظاهر
     */
    public function chargesVat(): bool
    {
        return filled($this->vat_number) || ! empty($this->settings['preview_vat']);
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /** قيم نافذة المنشأة (dlg-est) */
    public function formValues(): array
    {
        return $this->only(['name', 'name_en', 'brand_name', 'brand_name_en', 'vat_number', 'cr_number', 'legal_type', 'freelance_number', 'sbc_url'])
            + collect(['city', 'district', 'street', 'building_number', 'additional_number', 'postal_code', 'short_address', 'business_category_en', 'note'])
                ->mapWithKeys(fn ($k) => ['address['.$k.']' => $this->address[$k] ?? ''])->all()
            + $this->activityFormValues();
    }

    /** قسم «النشاط» في نافذة المنشأة (TAS-2735): النشاط الرئيسي والفئات المفعّلة */
    public function activityFormValues(): array
    {
        $active = $this->activities->where('is_active', true);

        return [
            'primary_activity_id' => ($active->firstWhere('is_primary', true) ?? $active->sortBy('id')->first())?->id,
            'modes' => $active->pluck('mode')->unique()->values()->all(),
        ];
    }

    /**
     * شارات التوثيق المعتمدة من المنصة (TAS-2787) بالترتيب: منصة الأعمال، ثم وثيقة العمل الحر أو الرقم الموحد (السجل التجاري بشعار وزارة التجارة)، ثم الرقم الضريبي.
     * من اللقطة المعتمدة فقط، فما لم يُعتمد أو تغيّر بعد الاعتماد لا يظهر. [{key, label, number, link}]
     */
    public function legalBadges(): array
    {
        $a = (array) $this->legal_approved;
        $out = [];
        if (! empty($a['sbc'])) {
            $out[] = ['key' => 'sbc', 'label' => __('موثّق لدى منصة الأعمال'), 'number' => null, 'hint' => __('تحقق من الشهادة'), 'link' => $a['sbc']];
        }
        if (! empty($a['freelance'])) {
            $out[] = ['key' => 'freelance', 'label' => __('وثيقة العمل الحر'), 'number' => $a['freelance'], 'link' => null];
        }
        if (! empty($a['cr'])) {
            $out[] = ['key' => 'cr', 'label' => __('الرقم الموحد'), 'number' => $a['cr'], 'link' => null];
        }
        if (! empty($a['vat']) && $this->legal_type !== 'freelance') {
            $out[] = ['key' => 'vat', 'label' => __('الرقم الضريبي'), 'number' => $a['vat'], 'link' => null];
        }

        return $out;
    }

    public function legalStateLabel(): string
    {
        return __(self::LEGAL_STATES[$this->legal_status ?? 'none'][0] ?? 'بلا توثيق');
    }

    public function legalStateBadge(): string
    {
        return self::LEGAL_STATES[$this->legal_status ?? 'none'][1] ?? self::LEGAL_STATES['none'][1];
    }
}
