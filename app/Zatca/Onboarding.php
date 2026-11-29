<?php

namespace App\Zatca;

use App\Models\Branch;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\ZatcaEgsUnit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ربط فرع بالهيئة (وحدة EGS واحدة لكل فرع):
 * prepare → otp (شهادة امتثال) → complianceChecks (6 عينات) → activate (شهادة الإنتاج).
 */
class Onboarding
{
    public const SOLUTION = 'SABEEL';

    public const VERSION = '1.0';

    /** ينشئ وحدة الفرع أو يحدّث بيئتها (قبل التفعيل فقط) */
    public function prepare(Branch $branch, string $environment): ZatcaEgsUnit
    {
        $this->requireSellerData($branch);
        $egs = ZatcaEgsUnit::firstOrNew(['branch_id' => $branch->id], ['establishment_id' => $branch->establishment_id]);
        // لا تجهيز جديد لوحدة تسجيلها قيد التنفيذ أو مكتمل (إعادة التسجيل من «إعادة الضبط» فقط)
        if ($egs->exists && in_array($egs->status, ['compliance_pending', 'compliance_ready'], true)) {
            throw ValidationException::withMessages(['egs' => __('تسجيل هذا الفرع قيد التنفيذ؛ أكمل الخطوة الحالية أو أعد الضبط.')]);
        }
        if ($egs->exists && in_array($egs->status, ['active', 'deactivated'], true) && $egs->environment !== $environment) {
            throw ValidationException::withMessages(['environment' => __('الوحدة مفعّلة على بيئة أخرى؛ عطّلها وسجّلها من جديد.')]);
        }
        $egs->environment = $environment;
        $egs->save();
        $egs->forceFill([
            'common_name' => 'EGS-'.Str::upper(Str::ascii($branch->code ?: 'B'.$branch->id)),
            'serial' => '1-'.self::SOLUTION.'|2-'.self::VERSION.'|3-'.str_replace('-', '', $egs->uuid),
        ])->save();

        return $egs;
    }

    /** OTP من بوابة فاتورة: مفتاح وCSR جديدين، ولا ينحفظوا إلا لو الهيئة أصدرت الشهادة */
    public function otp(ZatcaEgsUnit $egs, string $otp): ZatcaEgsUnit
    {
        if (! preg_match('/^\d{6}$/', $otp)) {
            throw ValidationException::withMessages(['otp' => __('رمز OTP من 6 أرقام.')]);
        }
        // OTP مرة واحدة: بعد قبوله تنتقل الوحدة إلى الفحوصات، وإعادة الطلب من «إعادة الضبط» فقط
        if (in_array($egs->status, ['compliance_pending', 'compliance_ready', 'active', 'deactivated'], true)) {
            throw ValidationException::withMessages(['otp' => $egs->status === 'compliance_pending' ? __('رمز OTP مقبول مسبقًا؛ شغّل فحوصات الامتثال.') : __('الوحدة مسجّلة بالفعل.')]);
        }
        $est = $egs->establishment;
        $addr = $egs->branch->sellerAddress(); // عنوان الفرع المسجَّل (أو عنوان المنشأة)
        $keys = Csr::generate([
            'common_name' => $egs->common_name, 'organization' => $est->name, 'unit' => $egs->branch->name,
            'vat' => $est->vat_number, 'serial' => $egs->serial, 'invoice_types' => $egs->invoice_types,
            'address' => $addr['short_address'] ?? '', 'category' => $addr['business_category_en'] ?? '',
        ], $egs->environment);

        [$status, $json] = $this->api($egs)->complianceCsid($keys['csr'], $otp);
        if ($status >= 300 || empty($json['binarySecurityToken'])) {
            $egs->forceFill(['last_error' => ['step' => 'otp', 'status' => $status, 'message' => self::message($json)]])->save();
            throw ValidationException::withMessages(['otp' => self::isOtpError($status, $json)
                ? __('رمز OTP مرفوض أو منتهي؛ أصدر رمزًا جديدًا من بوابة فاتورة.')
                : __('رفضت الهيئة الطلب: :message', ['message' => self::message($json)])]);
        }

        $egs->forceFill([
            'private_key' => $keys['private_key'], 'csr' => $keys['csr'],
            'compliance_request_id' => (string) $json['requestID'],
            'compliance_token' => $json['binarySecurityToken'], 'compliance_secret' => $json['secret'],
            'status' => 'compliance_pending', 'last_error' => null,
        ])->save();

        return $egs;
    }

