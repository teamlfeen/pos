<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Establishment;

/**
 * ثيمات جاهزة للمتجر الإلكتروني حسب النشاط (TAS-4277): نقطة بداية يطبّقها المحرر على نسخة العمل،
 * فيعدّل التاجر عليها ثم يحفظها باسم. كل قيمة هنا من قوائم StoreLook وOnlineStore، ويُطبّعها الخادم عند الحفظ كأي إدخال.
 * for = قطاعات ActivityCatalog التي يُقترح لها القالب أولًا.
 */
class StorePresets
{
    public const ALL = [
        'cafe' => ['name' => 'قهوة دافئة', 'for' => ['food_service', 'food'],
            'brand' => ['primary' => '#5b3a24', 'secondary' => '#c08a3e', 'primary_dark' => '#e0b88f', 'secondary_dark' => '#f0c36d'],
            'style' => ['font' => 'cairo', 'font_head' => 'naskh', 'weight' => '700', 'radius' => 'lg', 'shadow' => 'soft', 'space' => 'normal', 'gradient' => 'page', 'bg' => '#f7f1ea', 'bg_dark' => '#14100c', 'reveal' => 'rise', 'motion' => 'normal', 'heading' => 'lg', 'head_align' => 'start'],
            'header' => ['bg' => '#f7f1ea', 'fg' => '#3b2416', 'bg_dark' => '#1c1611', 'fg_dark' => '#f3e6d8'],
            'card' => ['ratio' => 'square', 'radius' => 'lg', 'frame' => 'none', 'shadow' => 'hover', 'cart' => 'icon', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'pill', 'fit' => 'cover'],
            'nav' => ['style' => 'glass']],
        'restaurant' => ['name' => 'مطعم جريء', 'for' => ['food_service'],
            'brand' => ['primary' => '#b91c1c', 'secondary' => '#f59e0b', 'primary_dark' => '#f87171', 'secondary_dark' => '#fbbf24'],
            'style' => ['font' => 'cairo', 'font_head' => null, 'weight' => '900', 'radius' => 'md', 'shadow' => 'deep', 'space' => 'compact', 'gradient' => 'buttons', 'bg' => '#fffaf5', 'bg_dark' => '#120909', 'reveal' => 'zoom', 'motion' => 'strong', 'heading' => 'xl', 'head_align' => 'start'],
            'header' => ['bg' => '#b91c1c', 'fg' => '#ffffff', 'bg_dark' => '#1f0d0d', 'fg_dark' => '#fde8e8'],
            'card' => ['ratio' => 'landscape', 'radius' => 'md', 'frame' => 'shadow', 'shadow' => 'always', 'cart' => 'below', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'rounded', 'fit' => 'cover'],
            'nav' => ['style' => 'docked']],
        'fashion' => ['name' => 'أزياء راقية', 'for' => ['fashion', 'gifts'],
            'brand' => ['primary' => '#111111', 'secondary' => '#b08d57', 'primary_dark' => '#f5f5f4', 'secondary_dark' => '#d6b47a'],
            'style' => ['font' => 'system', 'font_head' => 'naskh', 'weight' => '500', 'radius' => 'none', 'shadow' => 'none', 'space' => 'airy', 'gradient' => 'off', 'bg' => '#ffffff', 'bg_dark' => '#0b0b0b', 'reveal' => 'fade', 'motion' => 'soft', 'heading' => 'xl', 'head_align' => 'center'],
            'header' => ['bg' => '#ffffff', 'fg' => '#111111', 'bg_dark' => '#0b0b0b', 'fg_dark' => '#f5f5f4'],
            'card' => ['ratio' => 'portrait', 'radius' => 'none', 'frame' => 'none', 'shadow' => 'none', 'cart' => 'image', 'align' => 'center', 'btn' => 'outline', 'btn_shape' => 'square', 'fit' => 'cover'],
            'nav' => ['style' => 'docked']],
        'tech' => ['name' => 'تقني حديث', 'for' => ['electronics', 'stationery'],
            'brand' => ['primary' => '#1d4ed8', 'secondary' => '#06b6d4', 'primary_dark' => '#60a5fa', 'secondary_dark' => '#22d3ee'],
            'style' => ['font' => 'system', 'font_head' => null, 'weight' => '700', 'radius' => 'md', 'shadow' => 'deep', 'space' => 'normal', 'gradient' => 'both', 'bg' => '#f4f7fb', 'bg_dark' => '#070b14', 'reveal' => 'rise', 'motion' => 'normal', 'heading' => 'lg', 'head_align' => 'start'],
            'header' => ['bg' => '#0b1220', 'fg' => '#ffffff', 'bg_dark' => '#0b1220', 'fg_dark' => '#e2e8f0'],
            'card' => ['ratio' => 'square', 'radius' => 'md', 'frame' => 'line', 'shadow' => 'hover', 'cart' => 'below', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'rounded', 'fit' => 'contain'],
            'nav' => ['style' => 'docked']],
        'fresh' => ['name' => 'طازج', 'for' => ['food', 'general', 'pets_agri'],
            'brand' => ['primary' => '#15803d', 'secondary' => '#ea580c', 'primary_dark' => '#4ade80', 'secondary_dark' => '#fb923c'],
            'style' => ['font' => 'cairo', 'font_head' => null, 'weight' => '900', 'radius' => 'pill', 'shadow' => 'soft', 'space' => 'compact', 'gradient' => 'off', 'bg' => '#f5faf5', 'bg_dark' => '#07120b', 'reveal' => 'rise', 'motion' => 'soft', 'heading' => 'md', 'head_align' => 'start'],
            'header' => ['bg' => '#ffffff', 'fg' => '#14532d', 'bg_dark' => '#0c1a11', 'fg_dark' => '#dcfce7'],
            'card' => ['ratio' => 'square', 'radius' => 'lg', 'frame' => 'line', 'shadow' => 'none', 'cart' => 'below', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'pill', 'fit' => 'contain'],
            'nav' => ['style' => 'docked']],
        'beauty' => ['name' => 'ناعم ووردي', 'for' => ['beauty', 'gifts'],
            'brand' => ['primary' => '#9d4b6a', 'secondary' => '#c9a227', 'primary_dark' => '#f0a8c4', 'secondary_dark' => '#e6c75a'],
            'style' => ['font' => 'cairo', 'font_head' => 'naskh', 'weight' => '700', 'radius' => 'pill', 'shadow' => 'soft', 'space' => 'airy', 'gradient' => 'both', 'bg' => '#fdf6f8', 'bg_dark' => '#150c10', 'reveal' => 'fade', 'motion' => 'normal', 'heading' => 'lg', 'head_align' => 'center'],
            'header' => ['bg' => '#fdf6f8', 'fg' => '#6b2e47', 'bg_dark' => '#1e1117', 'fg_dark' => '#fbe4ee'],
            'card' => ['ratio' => 'portrait', 'radius' => 'lg', 'frame' => 'shadow', 'shadow' => 'hover', 'cart' => 'icon', 'align' => 'center', 'btn' => 'solid', 'btn_shape' => 'pill', 'fit' => 'cover'],
            'nav' => ['style' => 'glass']],
        'motors' => ['name' => 'فخامة داكنة', 'for' => ['automotive', 'home', 'building', 'rental'],
            'brand' => ['primary' => '#d97706', 'secondary' => '#0f172a', 'primary_dark' => '#f59e0b', 'secondary_dark' => '#fcd34d'],
            'style' => ['font' => 'arial', 'font_head' => null, 'weight' => '900', 'radius' => 'sm', 'shadow' => 'deep', 'space' => 'normal', 'gradient' => 'off', 'bg' => '#f4f4f5', 'bg_dark' => '#09090b', 'reveal' => 'zoom', 'motion' => 'normal', 'heading' => 'xl', 'head_align' => 'start'],
            'header' => ['bg' => '#09090b', 'fg' => '#fafafa', 'bg_dark' => '#09090b', 'fg_dark' => '#fafafa'],
            'card' => ['ratio' => 'landscape', 'radius' => 'none', 'frame' => 'line', 'shadow' => 'hover', 'cart' => 'below', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'square', 'fit' => 'cover'],
            'nav' => ['style' => 'docked']],
        'sport' => ['name' => 'رياضي نشيط', 'for' => ['sports', 'fitness'],
            'brand' => ['primary' => '#4f46e5', 'secondary' => '#f97316', 'primary_dark' => '#a5b4fc', 'secondary_dark' => '#fdba74'],
            'style' => ['font' => 'system', 'font_head' => null, 'weight' => '900', 'radius' => 'lg', 'shadow' => 'deep', 'space' => 'compact', 'gradient' => 'buttons', 'bg' => '#f6f6fd', 'bg_dark' => '#0b0a17', 'reveal' => 'rise', 'motion' => 'strong', 'heading' => 'xl', 'head_align' => 'start'],
            'header' => ['bg' => '#ffffff', 'fg' => '#1e1b4b', 'bg_dark' => '#12102a', 'fg_dark' => '#e0e7ff'],
            'card' => ['ratio' => 'square', 'radius' => 'lg', 'frame' => 'shadow', 'shadow' => 'always', 'cart' => 'image', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'rounded', 'fit' => 'cover'],
            'nav' => ['style' => 'glass']],
        'minimal' => ['name' => 'بسيط بالأبيض والأسود', 'for' => [],
            'brand' => ['primary' => '#09090b', 'secondary' => '#52525b', 'primary_dark' => '#fafafa', 'secondary_dark' => '#a1a1aa'],
            'style' => ['font' => 'cairo', 'font_head' => null, 'weight' => 'auto', 'radius' => 'auto', 'shadow' => 'auto', 'space' => 'normal', 'gradient' => 'off', 'bg' => null, 'bg_dark' => null, 'reveal' => 'off', 'motion' => 'normal', 'heading' => 'md', 'head_align' => 'start'],
            'header' => ['bg' => null, 'fg' => null, 'bg_dark' => null, 'fg_dark' => null],
            'card' => ['ratio' => 'square', 'radius' => 'lg', 'frame' => 'line', 'shadow' => 'hover', 'cart' => 'below', 'align' => 'start', 'btn' => 'solid', 'btn_shape' => 'auto', 'fit' => 'contain'],
            'nav' => ['style' => 'docked']],
    ];

    /** قطاعات أنشطة المنشأة الفعّالة (الأساسي أولًا) */
    public static function sectors(?Establishment $est): array
    {
        return Activity::active($est)->sortByDesc('is_primary')->map(fn ($a) => ActivityCatalog::sectorOf($a->kind))->filter()->unique()->values()->all();
    }

    /** القوالب للمحرر: المقترحة لنشاط المنشأة أولًا، وأسماؤها بلغة الواجهة */
    public static function forEditor(?Establishment $est): array
    {
        $sectors = self::sectors($est);
        $rank = fn (array $p) => collect($p['for'])->map(fn ($s) => array_search($s, $sectors, true))->filter(fn ($i) => $i !== false)->min() ?? PHP_INT_MAX;

        return collect(self::ALL)->map(fn ($p, $k) => ['key' => $k, 'name' => __($p['name']), 'suggested' => $rank($p) !== PHP_INT_MAX, 'rank' => $rank($p)] + collect($p)->except(['name', 'for'])->all())
            ->sortBy('rank')->map(fn ($p) => collect($p)->except('rank')->all())->values()->all();
    }
}
