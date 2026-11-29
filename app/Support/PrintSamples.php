<?php

namespace App\Support;

use App\Models\Establishment;

/**
 * روابط معاينة قوالب الطباعة (صفحة /settings/print): [format => رابط مستند العيّنة] لكل نوع متاح للمستند.
 * العيّنة لا تُحفظ (SampleInvoice وSamples\SampleDocuments)، فالمعاينة متاحة قبل أول مستند حقيقي.
 */
class PrintSamples
{
    /** @return array{label: ?string, urls: array<string, string>} */
    public static function for(Establishment $est, string $doc): array
    {
        return ['label' => null, 'urls' => collect(PrintTemplates::formatsOf($doc))
            ->mapWithKeys(fn ($l, $f) => [(string) $f => route('print-templates.sample', [$doc, (string) $f])])->all()];
    }
}
