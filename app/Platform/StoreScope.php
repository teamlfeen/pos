<?php

namespace App\Platform;

use App\Models\Establishment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * نطاق المتاجر في لوحة المنصة (TAS-3877): الإنتاج (المتاجر الحقيقية) أو التجربة (المنشآت التجريبية وروابط المعاينة وحسابات العرض، is_demo) أو الكل.
 * يختاره المشرف من القائمة المنسدلة بجوار «المتاجر» ويُحفظ في جهازه، ويُطبّق على قائمة المتاجر وأرقام النظرة العامة
 * وعدادات «يحتاج إجراء» والقوائم المرتبطة بالمتاجر (المدفوعات، وطلبات الخدمات، ورصيد الخدمات، ومدفوعات المتاجر).
 */
class StoreScope
{
    public const COOKIE = 'admin_store_scope';

    /** [المفتاح => [التسمية، الوصف]] بترتيب القائمة، والأول الافتراضي */
    public const OPTIONS = [
        'live' => ['الإنتاج', 'المتاجر الحقيقية'],
        'demo' => ['التجربة', 'المنشآت التجريبية وروابط المعاينة'],
        'all' => ['كل المتاجر', 'الإنتاج والتجربة معًا'],
    ];

    public static function current(): string
    {
        $value = request()->cookie(self::COOKIE);

        return is_string($value) && isset(self::OPTIONS[$value]) ? $value : 'live';
    }

    public static function label(?string $scope = null): string
    {
        return self::OPTIONS[$scope ?? self::current()][0];
    }

    /**
     * يقصر الاستعلام على النطاق: بلا علاقة على جدول المنشآت نفسه، ومع علاقة (establishment) على السجلات التابعة لمتجر.
     * النطاق «الكل» لا يغيّر الاستعلام.
     */
    public static function apply(Builder|Relation $query, ?string $relation = null, ?string $scope = null): Builder|Relation
    {
        $scope ??= self::current();
        if ($scope === 'all') {
            return $query;
        }
        if (! $relation) {
            return $query->where('is_demo', $scope === 'demo');
        }

        // الإنتاج = كل ما ليس تجريبيًا، فلا يختفي سجل بلا متجر مرتبط
        return $scope === 'demo'
            ? $query->whereHas($relation, fn ($e) => $e->where('is_demo', true))
            : $query->whereDoesntHave($relation, fn ($e) => $e->where('is_demo', true));
    }

    /** عدد المتاجر في كل نطاق، للقائمة المنسدلة */
    public static function counts(): array
    {
        $attrs = request()->attributes;
        if (! $attrs->has('admin_store_scope_counts')) {
            $demo = Establishment::where('is_demo', true)->count();
            $all = Establishment::count();
            $attrs->set('admin_store_scope_counts', ['live' => $all - $demo, 'demo' => $demo, 'all' => $all]);
        }

        return $attrs->get('admin_store_scope_counts');
    }
}
