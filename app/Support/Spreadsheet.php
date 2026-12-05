<?php

namespace App\Support;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * قراءة جدول (CSV أو Excel xlsx) كصف عناوين + صفوف، وكتابة xlsx بسيط للقوالب — بدون مكتبات خارجية.
 * CSV: يكشف الفاصل (, ; tab) والترميز (UTF-8 أو Windows-1256 من إكسل العربي).
 */
class Spreadsheet
{
    public const MAX_ROWS = 5000;

    /** @return array{headers: list<string>, rows: list<list<string>>} */
    public static function read(string $path, string $name): array
    {
        $rows = self::raw($path, $name);
        if (! $rows) {
            throw new RuntimeException(__('الملف فارغ.'));
        }
        $headers = array_map(fn ($h) => trim((string) $h), array_shift($rows));
        while ($headers && end($headers) === '') {
            array_pop($headers);
        }
        if (! $headers) {
            throw new RuntimeException(__('يجب أن يحتوي الصف الأول على عناوين الأعمدة.'));
        }
        if (count($rows) > self::MAX_ROWS) {
            throw new RuntimeException(__('الحد :max صف في الملف الواحد — قسّم الملف.', ['max' => self::MAX_ROWS]));
        }
        $width = count($headers);
        $rows = array_map(fn ($r) => array_map(fn ($v) => trim((string) $v), array_slice(array_pad($r, $width, ''), 0, $width)), $rows);

        return ['headers' => $headers, 'rows' => $rows];
    }

    /**
     * صفوف الملف كما هي بلا الصفوف الفارغة ولا افتراض أن الأول عناوين (تقارير التسوية تبدأ جدولها بعد ترويسة، TAS-3089)
     *
     * @return list<list<string>>
     */
    public static function raw(string $path, string $name): array
    {
        $rows = match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'xlsx' => self::readXlsx($path),
            'csv', 'txt' => self::readCsv($path),
            default => throw new RuntimeException(__('صيغة الملف غير مدعومة — ارفع ملف Excel (xlsx) أو CSV.')),
        };

