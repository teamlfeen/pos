<?php

namespace App\Wallet;

use App\Models\WalletPass;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Wallet: رابط «الحفظ في Google Wallet» (JWT موقّع بمفتاح حساب الخدمة يحمل الفئة والبطاقة معًا)،
 * وتحديث البطاقة المحفوظة بطلب PATCH عند تغيّر الرصيد. الفئة لكل منشأة ونوع: <issuer>.est<id>-gift|member.
 */
class GoogleWallet
{
    public static function enabled(): bool
    {
        return filled(config('wallet.google.issuer_id')) && self::account() !== null;
    }

    public static function saveUrl(WalletPass $pass): string
    {
        $account = self::account() ?? throw new RuntimeException('Google Wallet is not configured.');
        $type = self::type($pass);
        $jwt = self::jwt([
            'iss' => $account['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(),
            'origins' => [rtrim(config('app.url'), '/')],
            'payload' => [$type.'Classes' => [self::classBody($pass)], $type.'Objects' => [self::objectBody($pass)]],
        ], $account['private_key']);
        if (! $pass->google_issued_at) {
            $pass->forceFill(['google_issued_at' => now()])->saveQuietly();
        }

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }

    /** تحديث البطاقة المحفوظة (404 = لم يحفظها صاحبها بعد، فلا شيء) */
    public static function update(WalletPass $pass): bool
    {
        if (! self::enabled() || ! $pass->google_issued_at) {
            return false;
        }
        $type = self::type($pass);
        $r = Http::withToken(self::token())->timeout(10)
            ->patch(config('wallet.google.api_url')."/{$type}Object/".self::objectId($pass), self::objectBody($pass));

        return $r->successful();
    }

    /** تحديث فئة البطاقات بعد تغيير التصميم (الألوان والعنوان والشعار والشريط) — 404 = لم تُحفظ أي بطاقة بعد */
    public static function updateClass(WalletPass $pass): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $type = self::type($pass);
        $r = Http::withToken(self::token())->timeout(10)
            ->patch(config('wallet.google.api_url')."/{$type}Class/".self::classId($pass), self::classBody($pass));

        return $r->successful();
    }

    public static function objectId(WalletPass $pass): string
    {
        return config('wallet.google.issuer_id').'.'.$pass->kind.'-'.$pass->serial;
    }

    private static function type(WalletPass $pass): string
    {
        return $pass->kind === 'gift' ? 'giftCard' : 'loyalty';
    }

    private static function classId(WalletPass $pass): string
    {
        return config('wallet.google.issuer_id').'.est'.$pass->establishment_id.'-'.$pass->kind;
    }

