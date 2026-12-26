<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** قيمة معيار في نتيجة تحليل، بالمدى المرجعي المطبق على المريض وعلامته: L منخفض، وH مرتفع، وA غير طبيعي (نصي) */
class LabResult extends Model
{
    public const FLAGS = ['L' => 'منخفض', 'H' => 'مرتفع', 'A' => 'غير طبيعي'];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['low' => 'float', 'high' => 'float'];
    }

    /** المدى المرجعي للعرض */
    public function reference(): string
    {
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.');

        return match (true) {
            $this->low !== null && $this->high !== null => $fmt($this->low).' – '.$fmt($this->high),
            $this->low !== null => '≥ '.$fmt($this->low),
            $this->high !== null => '≤ '.$fmt($this->high),
            default => (string) $this->ref_text,
        };
    }
}
