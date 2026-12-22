<?php

namespace App\Payments\LfeenPayments;

use App\Models\Establishment;
use App\Models\LfeenPayMerchant;
use App\Models\User;
use App\Services\PayoutAccounts;
use App\Services\StoreApproval;
use App\Support\CustomTheme;
use App\Support\Iban;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * المنشأة لدى بوابة دفع لفين (TAS-2851 المرحلة 2). تُسجَّل من بيانات المنشأة الموثقة عندنا: الاسم القانوني واسم العرض والشعار،
 * والسجل التجاري أو وثيقة العمل الحر، والرقم الضريبي، والآيبان من حساب التسوية المعتمد، وتواصل المالك.
 * - التسجيل POST /merchants بمفتاح Idempotency ثابت لنفس البيانات، و409 merchant_already_exists يُربط بـ existing_id.
 * - المزامنة PATCH بالحقول المتغيرة فقط (بصمة كل حقل في sent)، ثم تُحفظ الحالة والقدرات والحدود والمتطلبات كما يُرجعها لفين.
 * - المستندات: ملف التوثيق وشهادة الآيبان تُرفع تلقائيًا من عندنا، والباقي (الشهادة الضريبية وهوية المفوض) يرفعه المشرف.
 * - النطاقات: نطاقات المنشأة الموثقة (المتجر والأساسي) تُسجَّل نطاقات رجوع لها، ونطاق المنصة يُسجَّل مرة من الإعدادات.
 */
class Merchants
{
    public function __construct(private Client $client) {}

    /** سجل المنشأة في البيئة الحالية (أو null إن لم تُسجَّل) */
    public function for(Establishment $est): ?LfeenPayMerchant
    {
        return LfeenPayMerchant::query()->where('establishment_id', $est->id)->where('mode', $this->client->mode())->first();
    }

    /** ما ينقص المنشأة عندنا قبل التسجيل @return list<string> */
    public function missing(Establishment $est): array
    {
        $account = PayoutAccounts::for($est->id);
        $freelance = $est->legal_type === 'freelance';

        return array_values(array_filter([
            ! $this->client->configured() ? __('إعداد بوابة لفين (معرّف العميل وسره)') : null,
            $freelance ? (! $est->freelance_number ? __('رقم وثيقة العمل الحر') : null) : (! preg_match('/^\d{10}$/', (string) $est->cr_number) ? __('الرقم الموحد للمنشأة (10 أرقام)') : null),
            ! $account?->isApproved() ? __('حساب تسوية معتمد من المنصة') : null,
            ! $this->owner($est)?->email ? __('بريد المالك') : null,
        ]));
    }

    /** بيانات المنشأة بشكل العقد */
    public function payload(Establishment $est): array
    {
        $owner = $this->owner($est);
        $account = PayoutAccounts::for($est->id);
        $freelance = $est->legal_type === 'freelance';
        $logo = $est->logoUrl();
        $phone = preg_replace('/\D/', '', (string) $owner?->phone);

        return array_filter([
            'legal_name' => Str::limit(trim((string) ($account?->holder ?: $est->name)), 200, ''),
            // الاسم الظاهر للدافع هو العلامة التجارية، والاسم القانوني عند عدمها؛ والإنجليزي لا يُرسل بحروف عربية (ميادة 14/12)
            'display_name' => array_filter(['ar' => $est->displayBrand('ar'), 'en' => Establishment::isArabic($en = $est->displayBrand('en')) ? null : $en]),
            'logo_url' => $logo && str_starts_with($logo, 'https://') ? $logo : null,
            'cr_number' => $freelance ? null : $est->cr_number,
            'freelance_number' => $freelance ? strtoupper(preg_replace('/\s+/', '', (string) $est->freelance_number)) : null,
            'vat_number' => ! $freelance && preg_match('/^3\d{13}3$/', (string) $est->vat_number) ? $est->vat_number : null,
            // الآيبان واسم صاحب الحساب داخل bank_account كما في العقد النهائي (اختبار test-api 04/12)
            'bank_account' => $account ? ['iban' => Iban::normalize($account->iban), 'holder_name' => Str::limit(trim((string) ($account->holder ?: $est->name)), 200, '')] : null,
            'contact' => array_filter(['name' => $owner?->name, 'email' => $owner?->email, 'phone' => preg_match('/^(9665|05)\d{8}$/', $phone) ? (str_starts_with($phone, '05') ? $phone : '+'.$phone) : null]),
            'metadata' => ['establishment' => (string) ($est->public_id ?: $est->id)],
            'branding' => self::branding($est),
        ], fn ($v) => $v !== null && $v !== []);
    }

