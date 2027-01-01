<?php

namespace App\Shipping;

use RuntimeException;

/** رفض أو تعذّر من شركة الشحن، ورسالته تُعرض للموظف */
class ShippingException extends RuntimeException
{
    /** رصيد حساب الشحن لدى الشركة لا يكفي (يُعالج بشحن المحفظة لا بتعديل الطلب) */
    public const WALLET = 402;
}
