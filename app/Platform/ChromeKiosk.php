<?php

namespace App\Platform;

use RuntimeException;
use ZipArchive;

/**
 * الطباعة المباشرة من Chrome بلا تطبيق سطح المكتب (TAS-3278): المتصفح لا يسمح لموقع بالطباعة دون نافذة،
 * إلا إذا شُغّل بالخيار ‎--kiosk-printing فيطبع على الطابعة الافتراضية مباشرة. هذا الملف يُشغَّل مرة واحدة على جهاز الكاشير
 * فينشئ اختصار «LFEEN POS» يفتح نقطة البيع في Chrome (أو Edge) بهذا الخيار وبملف تعريف مستقل، فلا يتأثر Chrome
 * الشخصي ولا يُتجاهل الخيار إن كان Chrome مفتوحًا. وملف التعريف يبدأ بإلغاء «الرؤوس والتذييلات» فلا يُطبع التاريخ فوق الإيصال.
 */
class ChromeKiosk
{
    public const NAME = 'LFEEN POS';

    public const FLAGS = '--kiosk-printing --no-first-run --no-default-browser-check';

    /** الإعدادات الأولى لملف التعريف: إعدادات الطباعة المحفوظة بلا رؤوس وتذييلات وبخلفيات CSS */
    public static function preferences(): string
    {
        $state = json_encode(['version' => 2, 'isHeaderFooterEnabled' => false, 'isCssBackgroundEnabled' => true]);

        return json_encode(['printing' => ['print_preview_sticky_settings' => ['appState' => $state]], 'browser' => ['has_seen_welcome_page' => true]], JSON_UNESCAPED_SLASHES);
    }

    /** اسم الملف ومحتواه لنظام الجهاز */
    public static function file(string $platform, string $url): array
    {
        return $platform === 'darwin'
            ? ['LFEEN-POS-Chrome.zip', self::macZip($url)]
            : ['LFEEN-POS-Chrome.bat', self::windows($url)];
    }

    /** ويندوز: ملف bat يشغّل نص PowerShell المكتوب بعده (بلا أي تثبيت)، والاختصار على سطح المكتب وقائمة ابدأ */
    public static function windows(string $url): string
    {
        $q = fn (string $s) => "'".str_replace("'", "''", $s)."'";
        $ps = [
            '$ErrorActionPreference = \'Stop\'',
            '$url = '.$q($url),
            '$name = '.$q(self::NAME),
            '$exe = @("$env:ProgramFiles\Google\Chrome\Application\chrome.exe", "${env:ProgramFiles(x86)}\Google\Chrome\Application\chrome.exe", "$env:LOCALAPPDATA\Google\Chrome\Application\chrome.exe", "${env:ProgramFiles(x86)}\Microsoft\Edge\Application\msedge.exe", "$env:ProgramFiles\Microsoft\Edge\Application\msedge.exe") | Where-Object { $_ -and (Test-Path -LiteralPath $_) } | Select-Object -First 1',
            'if (-not $exe) { Write-Host \'Google Chrome was not found. Install it from https://www.google.com/chrome then run this file again.\'; exit 1 }',
            '$dir = Join-Path $env:LOCALAPPDATA \'LFEEN\Chrome\'',
            '$pref = Join-Path $dir \'Default\Preferences\'',
            'if (-not (Test-Path -LiteralPath $pref)) { New-Item -ItemType Directory -Force -Path (Split-Path $pref) | Out-Null; Set-Content -LiteralPath $pref -Value '.$q(self::preferences()).' -Encoding ASCII }',
            '$arguments = "'.self::FLAGS.' --user-data-dir=`"$dir`" `"$url`""',
            '$shell = New-Object -ComObject WScript.Shell',
            'foreach ($folder in @([Environment]::GetFolderPath(\'Desktop\'), [Environment]::GetFolderPath(\'Programs\'))) {',
            '    $lnk = $shell.CreateShortcut((Join-Path $folder "$name.lnk"))',
            '    $lnk.TargetPath = $exe; $lnk.Arguments = $arguments; $lnk.IconLocation = "$exe,0"; $lnk.Description = \'LFEEN System - direct printing\'',
            '    $lnk.Save()',
            '}',
            'Write-Host "Done. Open ""$name"" from the desktop: receipts print directly to the default printer."',
            'Start-Process -FilePath $exe -ArgumentList $arguments',
        ];

        // السطر الثاني يقرأ الملف نفسه ويشغّل ما بعد العلامة الثانية؛ cmd لا يصل إلى ما بعد exit
        return implode("\r\n", [
            '@echo off',
            'powershell -NoProfile -ExecutionPolicy Bypass -Command "$s = (Get-Content -LiteralPath \'%~f0\' -Raw -Encoding UTF8) -split \'::PS::\'; Invoke-Expression $s[2]"',
            'pause',
            'exit /b',
            '::PS::',
            ...$ps,
        ])."\r\n";
    }

    /** ماك: سكربت command يفتح نقطة البيع، وينسخ نفسه إلى سطح المكتب أول مرة ليُفتح منه كل يوم */
    public static function mac(string $url): string
    {
        $q = fn (string $s) => "'".str_replace("'", "'\\''", $s)."'";

        return implode("\n", [
            '#!/bin/bash',
            '# LFEEN System - point of sale in Chrome with direct printing (no print dialog)',
            'URL='.$q($url),
            'APP=""',
            'for a in "/Applications/Google Chrome.app" "$HOME/Applications/Google Chrome.app" "/Applications/Microsoft Edge.app"; do [ -d "$a" ] && APP="$a" && break; done',
            'if [ -z "$APP" ]; then echo "Google Chrome was not found. Install it from https://www.google.com/chrome then open this file again."; read -r; exit 1; fi',
            'DIR="$HOME/Library/Application Support/LFEEN/Chrome"',
            'if [ ! -f "$DIR/Default/Preferences" ]; then mkdir -p "$DIR/Default"; printf \'%s\' '.$q(self::preferences()).' > "$DIR/Default/Preferences"; fi',
            'SELF="$(cd "$(dirname "$0")" && pwd)/$(basename "$0")"',
            'DEST="$HOME/Desktop/'.self::NAME.'.command"',
            '[ "$SELF" != "$DEST" ] && [ ! -f "$DEST" ] && cp "$SELF" "$DEST" && chmod +x "$DEST"',
            'open -na "$APP" --args '.self::FLAGS.' --user-data-dir="$DIR" "$URL"',
            'exit 0',
        ])."\n";
    }

    /** الملف داخل zip بصلاحية التشغيل (يُفك تلقائيًا في Safari ويبقى قابلًا للتشغيل) */
    public static function macZip(string $url): string
    {
        $path = tempnam(sys_get_temp_dir(), 'kiosk');
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('zip');
        }
        $entry = self::NAME.'.command';
        $zip->addFromString($entry, self::mac($url));
        $zip->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, (0100755 & 0xFFFF) << 16);
        $zip->close();
        $data = file_get_contents($path);
        @unlink($path);

        return $data;
    }
}
