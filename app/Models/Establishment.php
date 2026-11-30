<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Establishment extends Model
{
    use HasPublicId, SoftDeletes;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'address' => 'array',
            'settings' => 'array',
            'addons' => 'array',
            'vat_rate' => 'decimal:2',
            'prices_include_vat' => 'boolean',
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

    /** أيقونة التبويب لشريط فاتح أو داكن (LogoBackground::tabIcon) */
    public function tabIconUrl(string $theme): ?string
    {
        $url = $this->logoUrl();

        return $url ? $url.'&theme='.($theme === 'dark' ? 'dark' : 'light') : null;
    }

    /** اسم العلامة التجارية بلغة الواجهة (عنوان التبويب وصفحة الدخول على نطاقها)، وإلا اسم المنشأة */
    public function brandLabel(?string $locale = null): string
    {
        return $this->displayBrand($locale);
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

        return trim((string) $name) ?: (string) config('app.name');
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
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s+[|\/•·]\s+/u', $brand))));
        $ar = array_values(array_filter($parts, fn ($p) => self::isArabic($p)));
        $latin = array_values(array_filter($parts, fn ($p) => ! self::isArabic($p)));
        if ($locale === 'ar') {
            return ($ar && $latin ? $ar[0] : $brand) ?: $this->displayName($locale);
        }

        // علامة عربية بلا مقابل: الاسم الإنجليزي للمنشأة إن وُجد، فلا يظهر نص عربي في واجهة إنجليزية
        return trim((string) $this->brand_name_en) ?: ($latin ? ($ar ? $latin[0] : $brand) : (trim((string) $this->name_en) ?: $brand));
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
        if (! $path || ! \Illuminate\Support\Facades\Storage::disk('local')->exists($path)) {
            return false;
        }

        return \Illuminate\Support\Facades\Cache::rememberForever('logo-mono:'.md5($path),
            fn () => \App\Support\LogoBackground::isMonochrome(\Illuminate\Support\Facades\Storage::disk('local')->get($path)));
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
        return $this->only(['name', 'name_en', 'brand_name', 'brand_name_en', 'vat_number', 'cr_number'])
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
}
