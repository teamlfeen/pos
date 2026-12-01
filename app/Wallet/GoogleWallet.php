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
        $logo = ['sourceUri' => ['uri' => route('wallet.logo', $pass->serial)], 'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => $c['store']]]];
        $body = ['id' => self::classId($pass), 'issuerName' => $c['store'], 'reviewStatus' => 'UNDER_REVIEW', 'hexBackgroundColor' => $pass->colors()['bg'], 'programLogo' => $logo];
        // الشريط (نقش أو صورة التاجر) صورة عريضة أسفل البطاقة، والرابط يتغير مع التصميم فيُجلب من جديد
        if ($pass->kind === 'member' && ($pass->design()['strip'] ?? 'none') !== 'none') {
            $body['heroImage'] = ['sourceUri' => ['uri' => route('wallet.strip', [$pass->serial, 'v' => substr(md5(json_encode([$pass->design(), $pass->colors()])), 0, 8)])],
                'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => $c['title']]]];
        }

        return $pass->kind === 'gift'
            ? $body + ['merchantName' => $c['store'], 'cardNumberLabel' => __('رقم البطاقة')]
            : $body + ['programName' => $c['title'], 'accountIdLabel' => __('رقم العميل'), 'accountNameLabel' => __('العميل')];
    }

    public static function objectBody(WalletPass $pass): array
    {
        $c = $pass->content();
        $body = [
            'id' => self::objectId($pass), 'classId' => self::classId($pass),
            'state' => $c['voided'] ? ($c['expires']?->isPast() ? 'EXPIRED' : 'INACTIVE') : 'ACTIVE',
            'barcode' => ['type' => 'QR_CODE', 'value' => $c['code'], 'alternateText' => $c['display_code']],
            'linksModuleData' => ['uris' => [['uri' => $pass->publicUrl(), 'description' => __('تفاصيل البطاقة'), 'id' => 'details']]],
        ];
        if ($c['expires']) {
            $body['validTimeInterval'] = ['end' => ['date' => $c['expires']->copy()->endOfDay()->toIso8601String()]];
        }
        if ($pass->kind === 'gift') {
            return $body + [
                'cardNumber' => $c['display_code'],
                'balance' => ['micros' => (int) round($c['balance'] * 1_000_000), 'currencyCode' => 'SAR'],
                'balanceUpdateTime' => ['date' => now()->toIso8601String()],
            ];
        }
        // الحقول الظاهرة من تصميم البطاقة
        $on = fn (string $f) => in_array($f, $c['fields'] ?? array_keys(CardDesign::FIELDS), true);
        if ($on('code')) {
            $body['accountId'] = $c['code'];
        }
        if ($on('name')) {
            $body['accountName'] = (string) $c['holder'];
        }
        if ($c['points'] !== null && $on('points')) {
            $body['loyaltyPoints'] = ['label' => __('النقاط'), 'balance' => ['int' => $c['points']]];
        }
        if ($c['points_value'] !== null && $on('value')) {
            $body['secondaryLoyaltyPoints'] = ['label' => __('قيمة النقاط'), 'balance' => ['money' => ['micros' => (int) round($c['points_value'] * 1_000_000), 'currencyCode' => 'SAR']]];
        }
        $body['textModulesData'] = array_values(array_filter([
            ! empty($c['tier']) && $on('tier') ? ['id' => 'tier', 'header' => __('المستوى'), 'body' => $c['tier']] : null,
            ($c['credit'] ?? null) !== null && $on('balance') ? ['id' => 'credit', 'header' => __('رصيدك'), 'body' => number_format($c['credit'], 2).' '.__('ر.س')] : null,
            ! empty($c['footer']) ? ['id' => 'footer', 'header' => $c['title'], 'body' => $c['footer']] : null,
        ]));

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
