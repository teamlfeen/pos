<?php

namespace App\Integrations\Stores;

use App\Models\StoreIntegration;

/** مزود يقرأ منه النظام منتجات المتجر نفسها (TAS-3771): الاسم والرمز والأسعار والكمية والصور والتصنيف والوصف */
interface ProductSource
{
    /**
     * صفحة من منتجات المتجر بحقول قالب الاستيراد (DataImporter::FIELDS['products']).
     *
     * @return array{items: list<array<string, string>>, pages: int}
     */
    public function products(StoreIntegration $integration, int $page): array;
}