    /**
     * لون زر الدفع في ورقة لفين (TAS-3193): اللون الأساسي لمظهر المتجر الإلكتروني (فاتح وداكن)، أو null للأسود الافتراضي
     * لدى لفين إن بقي مظهر المتجر على ألوان النظام. لون النص على الزر يحسبه لفين.
     */
    public static function branding(Establishment $est): ?array
    {
        $t = CustomTheme::settingsFor($est, 'store');
        $light = $t['light']['primary'] ?? null;
        $dark = $t['dark']['primary'] ?? null;
        if (! $light || $light === CustomTheme::DEFAULTS['light']['primary']) {
            return null;
        }

        // "" للداكن يمسح لونًا سابقًا في PATCH (يُدمج لدى لفين)، ويُحذف من التسجيل الأول
        return ['color' => $light, 'color_dark' => $dark && $dark !== CustomTheme::DEFAULTS['dark']['primary'] ? $dark : ''];
    }

    /** تسجيل المنشأة، أو ربطها بالمسجلة من قبل بالمرجع نفسه */
    public function register(Establishment $est): LfeenPayMerchant
    {
        if ($missing = $this->missing($est)) {
            throw ValidationException::withMessages(['lfeen' => __('لا تُسجَّل المنشأة قبل استكمال: :list.', ['list' => implode('، ', $missing)])]);
        }
        $link = $this->for($est) ?? new LfeenPayMerchant(['establishment_id' => $est->id, 'mode' => $this->client->mode(), 'reference' => $this->reference($est)]);
        if ($link->registered()) {
            return $this->sync($est);
        }
        $payload = ['reference' => $link->reference] + $this->payload($est);
        if (isset($payload['branding'])) {
            $payload['branding'] = array_filter($payload['branding']);
        }
        $link->save();
        try {
            $merchant = $this->client->post('merchants', $payload, 'mer-'.substr(hash('sha256', $link->mode.'|'.json_encode($payload)), 0, 40));
        } catch (LfeenPaymentsException $e) {
            if ($e->errorCode !== 'merchant_already_exists' || ! $e->existingId) {
                $this->fail($link, $e);
            }
            $merchant = $this->client->get('merchants/'.$e->existingId);
        }
        $link->sent = $this->fingerprints($payload);
        $this->absorb($link, $merchant);
        $this->pushDocuments($est, $link);
        $this->pushDomains($est, $link);

        return $link->refresh();
    }

