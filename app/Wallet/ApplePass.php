<?php

namespace App\Wallet;

use App\Models\WalletPass;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use ZipArchive;

/**
 * Apple Wallet: ملف ‎.pkpass (storeCard) موقّع بشهادة Pass Type ID، وخدمة التحديث (webServiceURL)
 * التي يسأل عنها الجهاز بعد إشعار APNs فارغ يرسله push عند تغيّر الرصيد.
 */
class ApplePass
{
    public static function enabled(): bool
    {
        $c = config('wallet.apple');

        return filled($c['pass_type_id']) && filled($c['team_id']) && filled($c['certificate']) && is_file((string) $c['certificate'])
            && filled($c['wwdr']) && is_file((string) $c['wwdr']);
    }

    /** محتوى pass.json */
    public static function json(WalletPass $pass): array
    {
        $c = $pass->content();
        $colors = $pass->colors();
        $money = fn (float $v) => ['value' => $v, 'currencyCode' => 'SAR'];
        // بطاقة الهدية: الرصيد مرسوم في الشريط العلوي برمز الريال (Strip)، فلا حقل رئيسي فوقه
        $primary = $c['kind'] === 'gift'
            ? []
            : ($c['points'] !== null ? [['key' => 'points', 'label' => __('النقاط'), 'value' => $c['points'], 'changeMessage' => __('رصيد نقاطك الآن %@')]] : [['key' => 'code', 'label' => __('رقم العميل'), 'value' => $c['display_code']]]);
        $secondary = array_values(array_filter([
            ['key' => 'title', 'label' => __('البطاقة'), 'value' => $c['title']],
            $c['holder'] ? ['key' => 'holder', 'label' => $c['kind'] === 'gift' ? __('المستلم') : __('العميل'), 'value' => $c['holder']] : null,
            $c['points_value'] !== null ? ['key' => 'value', 'label' => __('قيمة النقاط'), ...$money($c['points_value'])] : null,
        ]));
        // حقل التاريخ مع dateStyle يجب أن يكون تاريخًا ووقتًا كاملين (ISO 8601)، وإلا رفض الآيفون البطاقة كلها
        $auxiliary = array_values(array_filter([
            $c['kind'] === 'gift' || $c['points'] !== null ? ['key' => 'number', 'label' => $c['kind'] === 'gift' ? __('رقم البطاقة') : __('رقم العميل'), 'value' => $c['display_code']] : null,
            $c['expires'] ? ['key' => 'expires', 'label' => __('صالحة حتى'), 'value' => $c['expires']->copy()->startOfDay()->toIso8601String(), 'dateStyle' => 'PKDateStyleMedium', 'timeStyle' => 'PKDateStyleNone', 'ignoresTimeZone' => true] : null,
            $c['status'] ? ['key' => 'status', 'label' => __('الحالة'), 'value' => $c['status']] : null,
        ]));
        $back = array_values(array_filter([
            $c['kind'] === 'gift' ? ['key' => 'balance', 'label' => __('الرصيد'), 'changeMessage' => __('رصيد البطاقة الآن %@'), ...$money($c['balance'])] : null,
            $c['message'] ? ['key' => 'message', 'label' => __('الرسالة'), 'value' => $c['message']] : null,
            ['key' => 'store', 'label' => __('المتجر'), 'value' => $c['store']],
            ['key' => 'link', 'label' => __('تفاصيل البطاقة'), 'value' => $pass->publicUrl()],
            ['key' => 'how', 'label' => __('طريقة الاستخدام'), 'value' => $c['kind'] === 'gift' ? __('اعرض الرمز عند الدفع ليُخصم المبلغ من رصيد البطاقة.') : __('اعرض الرمز عند الدفع لتُحتسب لك النقاط أو تستبدلها.')],
        ]));

        return array_filter([
            'formatVersion' => 1,
            'passTypeIdentifier' => config('wallet.apple.pass_type_id'),
            'teamIdentifier' => config('wallet.apple.team_id'),
            'serialNumber' => $pass->serial,
            'organizationName' => $c['store'],
            'description' => $c['title'].' — '.$c['store'],
            // اسم البراند حقل في رأس البطاقة (يمينها) لا logoText (يسارها بجانب الشعار)
            'backgroundColor' => self::rgb($colors['bg']),
            'foregroundColor' => self::rgb($colors['fg']),
            'labelColor' => self::rgb($colors['label']),
            'webServiceURL' => url('/api/wallet/apple'),
            'authenticationToken' => $pass->auth_token,
            'expirationDate' => $c['expires']?->copy()->endOfDay()->toIso8601String(),
            'voided' => $c['voided'] ?: null,
            'barcodes' => [['format' => 'PKBarcodeFormatQR', 'message' => $c['code'], 'messageEncoding' => 'iso-8859-1', 'altText' => $c['display_code']]],
            'storeCard' => ['headerFields' => [['key' => 'brand', 'label' => '', 'value' => $c['store'], 'textAlignment' => 'PKTextAlignmentRight']], 'primaryFields' => $primary, 'secondaryFields' => $secondary, 'auxiliaryFields' => $auxiliary, 'backFields' => $back],
        ], fn ($v) => $v !== null);
    }

