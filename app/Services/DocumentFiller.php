<?php

namespace App\Services;

use App\Models\Establishment;
use App\Models\FillDocument;
use App\Models\StorePayoutAccount;
use App\Models\User;
use App\Support\InvoicePdf;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Mpdf\Mpdf;

/**
 * تعبئة المستندات (TAS-4065): يُرفع ملف PDF أو صورة، وتُكتب الحقول فوق صفحاته في المتصفح، ثم يُدمج كل شيء في PDF
 * بخط Cairo العربي: صفحات الملف الأصلي كما هي (مستورد mPDF) أو صورها، والحقول نصوص حقيقية في مواضعها.
 * المواضع نسب 0–1 من عرض الصفحة وارتفاعها، وحجم الخط بالنقطة على مقاس الصفحة الحقيقي، فيطابق العرض الناتج.
 */
class DocumentFiller
{
    /** الصيغ المقبولة: PDF وصور الهاتف والماسح */
    public const MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    public const MAX_KB = 20480;

    public const MAX_PAGES = 100;

    /** ارتفاع السطر نسبةً إلى حجم الخط، وهو نفسه في المحرر */
    public const LINE = 1.5;

    /**
     * خطوط الكتابة (طلب حسن: Arial افتراضيًا): المفتاح ← [الاسم، ملف الحروف اللاتينية، ملف العربية] في public/fonts/doc.
     * Arimo وTinos مفتوحا الترخيص بمقاسات Arial وTimes New Roman نفسها، والعربية IBM Plex Sans Arabic وXB Riyaz (خطوط يقرأ mPDF جداول تشكيلها؛ Noto وAmiri لا). والمحرر يحمّل الملفات نفسها فيطابق PDF.
     */
    public const FONTS = [
        'arial' => ['Arial', 'arimo', 'plexarabic'],
        'times' => ['Times New Roman', 'tinos', 'xbriyaz'],
        'cairo' => ['Cairo', 'cairo', 'cairo'],
    ];

    /** النقطة بالملم */
    private const PT = 25.4 / 72;

    /** بيانات المنشأة التي تُربط بها الحقول: المفتاح ← التسمية */
    public const BINDS = [
        'name' => 'اسم المنشأة',
        'name_en' => 'اسم المنشأة بالإنجليزية',
        'brand' => 'الاسم التجاري',
        'cr_number' => 'رقم السجل التجاري',
        'vat_number' => 'الرقم الضريبي',
        'address' => 'العنوان الوطني',
        'city' => 'المدينة',
        'short_address' => 'العنوان المختصر',
        'postal_code' => 'الرمز البريدي',
        'phone' => 'الجوال',
        'email' => 'البريد الإلكتروني',
        'iban' => 'رقم الآيبان',
        'bank_name' => 'اسم البنك',
        'holder' => 'اسم صاحب الحساب',
        'signer' => 'اسم الموقّع',
        'today' => 'تاريخ اليوم',
    ];

    /** يحفظ الملف ويقرأ صفحاته: [kind, path, pages, raster] */
    public static function store(UploadedFile $file, int $estId): array
    {
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $kind = $ext === 'pdf' ? 'pdf' : 'image';
        $path = $file->storeAs('fill-documents/'.$estId, Str::random(32).'.'.($kind === 'pdf' ? 'pdf' : ($ext === 'png' ? 'png' : 'jpg')), 'local');
        [$pages, $raster] = self::inspect(Storage::disk('local')->path($path), $kind) ?? [null, false];

        return [$kind, $path, $pages, $raster];
    }