    /** يرسل الحقول التي تغيرت منذ آخر إرسال، ثم يقرأ حالة المنشأة ومستنداتها */
    public function sync(Establishment $est): LfeenPayMerchant
    {
        $link = $this->for($est);
        if (! $link?->registered()) {
            return $this->register($est);
        }
        $payload = $this->payload($est);
        $prints = $this->fingerprints($payload);
        $changed = array_intersect_key($payload, array_diff_assoc($prints, (array) $link->sent));
        // أُعيد مظهر المتجر إلى الافتراضي: "" يمسح اللون لدى لفين فيعود زرها الأسود
        $clear = ! isset($payload['branding']) && isset(((array) $link->sent)['branding']);
        $clear && $changed['branding'] = ['color' => '', 'color_dark' => ''];
        try {
            $merchant = $changed ? $this->client->patch('merchants/'.$link->merchant_id, $changed) : $this->client->get('merchants/'.$link->merchant_id);
        } catch (LfeenPaymentsException $e) {
            $this->fail($link, $e);
        }
        // رقم النوع الآخر يمسحه لفين عند تغيير النوع (TAS-3569)، فتُنسى بصمته ليُرسل من جديد إن عادت المنشأة إليه
        $gone = array_diff_key(['cr_number' => 1, 'freelance_number' => 1], $payload) + ($clear ? ['branding' => 1] : []);
        $link->sent = array_diff_key(array_merge((array) $link->sent, array_intersect_key($prints, $changed)), $gone);
        $this->absorb($link, $merchant);
        $this->pushDocuments($est, $link);
        $this->pushDomains($est, $link);

        return $link->refresh();
    }

    /** مزامنة بلا استثناء: لا شيء إن لم تكن مسجلة، والخطأ يُحفظ على السجل */
    public function syncQuietly(Establishment $est): void
    {
        $this->for($est)?->registered() && rescue(fn () => $this->sync($est), null, false);
    }

    /**
     * اعتماد المنصة هو القرار الوحيد (TAS-3546): متى اكتملت بيانات المنشأة (ومنها حساب التسوية المعتمد) تُسجَّل لدى لفين
     * بلا زر، والمسجلة تُزامَن. null = ما زال ينقصها شيء. الخطأ يُحفظ على السجل ويُعاد رميه.
     */
    public function enroll(Establishment $est): ?LfeenPayMerchant
    {
        if ($this->for($est)?->registered()) {
            return $this->sync($est);
        }

        return $this->missing($est) ? null : $this->register($est);
    }

    /** enroll بلا استثناء: بعد اعتماد حساب التسوية أو التوثيق، ومن المهمة الدورية */
    public function enrollQuietly(Establishment $est): void
    {
        rescue(fn () => $this->enroll($est), null, false);
        StoreApproval::wake($est); // ما اكتمل يعمل فورًا ويُشعَر التاجر (TAS-3772)
    }

    /**
     * حدث merchant.updated من لفين (تغيير الحالة أو التقييد أو الإيقاف أو مراجعة مستند): تُقرأ المنشأة من لفين، فلا يُعتمد
     * على جسم الحدث. false = منشأة ليست عندنا في هذه البيئة.
     */
    public function refreshFromEvent(string $merchantId): bool
    {
        $link = LfeenPayMerchant::query()->where('merchant_id', $merchantId)->where('mode', $this->client->mode())->first();
        if (! $link?->establishment) {
            return false;
        }
        $this->sync($link->establishment);
        StoreApproval::wake($link->establishment); // فعّلت لفين المنشأة: يُسجَّل التفعيل ويُشعَر التاجر فورًا (TAS-3772)

        return true;
    }

    /** بعد تغيير مظهر المتجر: يرسل لون الزر إن تغيّر عن آخر ما أُرسل (TAS-3193) */
    public function syncBranding(Establishment $est): void
    {
        $link = $this->for($est);
        $b = self::branding($est);
        $sent = ((array) $link?->sent)['branding'] ?? null;
        if ($link?->registered() && $sent !== ($b ? $this->fingerprints(['branding' => $b])['branding'] : null)) {
            $this->syncQuietly($est);
        }
    }

    public function addDomain(Establishment $est, string $domain): LfeenPayMerchant
    {
        $link = $this->for($est);
        abort_unless($link?->registered(), 404);
        $this->sendDomain($link, $domain);
        $this->refreshDomains($link);

        return $link->refresh();
    }

    /** الحذف بالنطاق نفسه (DELETE …/return_domains/{domain})؛ لفين لا يعطي النطاق معرّفًا */
    public function deleteDomain(Establishment $est, string $domain): LfeenPayMerchant
    {
        $link = $this->for($est);
        abort_unless($link?->registered(), 404);
        try {
            $this->client->delete('merchants/'.$link->merchant_id.'/return_domains/'.rawurlencode(Str::lower($domain)));
        } catch (LfeenPaymentsException $e) {
            $e->errorCode === 'resource_missing' || $this->fail($link, $e);
        }
        $this->refreshDomains($link);

        return $link->refresh();
    }

