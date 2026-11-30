<?php

namespace App\Shipping;

use RuntimeException;

/** رفض أو تعذّر من شركة الشحن، ورسالته تُعرض للموظف */
class ShippingException extends RuntimeException {}