    public static function classBody(WalletPass $pass): array
    {
        $c = $pass->content();
        $logo = ['sourceUri' => ['uri' => route('wallet.logo', [$pass->serial, 'v' => $pass->designVersion()])], 'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => $c['store']]]];
        $body = ['id' => self::classId($pass), 'issuerName' => $c['brand'] ?? $c['store'], 'reviewStatus' => 'UNDER_REVIEW', 'hexBackgroundColor' => $pass->colors()['bg'], 'programLogo' => $logo];
        // الشريط (نقش أو صورة التاجر) صورة عريضة أسفل البطاقة، والرابط يتغير مع التصميم فيُجلب من جديد
        if ($pass->kind === 'member' && ($pass->design()['strip'] ?? 'none') !== 'none') {
            $body['heroImage'] = ['sourceUri' => ['uri' => route('wallet.strip', [$pass->serial, 'v' => $pass->designVersion()])],
                'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => $c['title']]]];
        }

        if ($pass->kind === 'discount') {
            return $body + ['programName' => $c['store'], 'accountIdLabel' => __('رقم البطاقة'), 'accountNameLabel' => __('حامل البطاقة')];
        }

        return $pass->kind === 'gift'
            ? $body + ['merchantName' => $c['store'], 'cardNumberLabel' => __('رقم البطاقة')]
            : $body + ['programName' => $c['title'], 'accountIdLabel' => CardDesign::label($pass->design(), 'code'), 'accountNameLabel' => CardDesign::label($pass->design(), 'name')];
    }

    public static function objectBody(WalletPass $pass): array
    {
        $c = $pass->content();
        $body = [
            'id' => self::objectId($pass), 'classId' => self::classId($pass),
            'state' => $c['voided'] ? ($c['expires']?->isPast() ? 'EXPIRED' : 'INACTIVE') : 'ACTIVE',
            'linksModuleData' => ['uris' => [['uri' => $pass->publicUrl(), 'description' => __('تفاصيل البطاقة'), 'id' => 'details']]],
        ];
        // الرمز من تصميم بطاقة العميل: QR أو Code 128 أو بلا رمز، ونص تحته
        $type = ['qr' => 'QR_CODE', 'code128' => 'CODE_128'][$c['barcode'] ?? 'qr'] ?? null;
        if ($type) {
            $alt = array_key_exists('barcode_text', $c) ? $c['barcode_text'] : $c['display_code'];
            $body['barcode'] = array_filter(['type' => $type, 'value' => $c['code'], 'alternateText' => $alt], fn ($v) => $v !== null);
        }
        if ($c['expires']) {
            $body['validTimeInterval'] = ['end' => ['date' => $c['expires']->copy()->endOfDay()->toIso8601String()]];
        }
        if ($pass->kind === 'discount') {
            // بطاقة الخصم (TAS-2984): الرقم والحامل، والخطة والتوفير وحدتان نصيتان
            return $body + array_filter(['accountId' => $c['display_code'], 'accountName' => $c['holder'],
                'textModulesData' => [['id' => 'plan', 'header' => __('العضوية'), 'body' => $c['title']], ['id' => 'saved', 'header' => __('وفّرت'), 'body' => number_format($c['saved'], 2).' '.__('ر.س')]]]);
        }
        if ($pass->kind === 'gift') {
            return $body + [
                'cardNumber' => $c['display_code'],
                'balance' => ['micros' => (int) round($c['balance'] * 1_000_000), 'currencyCode' => 'SAR'],
                'balanceUpdateTime' => ['date' => now()->toIso8601String()],
            ];
        }
        // الحقول من تصميم البطاقة (TAS-2966): الرئيسي نقاط الولاء، وأول حقل في الرأس بجانبه، والاسم والرقم في مكانيهما،
        // والباقي وحقول الخلف وحدات نصية بالترتيب، وروابط التواصل في وحدة الروابط
        $e = $c['entries'];
        $balance = fn (array $x) => match ($x['type']) {
            'int' => ['int' => (int) $x['value']],
            'money' => ['money' => ['micros' => (int) round($x['value'] * 1_000_000), 'currencyCode' => 'SAR']],
            default => ['string' => (string) $x['value']],
        };
        $modules = [];
        $text = fn (array $x) => ['id' => ['balance' => 'credit'][$x['field']] ?? $x['field'], 'header' => $x['label'],
            'body' => $x['type'] === 'money' ? number_format($x['value'], 2).' '.__('ر.س') : (string) $x['value']];
        if ($p = $e['primary'][0] ?? null) {
            $body['loyaltyPoints'] = ['label' => $c['strip_text'] ?? $p['label'], 'balance' => $balance($p)];
        }
        if ($h = $e['header'][0] ?? null) {
            $body['secondaryLoyaltyPoints'] = ['label' => $h['label'], 'balance' => $balance($h)];
        }
        foreach ([...array_slice($e['header'], 1), ...$e['secondary'], ...$e['back']] as $x) {
            match ($x['field']) {
                'name' => $body['accountName'] = (string) $x['value'],
                'code' => $body['accountId'] = (string) $x['value'],
                default => $modules[] = $text($x),
            };
        }
        if (! empty($c['footer'])) {
            $modules[] = ['id' => 'footer', 'header' => $c['title'], 'body' => $c['footer']];
        }
        foreach ($c['contacts'] as $l) {
            if ($l['url']) {
                $body['linksModuleData']['uris'][] = ['uri' => $l['url'], 'description' => $l['label'].' — '.$l['value'], 'id' => 'c_'.$l['key']];
            } else {
                $modules[] = ['id' => 'c_'.$l['key'], 'header' => $l['label'], 'body' => $l['value']];
            }
        }
        $body['textModulesData'] = $modules;

        return $body;
    }

    /** رمز OAuth لحساب الخدمة (صالح ساعة، يُحفظ 50 دقيقة) */
    private static function token(): string
    {
        return Cache::remember('wallet.google.token', 3000, function () {
            $account = self::account();
            $assertion = self::jwt([
                'iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => time(), 'exp' => time() + 3600,
            ], $account['private_key']);
            $r = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion]);

            return (string) ($r->throw()->json('access_token') ?? throw new RuntimeException('Google Wallet token request failed.'));
        });
    }

    private static function jwt(array $claims, string $privateKey): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $data = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($data, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Google Wallet signing failed.');
        }

        return $data.'.'.$b64($sig);
    }

    /** @return array{client_email: string, private_key: string}|null */
    private static function account(): ?array
    {
        $file = (string) config('wallet.google.service_account');
        if ($file === '' || ! is_file($file)) {
            return null;
        }
        $j = json_decode((string) file_get_contents($file), true);

        return isset($j['client_email'], $j['private_key']) ? $j : null;
    }
}
