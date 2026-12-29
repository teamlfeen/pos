<?php

namespace Tests\Feature;

use Tests\TestCase;

/** أنماط حقول تعبئة المستندات لا تتسرب إلى صفحات أخرى (BUG-5244) */
class FillDocumentStylesTest extends TestCase
{
    public function test_global_css_leaves_the_checkout_option_class_alone(): void
    {
        // .ff صنف خيارات إتمام الطلب في المتجر (الدفع والاستلام والشحن)، وتعريفه في الأنماط العامة بـ position:absolute كدّس الخيارات فوق بعضها
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertDoesNotMatchRegularExpression('/(?<![\w-])\.ff(?![\w-])/', $css);
        $this->assertStringContainsString('.fill-f {', $css);

        $js = file_get_contents(resource_path('js/fill-document.js'));
        $this->assertDoesNotMatchRegularExpression('/[\'"`. ]ff(-[a-z]+)?[\'"` ,)]/', $js);
        $this->assertStringContainsString('ff co-option', file_get_contents(resource_path('views/store/checkout.blade.php')));
    }
}
