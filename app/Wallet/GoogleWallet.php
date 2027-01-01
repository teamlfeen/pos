<?php

namespace App\Wallet;

use App\Models\WalletPass;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Wallet: رابط «الحفظ في Google Wallet» (JWT موقّع بمفتاح حساب الخدمة يحمل معرّف البطاقة بعد إنشائها عبر الواجهة)،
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
        // الفئة والبطاقة تُنشآن أولًا عبر الواجهة، فيحمل الرابط معرّف البطاقة فقط: الرابط بالجسمين كاملين
        // (الوحدات والروابط والفروع) يتجاوز حد رؤوس nginx فيُرجع 502، ويتجاوز طول الرابط عند Google (بلاغ حسن 11/12)
        $payload = self::upsert($pass)
            ? [$type.'Objects' => [['id' => self::objectId($pass), 'classId' => self::classId($pass)]]]
            : [$type.'Classes' => [self::classBody($pass)], $type.'Objects' => [self::objectBody($pass)]];
        $jwt = self::jwt([
            'iss' => $account['client_email'], 'aud' => 'google', 'typ' => 'savetowallet', 'iat' => time(),
            'origins' => [rtrim(config('app.url'), '/')],
            'payload' => $payload,
        ], $account['private_key']);
        if (! $pass->google_issued_at) {
            $pass->forceFill(['google_issued_at' => now()])->saveQuietly();
        }

        return 'https://pay.google.com/gp/v/save/'.$jwt;
    }

    /** تحديث البطاقة المحفوظة (404 = لم يحفظها صاحبها بعد، فلا شيء) */
    public static function update(WalletPass $pass, ?string $notice = null): bool
    {
        if (! self::enabled() || ! $pass->google_issued_at) {
            return false;
        }
        $type = self::type($pass);
        $body = self::objectBody($pass);
        // رسالة تغيّر الطلب أو الرصيد على شاشة القفل (TAS-3364): TEXT_AND_NOTIFY يُظهرها إشعارًا (Google تحدّها بثلاثة في اليوم)
        if ($notice !== null && $notice !== '') {
            $body['messages'] = [['id' => 'n'.now()->format('YmdHis'), 'header' => $pass->content()['store'], 'body' => $notice, 'messageType' => 'TEXT_AND_NOTIFY',
                'displayInterval' => ['start' => ['date' => now()->toIso8601String()], 'end' => ['date' => now()->addDays(3)->toIso8601String()]]]];
        }
        $r = Http::withToken(self::token())->timeout(10)
            ->patch(config('wallet.google.api_url')."/{$type}Object/".self::objectId($pass), $body);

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

    /** إنشاء الفئة والبطاقة أو تحديثهما (409 = موجودة فتُحدَّث). false = تعذّر الاتصال، فيحمل الرابط الجسمين كاملين */
    private static function upsert(WalletPass $pass): bool
    {
        try {
            $type = self::type($pass);
            $api = config('wallet.google.api_url');
            foreach (["{$type}Class" => [self::classId($pass), self::classBody($pass)], "{$type}Object" => [self::objectId($pass), self::objectBody($pass)]] as $res => [$id, $body]) {
                $r = Http::withToken(self::token())->timeout(10)->post("$api/$res", $body);
                if ($r->status() === 409) {
                    $r = Http::withToken(self::token())->timeout(10)->patch("$api/$res/$id", $body);
                }
                if (! $r->successful()) {
                    report(new RuntimeException("Google Wallet $res upsert failed: ".$r->status().' '.mb_substr($r->body(), 0, 300)));

                    return false;
                }
            }

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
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
            $body['heroImage'] = ['sourceUri' => ['uri' => route('wallet.strip', [$pass->serial, 'v' => $pass->designVersion().(isset($c['stamps']) ? '-'.$c['stamps']['have'] : '')])],
                'contentDescription' => ['defaultValue' => ['language' => 'ar', 'value' => $c['title']]]];
        }

        // الفروع ذات الإحداثيات (TAS-3218): يُظهر Google البطاقة قربها
        if ($points = StoreInfo::locations(StoreInfo::for($pass->establishment, $pass->design())['branches'])) {
            $body['merchantLocations'] = array_map(fn ($l) => ['latitude' => $l['latitude'], 'longitude' => $l['longitude']], $points);
        }

        if ($pass->kind === 'staff') { // بطاقة الموظف (TAS-3938)
            return $body + ['programName' => __('بطاقة الموظف'), 'accountIdLabel' => __('الموظف'), 'accountNameLabel' => __('الفرع')];
        }
        if ($pass->kind === 'order') { // بطاقة الطلب بدل البيجر (TAS-3936)
            return $body + ['programName' => __('طلبك'), 'accountIdLabel' => __('رقم الطلب'), 'accountNameLabel' => __('نوع الطلب')];
        }
        if ($pass->kind === 'discount') {
            return $body + ['programName' => $c['store'], 'accountIdLabel' => __('رقم البطاقة'), 'accountNameLabel' => __('حامل البطاقة')];
        }
        if ($pass->kind === 'gym') {
            return $body + ['programName' => $c['store'], 'accountIdLabel' => __('رقم العضوية'), 'accountNameLabel' => __('المشترك')];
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
            'state' => self::state($pass, $c),
            'linksModuleData' => ['uris' => [['uri' => $pass->publicUrl(), 'description' => __('تفاصيل البطاقة'), 'id' => 'details']]],
        ];
        if ($pass->kind === 'staff') {
            // بطاقة الموظف (TAS-3938): عدد ما ينتظره في مكان النقاط، وآخر طلب والقنوات، ورابط الطلبات
            $body['linksModuleData']['uris'][0]['description'] = __('فتح الطلبات');

            return $body + array_filter(['accountId' => (string) $c['holder'], 'accountName' => $c['branch'] ?: $c['role'],
                'loyaltyPoints' => ['label' => __('طلبات بانتظارك'), 'balance' => $c['voided'] ? ['string' => $c['status']] : ['int' => $c['waiting']]],
                'textModulesData' => [['id' => 'latest', 'header' => __('آخر طلب'), 'body' => $c['latest'] ?: '—'],
                    ...($c['recent'] ? [['id' => 'recent', 'header' => __('آخر الطلبات'), 'body' => implode("\n", $c['recent'])]] : []),
                    ['id' => 'channels', 'header' => __('تُشعرك بـ'), 'body' => $c['channels'] ?: __('لم تختر أي نوع')]]]);
        }
        if ($pass->kind === 'order') {
            // بطاقة الطلب (TAS-3936): الحالة في مكان النقاط، والرقم ونوع الطلب، ورابط المتابعة، وتنتهي بعد يوم من الطلب
            $body['linksModuleData']['uris'][0]['description'] = __('عرض حالة الطلب');
            $body['validTimeInterval'] = ['end' => ['date' => ($c['placed'] ?? $pass->created_at)->copy()->addDay()->toIso8601String()]];

            return $body + array_filter(['accountId' => $c['display_code'], 'accountName' => $c['place'] ?: $c['service'],
                'loyaltyPoints' => ['label' => __('الحالة'), 'balance' => ['string' => $c['status']]],
                'textModulesData' => array_values(array_filter([$c['branch'] ? ['id' => 'branch', 'header' => __('الفرع'), 'body' => $c['branch']] : null,
                    ['id' => 'how', 'header' => __('طريقة الاستخدام'), 'body' => __('أبقِ البطاقة في محفظتك، وسيصلك إشعار على شاشة القفل حين يجهز طلبك. لا حاجة لجهاز النداء.')]]))]);
        }
        // الرمز من تصميم بطاقة العميل: QR أو Code 128 أو بلا رمز، ونص تحته
        $kind = ($c['barcode'] ?? 'qr') === 'code39' && ! CardDesign::code39Ok($c['code']) ? 'code128' : ($c['barcode'] ?? 'qr');
        $type = ['qr' => 'QR_CODE', 'code128' => 'CODE_128', 'code39' => 'CODE_39'][$kind] ?? null;
        if ($type) {
            $alt = array_key_exists('barcode_text', $c) ? $c['barcode_text'] : $c['display_code'];
            $body['barcode'] = array_filter(['type' => $type, 'value' => $c['code'], 'alternateText' => $alt], fn ($v) => $v !== null);
        }
        // روابط الخدمة لبطاقة العميل (TAS-3364) بعد رابط التفاصيل وقبل روابط المتجر
        foreach ($c['links'] ?? [] as $l) {
            $body['linksModuleData']['uris'][] = ['uri' => $l['url'], 'description' => $l['label'].': '.$l['text'], 'id' => 'l_'.$l['key']];
        }
        if ($c['expires']) {
            $body['validTimeInterval'] = ['end' => ['date' => $c['expires']->copy()->endOfDay()->toIso8601String()]];
        }
        if ($pass->kind === 'discount') {
            // بطاقة الخصم (TAS-2984): الرقم والحامل، والخطة والتوفير وحدتان نصيتان
            return self::withStore($pass, $body + array_filter(['accountId' => $c['display_code'], 'accountName' => $c['holder'],
                'textModulesData' => [['id' => 'plan', 'header' => __('العضوية'), 'body' => $c['title']], ['id' => 'saved', 'header' => __('وفّرت'), 'body' => number_format($c['saved'], 2).' '.__('ر.س')]]]));
        }
        if ($pass->kind === 'gym') {
            // عضوية النادي (TAS-3615): الرقم والمشترك، والباقة والمتبقي وحدتان نصيتان
            return self::withStore($pass, $body + array_filter(['accountId' => $c['display_code'], 'accountName' => $c['holder'],
                'textModulesData' => [['id' => 'plan', 'header' => __('العضوية'), 'body' => $c['title']], ['id' => 'left', 'header' => __('المتبقي'), 'body' => $c['status'] ?? $c['left']]]]));
        }
        if ($pass->kind === 'gift') {
            return self::withStore($pass, $body + [
                'cardNumber' => $c['display_code'],
                'balance' => ['micros' => (int) round($c['balance'] * 1_000_000), 'currencyCode' => 'SAR'],
                'balanceUpdateTime' => ['date' => now()->toIso8601String()],
            ]);
        }
        // الحقول من تصميم البطاقة (TAS-2966): الرئيسي نقاط الولاء، وأول حقل في الرأس بجانبه، والاسم والرقم في مكانيهما،
        // والباقي وحقول الخلف وحدات نصية بالترتيب، وروابط التواصل في وحدة الروابط
        $e = $c['entries'];
        $balance = fn (array $x) => match ($x['type']) {
            'int' => ['int' => (int) $x['value']],
            'money' => ['money' => ['micros' => (int) round($x['value'] * 1_000_000), 'currencyCode' => 'SAR']],
            default => ['string' => (string) $x['value']],
        };
        // بطاقة الأختام: القسائم المجانية المكتسبة أول الوحدات (BUG-5124)
        $modules = ! empty($c['stamps']) ? [['id' => 'free', 'header' => __('قسائم مجانية'), 'body' => (string) (int) ($c['stamps']['free'] ?? 0)]] : [];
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
        $body['textModulesData'] = $modules;

        return self::withStore($pass, $body);
    }

    /**
     * حالة الكائن حسب إرشادات Google: بطاقة الرصيد المستنفدة COMPLETED، والمنتهية EXPIRED، والملغاة أو الموقوفة INACTIVE.
     * وكلها تنتقل في المحفظة إلى «البطاقات المنتهية» فلا تبقى بين البطاقات السارية.
     */
    private static function state(WalletPass $pass, array $c): string
    {
        if (! $c['voided']) {
            return 'ACTIVE';
        }
        if ($pass->kind === 'order') {
            return $c['state'] === 'rejected' ? 'INACTIVE' : 'COMPLETED';
        }
        if ($c['expires']?->isPast()) {
            return 'EXPIRED';
        }
        $card = $pass->kind === 'gift' ? $pass->giftCard : null;

        return $card && $card->status !== 'cancelled' && ((float) $card->balance <= 0 || $card->status === 'redeemed') ? 'COMPLETED' : 'INACTIVE';
    }

    /** أقصى عدد لروابط «الاتجاهات» حتى لا تزدحم وحدة الروابط (والباقي في صفحة الفروع) */
    private const MAX_DIRECTIONS = 5;

    /**
     * بيانات المتجر في تفاصيل البطاقة (TAS-3218): وحدة نصية واحدة للفروع (فرع في كل فقرة)، ثم وحدة لكل تواصل بلا رابط،
     * وفي وحدة الروابط: صفحة الفروع، واتجاهات كل فرع، والمتجر الإلكتروني، ثم التواصل والحسابات.
     */
    private static function withStore(WalletPass $pass, array $body): array
    {
        $info = StoreInfo::for($pass->establishment, $pass->design());
        $modules = $body['textModulesData'] ?? [];
        $uris = $body['linksModuleData']['uris'];
        if ($info['branches']) {
            $count = $info['total'];
            $more = $count - count($info['branches']);
            $modules[] = ['id' => 'branches', 'header' => $count > 1 ? __('الفروع').' ('.$count.')' : __('الفرع'),
                'body' => implode("\n\n", [...array_map(fn ($b) => implode("\n", [$b['name'], ...StoreInfo::branchLines($b)]), $info['branches']),
                    ...($more > 0 ? [__('وبقية الفروع (:n) في صفحة الفروع.', ['n' => $more])] : [])])];
        }
        if ($info['branches_url']) {
            $uris[] = ['uri' => $info['branches_url'], 'description' => __('كل الفروع على الخريطة'), 'id' => 'branches'];
        }
        foreach (array_slice(array_filter($info['branches'], fn ($b) => $b['map']), 0, self::MAX_DIRECTIONS) as $b) {
            $uris[] = ['uri' => $b['map'], 'description' => __('الاتجاهات').' — '.$b['name'], 'id' => 'br_'.$b['id']];
        }
        if ($info['store_url']) {
            $uris[] = ['uri' => $info['store_url'], 'description' => __('المتجر الإلكتروني'), 'id' => 'online'];
        }
        foreach ($info['contacts'] as $l) {
            if ($l['url']) {
                $uris[] = ['uri' => $l['url'], 'description' => $l['label'].' — '.$l['value'], 'id' => 'c_'.$l['key']];
            } else {
                $modules[] = ['id' => 'c_'.$l['key'], 'header' => $l['label'], 'body' => $l['value']];
            }
        }
        $body['linksModuleData']['uris'] = $uris;

        return $modules ? ['textModulesData' => $modules] + $body : $body;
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
