<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brand extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['in_store' => 'boolean'];
    }

    /** الاسم بلغة الواجهة (TAS-2962) */
    public function label(): string
    {
        return app()->isLocale('en') && $this->name_en ? $this->name_en : $this->name;
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /** الماركة بالاسم (بدون فرق حروف كبيرة/صغيرة)، وتنضاف لو جديدة. الاسم الفاضي = بدون ماركة */
    public static function resolve(int $establishmentId, ?string $name): ?int
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        if ($name === '') {
            return null;
        }
        $id = self::where('establishment_id', $establishmentId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->value('id');

        return $id ?? self::create(['establishment_id' => $establishmentId, 'name' => mb_substr($name, 0, 100)])->id;
    }
}