    /**
     * مقاس الصفحات بالملم. ملف PDF لا يقرأ المستورد المجاني بنيته (جدول إحالات مضغوط في PDF 1.5+) يُعلَّم raster:
     * يقرأ المتصفح عدد صفحاته ومقاسها برسمه، ويرفع صورها مرة واحدة، فيبقى أي ملف قابلًا للتعبئة. ويُرد null للملف التالف.
     *
     * @return array{0: list<array{w: float, h: float}>, 1: bool}|null
     */
    public static function inspect(string $abs, string $kind): ?array
    {
        if ($kind === 'image') {
            $size = @getimagesize($abs);
            if (! $size || ! $size[0] || ! $size[1]) {
                return null;
            }

            // الصورة صفحة بعرض A4 وارتفاع بنسبتها
            return [[['w' => 210.0, 'h' => round(210 * $size[1] / $size[0], 2)]], false];
        }
        $head = (string) @file_get_contents($abs, false, null, 0, 1024);
        if (! str_contains($head, '%PDF-')) {
            return null;
        }
        try {
            $mpdf = self::mpdf();
            $n = $mpdf->setSourceFile($abs);
            $pages = [];
            for ($i = 1; $i <= min($n, self::MAX_PAGES); $i++) {
                $s = $mpdf->getTemplateSize($mpdf->importPage($i));
                $pages[] = ['w' => round($s['width'], 2), 'h' => round($s['height'], 2)];
            }

            return [$pages, false];
        } catch (\Throwable) {
            return [[], true];
        }
    }

    /** القيم الحالية لبيانات المنشأة: المفتاح ← القيمة (الفارغ لا يُعرض) */
    public static function profile(Establishment $est, ?User $user = null): array
    {
        $a = $est->address ?? [];
        $payout = StorePayoutAccount::where('establishment_id', $est->id)->first();
        $branch = $est->branches()->whereNotNull('phone')->where('phone', '!=', '')->orderBy('id')->first();
        $owner = $est->users()->orderBy('id')->first();
        $address = trim(implode('، ', array_filter([
            trim(($a['building_number'] ?? '').' '.($a['street'] ?? '')),
            $a['district'] ?? null,
            trim(($a['city'] ?? '').' '.($a['postal_code'] ?? '').(filled($a['additional_number'] ?? null) ? '-'.$a['additional_number'] : '')),
        ], 'filled')));

        return array_filter([
            'name' => $est->name,
            'name_en' => $est->name_en,
            'brand' => $est->brand_name,
            'cr_number' => $est->cr_number,
            'vat_number' => $est->vat_number,
            'address' => $address,
            'city' => $a['city'] ?? null,
            'short_address' => $a['short_address'] ?? null,
            'postal_code' => $a['postal_code'] ?? null,
            'phone' => $branch?->phone ?? $owner?->phone ?? null,
            'email' => $owner?->email,
            'iban' => $payout?->iban,
            'bank_name' => $payout?->bank_name,
            'holder' => $payout?->holder,
            'signer' => $user?->name,
            'today' => now()->format('Y/m/d'),
        ], 'filled');
    }

    /**
     * الحقول المرسلة من المحرر بعد التحقق: الأنواع المعروفة، والمواضع داخل الصفحة، والقيم بحدودها.
     *
     * @return list<array<string, mixed>>
     */
    public static function clean(array $fields, int $pageCount): array
    {
        $out = [];
        foreach (array_slice(array_values($fields), 0, FillDocument::MAX_FIELDS) as $f) {
            if (! is_array($f) || ! isset(FillDocument::TYPES[$f['type'] ?? '']) || ! is_numeric($f['page'] ?? null)) {
                continue;
            }
            $page = (int) $f['page'];
            if ($page < 0 || $page >= $pageCount) {
                continue;
            }
            $num = fn ($k, $min, $max, $def) => is_numeric($f[$k] ?? null) ? round(max($min, min($max, (float) $f[$k])), 5) : $def;
            $w = $num('w', 0.01, 1, 0.3);
            $h = $num('h', 0.005, 1, 0.03);
            $value = $f['value'] ?? '';
            $value = match ($f['type']) {
                'check' => in_array($value, [true, 1, '1', 'true'], true) ? '1' : '',
                'sign' => is_string($value) && strlen($value) <= FillDocument::MAX_SIGN && preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $value) ? $value : '',
                default => mb_substr(is_scalar($value) ? (string) $value : '', 0, 2000),
            };
            $out[] = [
                'id' => preg_match('/^[a-z0-9]{1,16}$/i', (string) ($f['id'] ?? '')) ? (string) $f['id'] : Str::lower(Str::random(8)),
                'type' => $f['type'],
                'page' => $page,
                'x' => min($num('x', 0, 1, 0), 1 - $w),
                'y' => min($num('y', 0, 1, 0), 1 - $h),
                'w' => $w,
                'h' => $h,
                'size' => $num('size', 5, 48, 11),
                // الحقول المحفوظة قبل اختيار الخط كُتبت بـ Cairo
                'font' => isset(self::FONTS[$f['font'] ?? '']) ? $f['font'] : 'cairo',
                'align' => in_array($f['align'] ?? null, ['right', 'center', 'left'], true) ? $f['align'] : null,
                'bind' => isset(self::BINDS[$f['bind'] ?? '']) ? $f['bind'] : null,
                // عرض اختاره المستخدم بالسحب، فلا يتبع النص في المحرر
                'fixed' => in_array($f['type'], ['text', 'date'], true) && in_array($f['fixed'] ?? false, [true, 1, '1', 'true'], true),
                'value' => $value,
            ];
        }

