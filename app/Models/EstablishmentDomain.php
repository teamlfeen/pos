<?php

namespace App\Models;

use App\Support\Addons;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** نطاق خاص للمنشأة لغرض واحد (TAS-2730): main = الدخول ونقطة البيع والروابط العامة، وstore = المتجر الإلكتروني، وmenu = المنيو الإلكتروني */
class EstablishmentDomain extends Model
{
    /** الغرض => [الاسم، الوصف، الإضافة المطلوبة] */
    public const PURPOSES = [
        'main' => ['النطاق الأساسي', 'الدخول ونقطة البيع، وروابط الفواتير وعروض الأسعار والسندات وبطاقات المحفظة.', null],
        'store' => ['المتجر الإلكتروني', 'صفحة المتجر وتتبع الطلبات، وتفتح صفحته الرئيسية المتجر مباشرة.', 'online_store'],
        'menu' => ['المنيو الإلكتروني', 'قائمة الفرع وقائمة الطاولات، وتفتح صفحته الرئيسية قائمة الفرع الرئيسي.', 'restaurant'],
    ];

    protected $fillable = ['establishment_id', 'purpose', 'domain', 'verified_at', 'checked_at', 'error'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'checked_at' => 'datetime'];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /** الأغراض المتاحة للمنشأة: الأساسي دائمًا، والمتجر والمنيو حين تكون إضافتهما مفعّلة */
    public static function purposesFor(?Establishment $est): array
    {
        return array_filter(self::PURPOSES, fn ($p) => $p[2] === null || Addons::on($est, $p[2]));
    }

    public function label(): string
    {
        return __(self::PURPOSES[$this->purpose][0] ?? $this->purpose);
    }
}
