<?php

namespace App\Reports\Sales;

/** المبيعات حسب الصنف الأب: كل متغيرات الصنف (الألوان والمقاسات…) في سطر واحد مع الأعلى مبيعاً منها */
class SalesByProductGroup extends SalesByProduct
{
    protected bool $byGroup = true;

    public static function key(): string { return 'sales-by-product-group'; }

    public static function title(): string { return 'المبيعات حسب الصنف الأب'; }

    public static function description(): string { return 'المتغيرات (لون، مقاس…) مجمّعة تحت صنفها: الكمية والمبيعات والربح والمتغير الأعلى مبيعاً.'; }

    public function filters(): array { return ['range', 'branch', 'department', 'cashier', 'category']; }
}
