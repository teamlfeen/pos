<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** صنف في مكتبة المنتجات: الاسمان والباركود والتصنيف والحجم والوحدة والصورة والسعر المقترح (شاملًا الضريبة) */
class ProductLibraryItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price' => 'float', 'net_amount' => 'float'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $item->search = self::fold(implode(' ', [$item->name, $item->name_en, $item->brand, $item->category, $item->category_en]));
        });
    }

    /**
     * نص البحث المطبّع (TAS-2983): أحرف صغيرة، وتوحيد الألف والتاء المربوطة والألف المقصورة، وحذف التشكيل والتطويل،
     * والأرقام العربية إلى لاتينية. يُطبَّق على النص المحفوظ وعلى كلمات البحث معًا.
     */
    public static function fold(?string $text): string
    {
        $t = mb_strtolower((string) $text);
        $t = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $t);
        $t = strtr($t, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ی' => 'ي', 'ک' => 'ك', 'ؤ' => 'و', 'ئ' => 'ي',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);

        return trim(preg_replace('/\s+/u', ' ', $t));
    }

    public function library(): BelongsTo
    {
        return $this->belongsTo(ProductLibrary::class, 'product_library_id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && $this->name_en ? $this->name_en : $this->name;
    }

    public function categoryLabel(): ?string
    {
        return app()->getLocale() === 'en' && $this->category_en ? $this->category_en : $this->category;
    }

    /** الحجم للعرض: «1 لتر»، «500 غ» */
    public function sizeLabel(): ?string
    {
        if (! $this->net_amount || ! isset(Product::NET_UNITS[$this->net_unit])) {
            return null;
        }

        return rtrim(rtrim(number_format($this->net_amount, 3, '.', ''), '0'), '.').' '.__(Product::NET_UNITS[$this->net_unit]);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? route('library.image', basename($this->image_path)) : ($this->image_url ?: null);
    }
}