    /** نطاقات المنصة (pos.roydigi.com وأمثاله): تنتظر تفعيل لفين */
    public function platformDomains(): array
    {
        return (array) ($this->client->get('return_domains')['data'] ?? []);
    }

    public function addPlatformDomain(string $domain): array
    {
        // المفتاح الثابت يعيد الرد نفسه، فالتكرار يُكتشف من القائمة
        if (collect($this->platformDomains())->contains('domain', $domain)) {
            throw new LfeenPaymentsException(409, 'return_domain_already_exists', 'This domain is already registered.');
        }

        return $this->client->post('return_domains', ['domain' => $domain], 'rd-platform-'.sha1($this->client->mode().'|'.$domain));
    }

    public function deletePlatformDomain(string $domain): void
    {
        $this->client->delete('return_domains/'.rawurlencode(Str::lower($domain)));
    }

    /** المرجع الثابت للمنشأة لدى لفين (لا يتغير، فالتسجيل المكرر يُكتشف بـ 409) */
    public function reference(Establishment $est): string
    {
        return 'sabeel_est_'.($est->public_id ?: $est->id);
    }

    private function pushDocuments(Establishment $est, LfeenPayMerchant $link): void
    {
        $account = PayoutAccounts::for($est->id);
        // وثيقة المنشأة بنوعها لدى لفين: السجل التجاري، أو وثيقة العمل الحر (TAS-3569)
        $freelance = $est->legal_type === 'freelance';
        $auto = [
            ($freelance ? 'freelance_certificate' : 'commercial_registration') => $est->legal_doc_path ? [$est->legal_doc_path, $est->legal_doc_name ?: ($freelance ? 'freelance-certificate' : 'commercial-registration')] : null,
            'iban_letter' => $account?->certificate_path ? [$account->certificate_path, $account->certificate_name ?: 'iban-letter'] : null,
        ];
        foreach ($auto as $type => $file) {
            // المستندات للسجل لدى لفين لا شرط للتفعيل (TAS-3546): كل ملف موثق عندنا يُرفع مرة واحدة، والملف الجديد يُرفع بعده
            if ($file && Storage::disk('local')->exists($file[0])) {
                $digest = hash_file('sha256', Storage::disk('local')->path($file[0]));
                $last = $link->latestDocuments()[$type] ?? null;
                if ($last && ($last['sha256'] ?? null) === $digest) {
                    continue;
                }
                rescue(fn () => $this->sendDocument($link, $type, Storage::disk('local')->get($file[0]), $file[1], 'auto'), null, false);
            }
        }
        rescue(fn () => $this->refreshDocuments($link), null, false);
    }

    private function sendDocument(LfeenPayMerchant $link, string $type, string $contents, string $filename, string $source): void
    {
        $digest = hash('sha256', $contents);
        try {
            $doc = $this->client->upload('merchants/'.$link->merchant_id.'/documents', ['type' => $type], $contents, $filename, 'doc-'.substr(hash('sha256', $link->merchant_id.'|'.$type.'|'.$digest), 0, 40));
        } catch (LfeenPaymentsException $e) {
            if ($e->errorCode === 'document_invalid') {
                throw ValidationException::withMessages(['document' => __('رفض لفين الملف: يقبل PDF أو JPG أو PNG حتى 10 ميغابايت.')]);
            }
            $this->fail($link, $e);
        }
        $docs = (array) $link->documents;
        $docs[$doc['id']] = $this->document($doc) + ['sha256' => $digest, 'source' => $source];
        $link->documents = $docs;
        isset($doc['requirements']) && $link->requirements = $doc['requirements'];
        $link->save();
    }

