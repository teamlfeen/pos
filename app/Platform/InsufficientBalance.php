<?php

namespace App\Platform;

/** رصيد الخدمات (ومعه محفظة المدفوعات إن سُمح بها) لا يغطي المبلغ (TAS-3762) */
class InsufficientBalance extends \RuntimeException
{
    public function __construct(public readonly float $available, public readonly float $needed)
    {
        parent::__construct(__('الرصيد غير كافٍ: المتاح :available ريال والمطلوب :needed ريال. اشحن :short ريال على الأقل.', [
            'available' => number_format(max(0, $available), 2), 'needed' => number_format($needed, 2), 'short' => number_format(max(0, $needed - max(0, $available)), 2),
        ]));
    }

    public function shortfall(): float
    {
        return round(max(0, $this->needed - max(0, $this->available)), 2);
    }
}
