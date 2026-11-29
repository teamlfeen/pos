<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** نوع ضريبة في المنشأة: فئة الهيئة (S/Z/E/O) والنسبة وكود سبب الإعفاء */
class TaxRate extends Model
{
    use HasPublicId;

    public const CATEGORIES = [
        'S' => 'خاضع للنسبة الأساسية', 'Z' => 'خاضع للنسبة الصفرية', 'E' => 'معفى من الضريبة', 'O' => 'خارج نطاق الضريبة',
    ];

    /** أكواد أسباب الإعفاء/النسبة الصفرية المعتمدة من الهيئة (BR-KSA-CL-04) */
    public const EXEMPTIONS = [
        'Z' => [
            'VATEX-SA-32' => 'تصدير السلع خارج المملكة',
            'VATEX-SA-33' => 'تصدير الخدمات خارج المملكة',
            'VATEX-SA-34-1' => 'النقل الدولي للسلع',
            'VATEX-SA-34-2' => 'النقل الدولي للركاب',
            'VATEX-SA-34-3' => 'الخدمات المرتبطة مباشرة بالنقل الدولي',
            'VATEX-SA-34-4' => 'توريد وسائل النقل المؤهلة',
            'VATEX-SA-34-5' => 'الخدمات المرتبطة بوسائل النقل المؤهلة',
            'VATEX-SA-35' => 'الأدوية والمعدات الطبية',
            'VATEX-SA-36' => 'المعادن الاستثمارية المؤهلة',
            'VATEX-SA-EDU' => 'الخدمات التعليمية الخاصة للمواطنين',
            'VATEX-SA-HEA' => 'الخدمات الصحية الخاصة للمواطنين',
            'VATEX-SA-MLTRY' => 'توريد المعدات العسكرية المؤهلة',
        ],
        'E' => [
            'VATEX-SA-29' => 'الخدمات المالية',
            'VATEX-SA-29-7' => 'عقود التأمين على الحياة',
            'VATEX-SA-30' => 'التوريدات العقارية المعفاة',
        ],
        'O' => ['VATEX-SA-OOS' => 'خارج نطاق ضريبة القيمة المضافة'],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:2', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function products(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function establishment(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function label(): string
    {
        return $this->name.($this->category === 'S' ? ' ('.(float) $this->rate.'%)' : '');
    }

    /** الأنواع الأساسية لأي منشأة جديدة */
    public static function seedDefaults(int $establishmentId, float $standardRate = 15): void
    {
        $now = now();
        $rows = [
            ['ضريبة القيمة المضافة', 'S', $standardRate, null, null, true],
            ['نسبة صفرية — أدوية ومعدات طبية', 'Z', 0, 'VATEX-SA-35', self::EXEMPTIONS['Z']['VATEX-SA-35'], false],
            ['نسبة صفرية — تصدير', 'Z', 0, 'VATEX-SA-32', self::EXEMPTIONS['Z']['VATEX-SA-32'], false],
            ['معفى — خدمات مالية', 'E', 0, 'VATEX-SA-29', self::EXEMPTIONS['E']['VATEX-SA-29'], false],
            ['خارج نطاق الضريبة', 'O', 0, 'VATEX-SA-OOS', self::EXEMPTIONS['O']['VATEX-SA-OOS'], false],
        ];
        $publicIds = static::hasPublicIdColumn(new static); // ترحيل قديم يستدعيها قبل إضافة العمود
        DB::table('tax_rates')->insert(array_map(fn ($r) => ($publicIds ? ['public_id' => static::newPublicId()] : []) + [
            'establishment_id' => $establishmentId, 'name' => $r[0], 'category' => $r[1], 'rate' => $r[2],
            'exemption_code' => $r[3], 'exemption_reason' => $r[4], 'is_default' => $r[5], 'is_active' => true,
            'created_at' => $now, 'updated_at' => $now,
        ], $rows));
    }
}