    /** 6 عينات (ضريبية ومبسطة × فاتورة/مدين/دائن) بسلسلة مستقلة؛ العدّاد الحقيقي ما يتغير */
    public function complianceChecks(ZatcaEgsUnit $egs): array
    {
        if ($egs->status !== 'compliance_pending' || ! $egs->compliance_token) {
            throw ValidationException::withMessages(['egs' => __('أدخل OTP أولًا.')]);
        }
        $cert = new Certificate($egs->compliance_token);
        $creds = [$egs->compliance_token, $egs->compliance_secret];
        $api = $this->api($egs);
        $pih = ZatcaEgsUnit::GENESIS_PIH;
        $results = [];
        $icv = 0;
        foreach (['standard', 'simplified'] as $type) {
            foreach (['sale', 'debit_note', 'credit_note'] as $kind) {
                $sample = $this->sample($egs, $type, $kind);
                $ksa = $sample->issued_at->copy()->timezone('Asia/Riyadh');
                $signed = Signer::sign(XmlBuilder::build($sample, ++$icv, $pih, $ksa), $egs->private_key, $cert, Invoicer::qrData($sample, $ksa));
                [$status, $json] = $api->complianceInvoice($creds, $signed['hash'], $sample->uuid, base64_encode($signed['xml']));
                $results[] = ['type' => $type, 'kind' => $kind, 'status' => $status, 'ok' => $status > 0 && $status < 300, 'message' => self::message($json)];
                $pih = $signed['hash'];
            }
        }
        $failed = array_filter($results, fn ($r) => ! $r['ok']);
        $egs->forceFill([
            'status' => $failed ? 'compliance_pending' : 'compliance_ready',
            'last_error' => $failed ? ['step' => 'compliance', 'results' => array_values($failed)] : null,
        ])->save();

        return $results;
    }

    /** شهادة الإنتاج؛ أول تفعيل يبدأ السلسلة من الصفر، وإعادة التسجيل تكمل السلسلة */
    public function activate(ZatcaEgsUnit $egs): ZatcaEgsUnit
    {
        if ($egs->status !== 'compliance_ready') {
            throw ValidationException::withMessages(['egs' => __('أكمل فحوصات الامتثال أولًا.')]);
        }
        [$status, $json] = $this->api($egs)->productionCsid([$egs->compliance_token, $egs->compliance_secret], $egs->compliance_request_id);
        if ($status >= 300 || empty($json['binarySecurityToken'])) {
            $egs->forceFill(['last_error' => ['step' => 'activate', 'status' => $status, 'message' => self::message($json)]])->save();
            throw ValidationException::withMessages(['egs' => __('تعذّر إصدار شهادة الإنتاج: :message', ['message' => self::message($json)])]);
        }

        return DB::transaction(function () use ($egs, $json) {
            $egs = ZatcaEgsUnit::whereKey($egs->id)->lockForUpdate()->first();
            $first = ! $egs->activated_at;
            $egs->forceFill([
                'production_token' => $json['binarySecurityToken'], 'production_secret' => $json['secret'],
                'certificate_expires_at' => (new Certificate($json['binarySecurityToken']))->expiresAt(),
                'status' => 'active', 'activated_at' => now(), 'last_error' => null,
                ...($first ? ['invoice_counter' => 0, 'previous_hash' => null] : []),
            ])->save();

            return $egs;
        });
    }

    public function deactivate(ZatcaEgsUnit $egs): void
    {
        $egs->forceFill(['status' => 'deactivated'])->save();
    }

    /** إعادة التفعيل تحتاج شهادة سارية؛ غير كذا لازم تسجيل جديد */
    public function reactivate(ZatcaEgsUnit $egs): void
    {
        if ($egs->status !== 'deactivated' || ! $egs->production_token || $egs->certificate_expires_at?->isPast()) {
            throw ValidationException::withMessages(['egs' => __('الشهادة منتهية أو غير موجودة؛ سجّل الفرع من جديد.')]);
        }
        $egs->forceFill(['status' => 'active'])->save();
    }

    /** يرجّع الوحدة لبداية التسجيل (المفتاح والشهادات تنمسح، السلسلة تبقى) */
    public function reset(ZatcaEgsUnit $egs): void
    {
        $egs->forceFill([
            'status' => 'not_onboarded', 'private_key' => null, 'csr' => null, 'compliance_request_id' => null,
            'compliance_token' => null, 'compliance_secret' => null, 'production_token' => null, 'production_secret' => null,
            'certificate_expires_at' => null, 'last_error' => null,
        ])->save();
    }

    /** النواقص في بيانات البائع اللي تطلبها الهيئة (نصوص فقط) */
    public static function missing(Branch $branch): array
    {
        return array_column(self::missingItems($branch), 'label');
    }

