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

    protected $fillable = ['establishment_id', 'purpose', 'domain', 'verified_at', 'checked_at', 'error', 'ssl_ok_at', 'ssl_error', 'redirect'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime', 'checked_at' => 'datetime', 'ssl_ok_at' => 'datetime', 'redirect' => 'boolean'];
    }

    /**
     * مراحل ربط النطاق (TAS-2769): الحفظ، وسجل DNS، والتفعيل، وشهادة الأمان، والتحويل (للمتجر والمنيو).
     *
     * @return list<array{key: string, label: string, done: bool}>
     */
    public function steps(): array
    {
        $steps = [
            ['key' => 'saved', 'label' => __('حفظ النطاق'), 'done' => true],
            ['key' => 'dns', 'label' => __('سجل DNS يشير إلى خادمنا'), 'done' => (bool) $this->verified_at],
            ['key' => 'ssl', 'label' => __('شهادة الأمان (HTTPS)'), 'done' => (bool) $this->ssl_ok_at],
        ];
        if ($this->purpose !== 'main') {
            $steps[] = ['key' => 'redirect', 'label' => __('تحويل روابط المنصة إلى النطاق'), 'done' => $this->redirect && $this->verified_at];
        }

        return $steps;
    }

    /**
     * يعيد فحص سجل DNS وشهادة الأمان ويحفظ النتيجة (من زر «تحقق الآن» ومن الفحص الدوري وتحديث الصفحة الحي، TAS-2769).
     *
     * @return array{ok: bool, error: ?string, ssl: bool}
     */
    public function refreshStatus(): array
    {
        $result = \App\Support\StoreDomain::check($this->domain);
        $verified = $result['ok'] ? ($this->verified_at ?? now()) : $this->verified_at;
        $ssl = $verified ? \App\Support\StoreDomain::checkSsl($this->domain) : ['ok' => false, 'error' => null];
        $this->forceFill([
            'checked_at' => now(),
            'error' => $result['error'],
            'verified_at' => $verified,
            'ssl_ok_at' => $ssl['ok'] ? now() : ($result['ok'] ? null : $this->ssl_ok_at),
            'ssl_error' => $ssl['error'],
        ])->save();

        return ['ok' => $result['ok'], 'error' => $result['error'], 'ssl' => $ssl['ok']];
    }

    /** لم يكتمل بعد (DNS أو الشهادة): يُفحص دوريًا وتتحدث صفحته حيًّا */
    public function pending(): bool
    {
        return ! $this->verified_at || ! $this->ssl_ok_at;
    }

    /** حالة واحدة للعرض: [النص، النبرة] */
    public function state(): array
    {
        return match (true) {
            ! $this->verified_at => [__('بانتظار إعداد DNS'), 'warn'],
            ! $this->ssl_ok_at => [__('مفعّل — الشهادة قيد الإصدار'), 'warn'],
            default => [__('مفعّل وآمن'), 'good'],
        };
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
