<?php

namespace App\Services;

use App\Models\Branch;

/**
 * طريقة الجلوس في «محلي» (TAS-3703): طاولات أو جلسات أو غرف، أو أكثر من طريقة، في branches.pos_seating.
 * لكل طريقة: list = وحدات معرّفة في صفحة الطاولات (بسعتها ومكانها ورمز QR اختياري)، وfree = يكتب الكاشير الرقم أو الاسم بلا قائمة،
 * واسم مخصص للوحدة (مثل «كابينة» بدل «غرفة»). وبلا إعداد = طاولات بقائمة منظمة كما كان.
 */
class Seating
{
    /** الطريقة => [الجمع، المفرد] */
    public const TYPES = ['table' => ['طاولات', 'طاولة'], 'session' => ['جلسات', 'جلسة'], 'room' => ['غرف', 'غرفة']];

    public const MODES = ['list' => 'قائمة منظمة', 'free' => 'إدخال حر'];

    private const DEFAULT = ['table' => ['mode' => 'list', 'qr' => true]];

    /**
     * الطرق المفعّلة بترتيبها الثابت
     *
     * @return array<string, array{mode: string, qr: bool, name: ?string, name_en: ?string}>
     */
    public static function config(?Branch $branch): array
    {
        $set = is_array($branch?->pos_seating) && $branch->pos_seating ? $branch->pos_seating : self::DEFAULT;
        $out = [];
        foreach (array_keys(self::TYPES) as $type) {
            if (! is_array($set[$type] ?? null)) {
                continue;
            }
            $c = $set[$type];
            $out[$type] = ['mode' => ($c['mode'] ?? 'list') === 'free' ? 'free' : 'list', 'qr' => (bool) ($c['qr'] ?? true),
                'name' => self::clean($c['name'] ?? null), 'name_en' => self::clean($c['name_en'] ?? null)];
        }

        return $out ?: ['table' => ['mode' => 'list', 'qr' => true, 'name' => null, 'name_en' => null]];
    }

    /** يُحفظ من نموذج الإعداد: types[] المفعّلة، وmode[type] وqr[type] وname[type] وname_en[type]، والإعداد الافتراضي = null */
    public static function normalize(array $types, array $modes, array $qr, array $names, array $namesEn): ?array
    {
        $out = [];
        foreach (array_keys(self::TYPES) as $type) {
            if (! in_array($type, $types, true)) {
                continue;
            }
            $out[$type] = array_filter(['mode' => ($modes[$type] ?? 'list') === 'free' ? 'free' : 'list', 'qr' => ! empty($qr[$type]),
                'name' => self::clean($names[$type] ?? null), 'name_en' => self::clean($namesEn[$type] ?? null)], fn ($v) => $v !== null);
        }

        return $out === ['table' => ['mode' => 'list', 'qr' => true]] ? null : ($out ?: null);
    }

    /** اسم الوحدة بلغة الواجهة: المخصص (وبالإنجليزية اسمه الإنجليزي إن وُجد)، وإلا «طاولة» أو «جلسة» أو «غرفة» */
    public static function unit(?Branch $branch, ?string $type): string
    {
        $type = isset(self::TYPES[$type]) ? $type : 'table';
        $c = self::config($branch)[$type] ?? [];
        $custom = app()->isLocale('ar') ? ($c['name'] ?? null) : (($c['name_en'] ?? null) ?: null);

        return $custom ?: __(self::TYPES[$type][1]);
    }

    /** اسم الطريقة جمعًا في الإعداد والشاشات */
    public static function plural(string $type): string
    {
        return __(self::TYPES[$type][0] ?? self::TYPES['table'][0]);
    }

    /** الطرق ذات القائمة المنظمة: وحداتها فقط تظهر في نقطة البيع والمنيو */
    public static function listTypes(?Branch $branch): array
    {
        return array_keys(array_filter(self::config($branch), fn ($c) => $c['mode'] === 'list'));
    }

    public static function enabled(?Branch $branch, ?string $type): bool
    {
        return isset(self::config($branch)[$type ?? '']);
    }

    public static function isFree(?Branch $branch, ?string $type): bool
    {
        return (self::config($branch)[$type ?? '']['mode'] ?? null) === 'free';
    }

    /** الطريقة تطبع رمز QR لوحداتها (الافتراضي نعم) */
    public static function qr(?Branch $branch, ?string $type): bool
    {
        return (bool) (self::config($branch)[$type ?: 'table']['qr'] ?? false);
    }

    /** لنقطة البيع والتطبيق: الطرق المفعّلة بأسمائها ونوع اختيارها */
    public static function payload(?Branch $branch): array
    {
        return collect(self::config($branch))->map(fn ($c, $type) => ['key' => $type, 'mode' => $c['mode'], 'unit' => self::unit($branch, $type), 'label' => self::plural($type)])->values()->all();
    }

    /** عنوان زر الاختيار: «اختر الطاولة»، أو «اختر الجلسة»، أو «اختر المكان» لأكثر من طريقة */
    public static function pickLabel(?Branch $branch): string
    {
        $cfg = self::config($branch);
        if (count($cfg) > 1) {
            return __('اختر المكان');
        }

        $type = array_key_first($cfg);
        $custom = app()->isLocale('ar') ? $cfg[$type]['name'] : ($cfg[$type]['name_en'] ?: null);

        return $custom ? __('اختر :unit', ['unit' => $custom]) : __(['table' => 'اختر الطاولة', 'session' => 'اختر الجلسة', 'room' => 'اختر الغرفة'][$type]);
    }

    /** «طاولة 7» من الإدخال الحر، والاسم الذي فيه اسم الوحدة يبقى كما هو («الجلسة الخارجية») */
    public static function freeName(?Branch $branch, ?string $type, string $label): string
    {
        $unit = self::unit($branch, $type);

        return preg_match('/^[\p{N}A-Za-z#\-\s]{1,8}$/u', $label) ? $unit.' '.$label : $label;
    }

    private static function clean(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, 30);
    }
}