    /** ملف ‎.pkpass: الملفات، وmanifest.json ببصمات SHA-1، وsignature (CMS منفصل بصيغة DER) */
    private static function rgb(string $hex): string
    {
        return 'rgb('.implode(',', array_map(fn ($i) => hexdec(substr($hex, $i, 2)), [1, 3, 5])).')';
    }

    public static function build(WalletPass $pass): string
    {
        if (! self::enabled()) {
            throw new RuntimeException('Apple Wallet is not configured.');
        }
        $files = ['pass.json' => json_encode(self::json($pass), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] + Images::apple($pass->establishment) + Strip::apple($pass->content());
        $manifest = json_encode(array_map('sha1', $files), JSON_UNESCAPED_SLASHES);
        $files['manifest.json'] = $manifest;
        $files['signature'] = self::sign($manifest);

        $zipPath = tempnam(sys_get_temp_dir(), 'pkpass');
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        foreach ($files as $name => $data) {
            $zip->addFromString($name, $data);
        }
        $zip->close();
        $out = (string) file_get_contents($zipPath);
        @unlink($zipPath);

        return $out;
    }

    /** إشعار فارغ لكل جهاز سجّل البطاقة، فيطلب الجهاز النسخة الجديدة. الرمز المرفوض (410) يُحذف */
    public static function push(WalletPass $pass): int
    {
        if (! self::enabled() || $pass->devices()->doesntExist()) {
            return 0;
        }
        [$cert, $key] = self::credentials();
        $pem = tempnam(sys_get_temp_dir(), 'apns');
        file_put_contents($pem, $cert.$key);
        $sent = 0;
        try {
            foreach ($pass->devices as $device) {
                $r = Http::withOptions(['cert' => $pem, 'version' => 2.0])->withHeaders(['apns-topic' => config('wallet.apple.pass_type_id')])
                    ->timeout(10)->withBody('{}', 'application/json')->post(rtrim(config('wallet.apple.push_url'), '/').'/3/device/'.$device->push_token);
                if ($r->status() === 410) {
                    $device->delete();
                } elseif ($r->successful()) {
                    $sent++;
                }
            }
        } finally {
            @unlink($pem);
        }

        return $sent;
    }

    private static function sign(string $manifest): string
    {
        [$cert, $key] = self::credentials();
        $dir = sys_get_temp_dir();
        [$in, $out] = [tempnam($dir, 'mf'), tempnam($dir, 'sig')];
        file_put_contents($in, $manifest);
        try {
            if (! openssl_cms_sign($in, $out, $cert, $key, [], OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, (string) config('wallet.apple.wwdr'))) {
                throw new RuntimeException('Apple Wallet signing failed: '.openssl_error_string());
            }

            return (string) file_get_contents($out);
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    /** الشهادة والمفتاح بصيغة PEM من ملف ‎.p12 أو PEM */
    private static function credentials(): array
    {
        $file = (string) config('wallet.apple.certificate');
        $password = (string) config('wallet.apple.password');
        $raw = (string) file_get_contents($file);
        if (str_contains($raw, '-----BEGIN')) {
            $key = openssl_pkey_get_private($raw, $password);
            if (! $key || ! openssl_pkey_export($key, $keyPem) || ! openssl_x509_export($raw, $certPem)) {
                throw new RuntimeException('Apple Wallet certificate (PEM) could not be read.');
            }

            return [$certPem, $keyPem];
        }
        if (! openssl_pkcs12_read($raw, $p12, $password)) {
            throw new RuntimeException('Apple Wallet certificate (.p12) could not be read: convert it to PEM (docs/WALLET.md).');
        }

        return [$p12['cert'], $p12['pkey']];
    }
}
