<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * نوع شحن لدى شركة الشحن (TAS-3370): الفئة تحدد الإعدادات الخاصة (الحرارة للمبرد والمجمد، والشهادة والقفص للحيوانات…)،
 * والإعدادات المشتركة في settings: max_weight، وmax_dims [ط، ع، ر]، وmethods (طرق التسليم المسموحة)، وcod، وsignature،
 * وid_check، وphoto، وinsurance_percent، وsla_hours.
 */
class ShipmentType extends Model
{
    use HasPublicId;

    public const CATEGORIES = [
        'parcel' => 'طرود',
        'document' => 'مستندات',
        'cold' => 'مبرد',
        'frozen' => 'مجمد',
        'animal' => 'حيوانات حية',
        'fragile' => 'قابل للكسر',
        'bulky' => 'شحنات كبيرة',
        'valuable' => 'شحنات ثمينة',
    ];

    /** طرق التسليم للمستلم */
    public const METHODS = ['door' => 'إلى العنوان', 'point' => 'نقطة استلام', 'locker' => 'خزانة ذكية', 'branch' => 'من الفرع'];

    /** طرق التسليم الممنوعة لكل فئة: الحيوان لا يُترك في خزانة ولا عند شريك، والكبيرة لا تتسع لها خزانة */
    public const BLOCKED_METHODS = ['animal' => ['locker', 'point'], 'bulky' => ['locker'], 'valuable' => ['locker']];

    /** الإعداد الافتراضي لكل فئة (يُدمج فوقه المحفوظ) */
    public const DEFAULTS = [
        'parcel' => ['max_weight' => 30, 'max_dims' => [120, 80, 80], 'methods' => ['door', 'point', 'locker', 'branch'], 'cod' => true],
        'document' => ['max_weight' => 2, 'max_dims' => [40, 30, 5], 'methods' => ['door', 'point', 'locker', 'branch'], 'cod' => false, 'signature' => true],
        'cold' => ['max_weight' => 25, 'max_dims' => [80, 60, 60], 'methods' => ['door', 'branch'], 'cod' => true, 'temp_min' => 2, 'temp_max' => 8, 'max_hours' => 24, 'temp_log' => true],
        'frozen' => ['max_weight' => 25, 'max_dims' => [80, 60, 60], 'methods' => ['door', 'branch'], 'cod' => true, 'temp_min' => -25, 'temp_max' => -18, 'max_hours' => 24, 'temp_log' => true],
        'animal' => ['max_weight' => 40, 'max_dims' => [120, 80, 90], 'methods' => ['door', 'branch'], 'cod' => false, 'vet_certificate' => true, 'cage' => true, 'max_hours' => 12, 'signature' => true, 'id_check' => true],
        'fragile' => ['max_weight' => 30, 'max_dims' => [100, 80, 80], 'methods' => ['door', 'point', 'branch'], 'cod' => true, 'photo' => true],
        'bulky' => ['max_weight' => 150, 'max_dims' => [250, 150, 150], 'methods' => ['door', 'branch'], 'cod' => true],
        'valuable' => ['max_weight' => 10, 'max_dims' => [60, 40, 40], 'methods' => ['door', 'branch'], 'cod' => false, 'signature' => true, 'id_check' => true, 'insurance_percent' => 1],
    ];

    /** أنواع البداية لشركة شحن جديدة: [الرمز، الفئة، الاسم، الاسم بالإنجليزية، الرسوم الإضافية] */
    public const STARTERS = [
        ['PARCEL', 'parcel', 'طرود', 'Parcels', 0],
        ['DOC', 'document', 'مستندات', 'Documents', 0],
        ['COLD', 'cold', 'مبرد (2 إلى 8 درجات)', 'Chilled (2–8 °C)', 15],
        ['FROZEN', 'frozen', 'مجمد (-18 درجة وأقل)', 'Frozen (−18 °C)', 20],
        ['PET', 'animal', 'حيوانات أليفة', 'Pets', 50],
        ['FRAGILE', 'fragile', 'قابل للكسر', 'Fragile', 10],
        ['BULKY', 'bulky', 'شحنات كبيرة', 'Bulky', 40],
    ];

    protected $guarded = ['id'];

    protected $attributes = ['is_active' => true, 'sort' => 0, 'surcharge' => 0];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_active' => 'boolean', 'surcharge' => 'float'];
    }

    /** الاسم بلغة الواجهة: الإنجليزي إن وُجد وكانت الواجهة غير عربية */
    public function displayName(): string
    {
        return app()->getLocale() !== 'ar' && filled($this->name_en) ? $this->name_en : $this->name;
    }

    /** الإعداد الفعلي: افتراضي الفئة ثم المحفوظ */
    public function config(): array
    {
        return array_replace(self::DEFAULTS[$this->category] ?? self::DEFAULTS['parcel'], array_filter((array) $this->settings, fn ($v) => $v !== null));
    }

    /** طرق التسليم المسموحة بعد استبعاد الممنوع لفئته */
    public function methods(): array
    {
        return array_values(array_diff($this->config()['methods'] ?? [], self::BLOCKED_METHODS[$this->category] ?? []));
    }

    public function allows(string $method): bool
    {
        return in_array($method, $this->methods(), true);
    }

    public function categoryLabel(): string
    {
        return __(self::CATEGORIES[$this->category] ?? $this->category);
    }

    public function isTemperatureControlled(): bool
    {
        return in_array($this->category, ['cold', 'frozen'], true);
    }
}
