<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مستند للتعبئة: ملف PDF أو صورة وحقول مكتوبة فوق صفحاته، أو قالب يُعاد استخدامه (TAS-4065) */
class FillDocument extends Model
{
    use HasPublicId;

    /** أنواع الحقول */
    public const TYPES = ['text' => 'نص', 'date' => 'تاريخ', 'check' => 'علامة ✓', 'sign' => 'توقيع'];

    /** أقصى عدد للحقول في المستند، وأقصى حجم لصورة التوقيع (data URL) */
    public const MAX_FIELDS = 400;

    public const MAX_SIGN = 300_000;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['pages' => 'array', 'fields' => 'array', 'is_template' => 'boolean', 'raster' => 'boolean'];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(self::class, 'template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** مجلد صور الصفحات المرسومة في المتصفح */
    public function rasterDir(): string
    {
        return 'fill-documents/'.$this->establishment_id.'/pages-'.$this->id;
    }

    /** عدد الحقول المعبأة من مجموعها */
    public function filledCount(): int
    {
        return collect($this->fields ?? [])->filter(fn ($f) => filled($f['value'] ?? null))->count();
    }
}