        return $out;
    }

    /** نسخة جديدة من القالب: الملف نفسه منسوخًا، والحقول بقيمها، وما ربط ببيانات المنشأة يُحدَّث من بياناتها الحالية */
    public static function fromTemplate(FillDocument $template, User $user): FillDocument
    {
        $disk = Storage::disk('local');
        $path = 'fill-documents/'.$template->establishment_id.'/'.Str::random(32).'.'.pathinfo($template->path, PATHINFO_EXTENSION);
        $disk->copy($template->path, $path);
        $profile = self::profile($user->establishment, $user);
        $fields = array_map(fn ($f) => $f['bind'] && isset($profile[$f['bind']]) ? ['value' => $profile[$f['bind']]] + $f : $f, $template->fields ?? []);
        $doc = FillDocument::create([
            'establishment_id' => $template->establishment_id, 'title' => $template->title, 'template_id' => $template->id,
            'kind' => $template->kind, 'path' => $path, 'file_name' => $template->file_name, 'pages' => $template->pages,
            'raster' => $template->raster, 'fields' => $fields, 'created_by' => $user->id, 'updated_by' => $user->id,
        ]);
        foreach ($template->raster ? $disk->files($template->rasterDir()) : [] as $img) {
            $disk->copy($img, $doc->rasterDir().'/'.basename($img));
        }

        return $doc;
    }

    /** هل رُفعت صور كل الصفحات لملف مرسوم */
    public static function rasterReady(FillDocument $doc): bool
    {
        if (! $doc->raster) {
            return true;
        }
        $disk = Storage::disk('local');

        return count($doc->pages) > 0 && collect(range(1, count($doc->pages)))->every(fn ($n) => $disk->exists($doc->rasterDir()."/p{$n}.jpg"));
    }

    /** PDF المستند المعبأ */
    public static function render(FillDocument $doc): string
    {
        $disk = Storage::disk('local');
        $mpdf = self::mpdf();
        $mpdf->SetTitle($doc->title);
        $level = error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED);
        try {
            if ($doc->kind === 'pdf' && ! $doc->raster) {
                $mpdf->setSourceFile($disk->path($doc->path));
            }
            $byPage = collect($doc->fields ?? [])->groupBy('page');
            foreach ($doc->pages as $i => $p) {
                [$w, $h] = [(float) $p['w'], (float) $p['h']];
                $mpdf->AddPageByArray(['orientation' => $w > $h ? 'L' : 'P', 'sheet-size' => [$w, $h], 'margin-left' => 0, 'margin-right' => 0, 'margin-top' => 0, 'margin-bottom' => 0, 'margin-header' => 0, 'margin-footer' => 0]);
                if ($doc->kind === 'image') {
                    $mpdf->Image($disk->path($doc->path), 0, 0, $w, $h, '', '', true, false);
                } elseif ($doc->raster) {
                    $mpdf->Image($disk->path($doc->rasterDir().'/p'.($i + 1).'.jpg'), 0, 0, $w, $h, 'jpg', '', true, false);
                } else {
                    $mpdf->useTemplate($mpdf->importPage($i + 1), 0, 0, $w, $h);
                }
                foreach ($byPage->get($i, []) as $n => $f) {
                    self::field($mpdf, $f, $w, $h, $i.'_'.$n);
                }
            }

            return $mpdf->Output('', 'S');
        } finally {
            error_reporting($level);
        }
    }

    private static function field(Mpdf $mpdf, array $f, float $pw, float $ph, string $key): void
    {
        [$x, $y, $w, $h] = [$f['x'] * $pw, $f['y'] * $ph, $f['w'] * $pw, $f['h'] * $ph];
        $value = (string) ($f['value'] ?? '');
        if ($value === '') {
            return;
        }
        if ($f['type'] === 'check') {
            // علامة ✓ مرسومة بخطين داخل المربع (لا تعتمد على وجود الرمز في الخط)
            $s = min($w, $h);
            [$cx, $cy] = [$x + ($w - $s) / 2, $y + ($h - $s) / 2];
            $mpdf->SetDrawColor(0, 0, 0);
            $mpdf->SetLineWidth(max(0.25, $s * 0.11));
            $mpdf->Line($cx + $s * 0.18, $cy + $s * 0.55, $cx + $s * 0.42, $cy + $s * 0.78);
            $mpdf->Line($cx + $s * 0.42, $cy + $s * 0.78, $cx + $s * 0.84, $cy + $s * 0.24);

            return;
        }
        if ($f['type'] === 'sign') {
            $bin = base64_decode(substr($value, strpos($value, ',') + 1), true);
            if ($bin === false || ! @getimagesizefromstring($bin)) {
                return;
            }
            $mpdf->imageVars['sign'.$key] = $bin;
            // التوقيع داخل إطاره بنسبته
            [$iw, $ih] = getimagesizefromstring($bin);
            $scale = min($w / $iw, $h / $ih);
            $mpdf->Image('var:sign'.$key, $x + ($w - $iw * $scale) / 2, $y + ($h - $ih * $scale) / 2, $iw * $scale, $ih * $scale, 'png', '', true, false);

            return;
        }
        $rtl = (bool) preg_match('/\p{Arabic}/u', $value);
        $align = $f['align'] ?? ($rtl ? 'right' : 'left');
        $size = (float) $f['size'];
        // الحقل يتسع لنصه في المحرر حتى سطر إضافي، فلا يُقص شيء: الارتفاع يسع كل الأسطر المكتوبة
        $lines = max(1, substr_count($value, "\n") + 1);
        $h = max($h, $lines * $size * self::LINE * self::PT);
        [, $latin, $arabic] = self::FONTS[$f['font'] ?? 'cairo'] ?? self::FONTS['cairo'];
        $text = e($value);
        if ($latin !== $arabic) {
            // الكلمات العربية (وما بينها من مسافات) بخط العربية، والباقي بالخط اللاتيني، كما يفعل المتصفح بـ unicode-range
            $ar = '\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}'; // نطاق ملف العربية في app.css
            $text = preg_replace('/['.$ar.'](?:['.$ar.'\x{200C}-\x{200F} ]*['.$ar.'])?/u', '<span style="font-family:'.$arabic.'">$0</span>', $text);
        }
        $html = '<div style="font-family:'.$latin.';font-size:'.$size.'pt;line-height:'.self::LINE.';color:#000;text-align:'.$align.';direction:'.($rtl ? 'rtl' : 'ltr').'">'
            .nl2br($text).'</div>';
        $mpdf->WriteFixedPosHTML($html, $x, $y, $w, $h, 'visible');
    }

    private static function mpdf(): Mpdf
    {
        $config = InvoicePdf::config();
        $config['fontDir'][] = public_path('fonts/doc');
        $config['fontdata'] += [
            'arimo' => ['R' => 'arimo.ttf'],
            'tinos' => ['R' => 'tinos.ttf'],
            'plexarabic' => ['R' => 'plexarabic.ttf', 'useOTL' => 0xFF, 'useKashida' => 75],
        ];
        if (! is_dir($config['tempDir'])) {
            mkdir($config['tempDir'], 0775, true);
        }

        return new Mpdf(['format' => 'A4', 'margin_left' => 0, 'margin_right' => 0, 'margin_top' => 0, 'margin_bottom' => 0, 'margin_header' => 0, 'margin_footer' => 0, 'directionality' => 'ltr'] + $config);
    }
}