    private function refreshDocuments(LfeenPayMerchant $link): void
    {
        $list = $this->client->get('merchants/'.$link->merchant_id.'/documents');
        $old = (array) $link->documents;
        $docs = [];
        foreach ((array) ($list['data'] ?? []) as $d) {
            $docs[$d['id']] = $this->document($d) + array_intersect_key($old[$d['id']] ?? [], ['sha256' => 1, 'source' => 1]);
        }
        $link->forceFill(['documents' => $docs, 'requirements' => $list['requirements'] ?? $link->requirements])->save();
    }

    private function pushDomains(Establishment $est, LfeenPayMerchant $link): void
    {
        $have = array_column((array) $link->return_domains, 'domain');
        $want = $est->domains()->whereNotNull('verified_at')->whereIn('purpose', ['main', 'store'])->pluck('domain')->map(fn ($d) => Str::lower($d))->all();
        $new = array_diff($want, $have);
        foreach ($new as $domain) {
            rescue(fn () => $this->sendDomain($link, $domain), null, false);
        }
        ($new || $link->return_domains === null) && rescue(fn () => $this->refreshDomains($link), null, false);
    }

    private function sendDomain(LfeenPayMerchant $link, string $domain): void
    {
        try {
            $this->client->post('merchants/'.$link->merchant_id.'/return_domains', ['domain' => Str::lower(trim($domain))], 'rd-'.sha1($link->merchant_id.'|'.Str::lower(trim($domain))));
        } catch (LfeenPaymentsException $e) {
            if ($e->errorCode === 'return_domain_already_exists') {
                return;
            }
            if ($e->errorCode === 'parameter_invalid') {
                throw ValidationException::withMessages(['domain' => __('رفض لفين النطاق: اكتب نطاقًا صحيحًا مثل shop.example.com، ولا تستعمل نطاقات لفين أو الأسماء المحجوزة.')]);
            }
            $this->fail($link, $e);
        }
    }

    private function refreshDomains(LfeenPayMerchant $link): void
    {
        $list = $this->client->get('merchants/'.$link->merchant_id.'/return_domains');
        $link->forceFill(['return_domains' => array_map(fn ($d) => array_intersect_key($d, array_flip(['domain', 'status', 'created_at'])), (array) ($list['data'] ?? []))])->save();
    }

    /** يحفظ ما يُرجعه لفين عن المنشأة */
    private function absorb(LfeenPayMerchant $link, array $m): void
    {
        $link->fill([
            'merchant_id' => $m['id'], 'reference' => $m['reference'] ?? $link->reference, 'status' => $m['status'] ?? null,
            'capabilities' => $m['capabilities'] ?? null, 'limits' => $m['limits'] ?? null, 'requirements' => $m['requirements'] ?? null,
            'iban_last4' => data_get($m, 'bank_account.iban_last4', $m['iban_last4'] ?? null), 'last_error' => null, 'synced_at' => now(),
        ])->save();
    }

    private function document(array $d): array
    {
        return array_intersect_key($d, array_flip(['id', 'type', 'status', 'rejection_reason', 'filename', 'size', 'created_at']));
    }

    /** يحفظ الخطأ على السجل (لعرضه للمشرف) ويعيد رميه */
    private function fail(LfeenPayMerchant $link, LfeenPaymentsException $e): never
    {
        if ($link->exists) {
            $link->forceFill(['last_error' => ['code' => $e->errorCode, 'message' => $e->getMessage(), 'param' => $e->param, 'request_id' => $e->requestId, 'at' => now()->toIso8601String()]])->save();
        }
        throw $e;
    }

    /** @return array<string, string> */
    private function fingerprints(array $payload): array
    {
        return array_map(fn ($v) => substr(hash('sha256', json_encode($v)), 0, 16), $payload);
    }

    private function owner(Establishment $est): ?User
    {
        return $est->users()->where('role', 'owner')->orderBy('id')->first();
    }
}