        return array_values(array_filter($rows, fn ($r) => implode('', array_map('trim', array_map('strval', $r))) !== ''));
    }

    private static function readCsv(string $path): array
    {
        $text = (string) file_get_contents($path);
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = (string) @iconv('WINDOWS-1256', 'UTF-8//IGNORE', $text);
        }
        $first = strtok($text, "\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $text);
        rewind($handle);
        $rows = [];
        while (($r = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            if ($r !== [null]) {
                $rows[] = $r;
            }
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    private static function readXlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException(__('ملف Excel تالف أو بصيغة قديمة (xls) — احفظه بصيغة xlsx أو CSV.'));
        }
        $xml = fn (string $file) => ($c = $zip->getFromName($file)) === false ? null : simplexml_load_string($c, 'SimpleXMLElement', LIBXML_NONET);

        $shared = [];
        if ($ss = $xml('xl/sharedStrings.xml')) {
            foreach ($ss->si as $si) {
                $shared[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        // أول ورقة في الملف حسب workbook.xml
        $sheet = 'xl/worksheets/sheet1.xml';
        $wb = $xml('xl/workbook.xml');
        $rels = $xml('xl/_rels/workbook.xml.rels');
        if ($wb && $rels && isset($wb->sheets->sheet[0])) {
            $rid = (string) $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            foreach ($rels->Relationship as $rel) {
                if ((string) $rel['Id'] === $rid) {
                    $target = ltrim((string) $rel['Target'], '/');
                    $sheet = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }
        $ws = $xml($sheet);
        $zip->close();
        if (! $ws) {
            throw new RuntimeException(__('لم يُعثر على ورقة بيانات في ملف Excel.'));
        }
        $rows = [];
        foreach ($ws->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $col = self::columnIndex(preg_replace('/\d+/', '', (string) $c['r']) ?: 'A');
                $type = (string) $c['t'];
                $v = match ($type) {
                    's' => $shared[(int) $c->v] ?? '',
                    'inlineStr' => isset($c->is->t) ? (string) $c->is->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($c->is->r, false))),
                    'b' => (string) $c->v === '1' ? '1' : '0',
                    default => (string) $c->v,
                };
                // الأرقام العشرية من إكسل (0.1+0.2) تنقرأ بدقة 10 خانات
                if ($type === '' && is_numeric($v) && str_contains($v, '.')) {
                    $v = rtrim(rtrim(number_format((float) $v, 10, '.', ''), '0'), '.');
                }
                $cells[$col] = $v;
            }
            if ($cells) {
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $i => $v) {
                    $line[$i] = $v;
                }
                $rows[] = $line;
            }
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }

        return $rows;
    }

    private static function columnIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }

    private static function columnLetters(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    /** ملف xlsx من صف عناوين وصفوف (نصوص inline، الورقة من اليمين لليسار والعناوين عريضة) */
    public static function xlsx(array $headers, array $rows, string $sheetName = 'Sheet1'): string
    {
        $esc = fn ($v) => htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $cell = function ($v, int $col, int $row, bool $bold = false) use ($esc) {
            $ref = self::columnLetters($col).$row;
            if (! $bold && is_numeric($v) && ! preg_match('/^0\d/', (string) $v) && strlen((string) $v) < 13) {
                return '<c r="'.$ref.'"><v>'.$v.'</v></c>';
            }

            return '<c r="'.$ref.'" t="inlineStr"'.($bold ? ' s="1"' : '').'><is><t xml:space="preserve">'.$esc($v).'</t></is></c>';
        };
        $data = '';
        foreach ([$headers, ...$rows] as $r => $line) {
            $data .= '<row r="'.($r + 1).'">';
            foreach (array_values($line) as $c => $v) {
                if ($v !== null && $v !== '') {
                    $data .= $cell($v, $c, $r + 1, $r === 0);
                }
            }
            $data .= '</row>';
        }
        // عرض كل عمود حسب أطول قيمة فيه (أول 500 صف)
        $cols = '';
        foreach (array_keys(array_values($headers)) as $c) {
            $len = 6;
            foreach (array_slice([$headers, ...$rows], 0, 500) as $line) {
                $len = max($len, mb_strlen((string) (array_values($line)[$c] ?? '')));
            }
            $cols .= '<col min="'.($c + 1).'" max="'.($c + 1).'" width="'.min(60, $len + 3).'" customWidth="1"/>';
        }
        $cols = '<cols>'.($cols ?: '<col min="1" max="1" width="20" customWidth="1"/>').'</cols>';
        $files = [
            '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="'.$esc(mb_substr($sheetName, 0, 31)).'" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'xl/styles.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf fontId="0"/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView rightToLeft="1" workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'.$cols.'<sheetData>'.$data.'</sheetData></worksheet>',
        ];
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($files as $file => $content) {
            $zip->addFromString($file, $content);
        }
        $zip->close();
        $bin = (string) file_get_contents($tmp);
        @unlink($tmp);

        return $bin;
    }

    /**
     * تنزيل جدول كملف Excel ‏(xlsx، الافتراضي) أو CSV بـ BOM عشان العربي يفتح صح.
     * $name بدون امتداد.
     */
    public static function download(string $name, array $headers, iterable $rows, string $format = 'xlsx', string $sheet = 'Sheet1'): Response
    {
        $rows = array_map(fn ($r) => array_values((array) $r), is_array($rows) ? $rows : iterator_to_array($rows, false));
        if ($format === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers);
                foreach ($rows as $r) {
                    fputcsv($out, $r);
                }
                fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response(self::xlsx($headers, $rows, $sheet), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'.xlsx"',
        ]);
    }

    /** صيغة التصدير من ?export= (xlsx أو csv)، وnull لو مش طلب تصدير */
    public static function format(?string $v): ?string
    {
        return in_array($v, ['xlsx', 'csv'], true) ? $v : null;
    }
}
