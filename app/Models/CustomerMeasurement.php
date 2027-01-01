<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** مقاس محفوظ لعميل محل الخياطة (له أو لأحد أفراد أسرته) بقالب القطعة: {اسم المقاس: سم} */
class CustomerMeasurement extends Model
{
    use HasPublicId;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['measures' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** «محمد — ثوب رجالي» أو اسم القالب وحده لمقاس العميل نفسه */
    public function title(): string
    {
        return $this->person ? $this->person.' — '.$this->template_label : $this->template_label;
    }

    /** للنماذج والسكربت */
    public function toForm(): array
    {
        return ['id' => $this->id, 'person' => $this->person, 'template' => $this->template, 'template_label' => $this->template_label,
            'measures' => $this->measures ?? [], 'notes' => $this->notes, 'title' => $this->title(), 'updated' => $this->updated_at?->timezone(config('app.display_timezone'))->format('Y-m-d')];
    }
}