    /**
     * النواقص مع مكان إكمال كل منها: الرقم الضريبي والنشاط بالإنجليزية من المنشأة، والعنوان من الفرع
     * (عنوان البائع في الفاتورة هو عنوان الفرع).
     *
     * @return list<array{label:string, target:'establishment'|'branch', field:string}>
     */
    public static function missingItems(Branch $branch): array
    {
        $est = $branch->establishment;
        $a = $branch->sellerAddress();
        $out = [];
        if (! preg_match('/^3\d{13}3$/', (string) $est->vat_number)) {
            $out[] = ['label' => __('الرقم الضريبي (15 رقم يبدأ وينتهي بـ 3)'), 'target' => 'establishment', 'field' => 'vat_number'];
        }
        foreach (['street' => __('اسم الشارع'), 'building_number' => __('رقم المبنى (4 أرقام)'), 'district' => __('الحي'), 'city' => __('المدينة'), 'postal_code' => __('الرمز البريدي (5 أرقام)')] as $k => $l) {
            if (blank($a[$k] ?? null)) {
                $out[] = ['label' => $l, 'target' => 'branch', 'field' => 'address['.$k.']'];
            }
        }
        if (! preg_match('/^[A-Z]{4}\d{4}$/', (string) ($a['short_address'] ?? ''))) {
            $out[] = ['label' => __('العنوان المختصر (مثل RRRD2929)'), 'target' => 'branch', 'field' => 'address[short_address]'];
        }
        if (blank($a['business_category_en'] ?? null) || preg_match('/[^\x20-\x7E]/', $a['business_category_en'])) {
            $out[] = ['label' => __('النشاط بالإنجليزية'), 'target' => 'establishment', 'field' => 'address[business_category_en]'];
        }

        return $out;
    }

    private function requireSellerData(Branch $branch): void
    {
        if ($missing = self::missing($branch)) {
            throw ValidationException::withMessages(['egs' => __('أكمل بيانات البائع أولًا: :fields.', ['fields' => implode('، ', $missing)])]);
        }
    }

    private function api(ZatcaEgsUnit $egs): ApiClient
    {
        return new ApiClient($egs->environment);
    }

    /** عينة اختبار الامتثال: سطر واحد 1.00 + 15% */
    private function sample(ZatcaEgsUnit $egs, string $type, string $kind): Invoice
    {
        $number = substr('CMP-'.($type === 'standard' ? 'S' : '').str_replace('-', '', $egs->uuid), 0, 20);
        $inv = new Invoice([
            'uuid' => (string) Str::uuid(), 'type' => $type, 'kind' => $kind, 'issued_at' => now(),
            'number' => $kind === 'sale' ? $number : $number.($kind === 'credit_note' ? '-381' : '-383'),
            'total' => 1.15, 'vat' => 0.15, 'notes' => $kind === 'sale' ? null : 'عينة اختبار الامتثال',
        ]);
        $inv->setRelation('establishment', $egs->establishment);
        $inv->setRelation('items', collect([new InvoiceItem(['name' => 'عينة اختبار الامتثال', 'quantity' => 1, 'vat_rate' => 15, 'vat' => 0.15, 'line_total' => 1.15])]));
        $inv->setRelation('payments', collect([new InvoicePayment(['method' => 'cash', 'amount' => 1.15])]));
        $inv->setRelation('originalInvoice', $kind === 'sale' ? null : new Invoice(['number' => $number]));
        $inv->setRelation('party', $type === 'standard' ? new Party([
            'name' => 'شركة عينة اختبار الامتثال', 'vat_number' => '399999999800003', 'cr_number' => '1010010000',
            'address' => ['street' => 'صلاح الدين', 'building_number' => '1111', 'district' => 'المروج', 'city' => 'الرياض', 'postal_code' => '12222'],
        ]) : null);

        return $inv;
    }

    public static function message(array $json): string
    {
        $msgs = array_merge($json['validationResults']['errorMessages'] ?? [], $json['errorMessages'] ?? [], $json['errors'] ?? []);
        $first = $msgs[0] ?? null;
        $text = is_array($first) ? trim(($first['code'] ?? '').' '.($first['message'] ?? '')) : (string) $first;

        return mb_substr($text ?: ($json['dispositionMessage'] ?? $json['message'] ?? 'بدون تفاصيل'), 0, 300);
    }

    /** 4xx (غير 429) وفيه كود يحتوي OTP */
    public static function isOtpError(int $status, array $json): bool
    {
        if ($status < 400 || $status >= 500 || $status === 429) {
            return false;
        }
        $codes = json_encode([$json['code'] ?? null, $json['errorCode'] ?? null, array_column((array) ($json['errors'] ?? []), 'code')]);

        return stripos($codes, 'otp') !== false || stripos((string) ($json['message'] ?? ''), 'otp') !== false;
    }
}
