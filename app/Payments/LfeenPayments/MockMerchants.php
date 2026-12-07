<?php

namespace App\Payments\LfeenPayments;

use App\Support\Iban;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * المنشآت في محاكي Lfeen Payments (TAS-2851 المرحلة 2، حسب خطة TAS-3023): /merchants و/documents و/return_domains.
 * الحالة في الكاش (lfeenpay:mock:…) فتبقى بين الطلبات، وMock::review() يحاكي قرار مراجعي لفين.
 * يرجع [status, body] أو null إن لم يكن المسار من مساراته.
 */
class MockMerchants
{
    public const DOC_TYPES = ['commercial_registration', 'vat_certificate', 'iban_letter', 'authorized_id'];

    public const RESERVED = ['lfeen', 'pay', 'api', 'admin', 'www', 'mail', 'checkout', 'secure'];

    private const PREFIX = 'lfeenpay:mock:';

    private const MAX_FILE = 10 * 1024 * 1024;

    private const DEFAULT_LIMITS = ['per_transaction' => 5_000_000, 'link' => ['per_transaction' => 1_000_000]];

    public function __construct(private string $clientId) {}

    /** @return array{0:int,1:array}|null */
    public function route(string $method, string $path, array $json, array $multipart, array $query): ?array
    {
        $seg = explode('/', $path);
        if ($seg[0] === 'return_domains') {
            return match (true) {
                $method === 'POST' && count($seg) === 1 => $this->addDomain(null, $json),
                $method === 'GET' && count($seg) === 1 => $this->listDomains(null),
                $method === 'DELETE' && count($seg) === 2 => $this->deleteDomain(null, $seg[1]),
                default => null,
            };
        }
        if ($seg[0] !== 'merchants') {
            return null;
        }
        if (count($seg) === 1) {
            return match ($method) {
                'POST' => $this->create($json),
                'GET' => $this->list($query),
                default => null,
            };
        }
        $m = $this->find($seg[1]);
        if (! $m) {
            return $this->missing('merchant', $seg[1]);
        }

        return match (true) {
            count($seg) === 2 && $method === 'GET' => [200, $this->present($m)],
            count($seg) === 2 && $method === 'PATCH' => $this->update($m, $json),
            ($seg[2] ?? '') === 'documents' && count($seg) === 3 && $method === 'POST' => $this->addDocument($m, $multipart),
            ($seg[2] ?? '') === 'documents' && count($seg) === 3 && $method === 'GET' => [200, ['object' => 'list', 'data' => array_values($m['documents']), 'has_more' => false, 'requirements' => $this->requirements($m)]],
            ($seg[2] ?? '') === 'return_domains' && count($seg) === 3 && $method === 'POST' => $this->addDomain($m, $json),
            ($seg[2] ?? '') === 'return_domains' && count($seg) === 3 && $method === 'GET' => $this->listDomains($m),
            ($seg[2] ?? '') === 'return_domains' && count($seg) === 4 && $method === 'DELETE' => $this->deleteDomain($m, $seg[3]),
            default => null,
        };
    }

    /**
     * قرار مراجعي لفين في المحاكي: documents = accept|reject (لكل المستندات قيد المراجعة)، وstatus، وreason للرفض،
     * وdomains = true يفعّل نطاقات المنصة المعلّقة.
     */
    public static function review(string $merchantId, array $decision): void
    {
        $self = new self((string) config('lfeenpay.mock.client_id'));
        $m = $self->find($merchantId);
        if (! $m) {
            return;
        }
        if ($action = $decision['documents'] ?? null) {
            foreach ($m['documents'] as $id => $d) {
                if ($d['status'] === 'pending_review') {
                    $m['documents'][$id]['status'] = $action === 'accept' ? 'accepted' : 'rejected';
                    $m['documents'][$id]['rejection_reason'] = $action === 'accept' ? null : ($decision['reason'] ?? 'The document is not readable.');
                }
            }
        }
        if ($status = $decision['status'] ?? null) {
            $m['status'] = $status;
            if ($status === 'active') {
                $m['capabilities'] = array_map(fn () => 'active', $m['capabilities']);
            }
        }
        $self->save($m);
        if ($decision['domains'] ?? false) {
            $domains = Cache::get(self::PREFIX.'platform_domains', []);
            foreach ($domains as $id => $d) {
                $domains[$id]['status'] = 'active';
            }
            Cache::forever(self::PREFIX.'platform_domains', $domains);
        }
    }

    private function create(array $in): array
    {
        $in = $this->bank($in);
        if ($err = $this->validate($in, true)) {
            return $err;
        }
        $index = Cache::get(self::PREFIX.'refs:'.$this->clientId, []);
        if (isset($index[$in['reference']])) {
            return [409, $this->errorBody('merchant_already_exists', 'A merchant with this reference already exists.', 'invalid_request_error', ['existing_id' => $index[$in['reference']]])];
        }
        $id = 'mer_'.Str::lower(Str::random(16));
        $m = [
            'id' => $id, 'client' => $this->clientId, 'reference' => $in['reference'], 'created_at' => now()->utc()->toIso8601ZuluString(),
            'status' => 'pending_review', 'documents' => [], 'domains' => [],
            'capabilities' => ['card' => 'pending', 'mada' => 'pending', 'apple_pay' => 'pending', 'tabby' => 'pending', 'tamara' => 'pending'],
            'limits' => self::DEFAULT_LIMITS, 'stale' => [],
        ];
        $m = $this->apply($m, $in);
        $this->save($m);
        $index[$in['reference']] = $id;
        Cache::forever(self::PREFIX.'refs:'.$this->clientId, $index);
        $list = Cache::get(self::PREFIX.'list:'.$this->clientId, []);
        $list[] = $id;
        Cache::forever(self::PREFIX.'list:'.$this->clientId, $list);

        return [201, $this->present($m)];
    }

    private function update(array $m, array $in): array
    {
        $in = $this->bank($in);
        if (array_key_exists('reference', $in) && $in['reference'] !== $m['reference']) {
            return $this->invalid('reference', 'The reference cannot be changed.');
        }
        if ($err = $this->validate($in, false)) {
            return $err;
        }
        $ibanChanged = isset($in['iban']) && Iban::normalize($in['iban']) !== $m['iban'];
        $vatChanged = array_key_exists('vat_number', $in) && $in['vat_number'] !== $m['vat_number'];
        $m = $this->apply($m, $in);
        // تغيير الآيبان أو الرقم الضريبي يعيد المنشأة للمراجعة ويطلب مستندًا جديدًا
        if ($ibanChanged || $vatChanged) {
            $m['status'] = 'pending_review';
            $ibanChanged && $m['stale'][] = 'iban_letter';
            $vatChanged && $m['vat_number'] && $m['stale'][] = 'vat_certificate';
            $m['stale'] = array_values(array_unique($m['stale']));
        }
        $this->save($m);

        return [200, $this->present($m)];
    }

    private function list(array $query): array
    {
        $limit = (int) ($query['limit'] ?? 20);
        if ($limit < 1 || $limit > 100) {
            return $this->invalid('limit', 'limit must be between 1 and 100.');
        }
        $ids = Cache::get(self::PREFIX.'list:'.$this->clientId, []);
        if ($after = $query['starting_after'] ?? null) {
            $pos = array_search($after, $ids, true);
            if ($pos === false) {
                return $this->invalid('starting_after', 'Unknown cursor.');
            }
            $ids = array_slice($ids, $pos + 1);
        }
        $page = array_slice($ids, 0, $limit);

        return [200, ['object' => 'list', 'data' => array_map(fn ($id) => $this->present($this->find($id)), $page), 'has_more' => count($ids) > $limit, 'next_cursor' => count($ids) > $limit ? end($page) : null]];
    }

    private function addDocument(array $m, array $parts): array
    {
        $type = $parts['type']['contents'] ?? null;
        if (! in_array($type, self::DOC_TYPES, true)) {
            return $this->invalid('type', 'type must be one of: '.implode(', ', self::DOC_TYPES).'.');
        }
        $file = $parts['file'] ?? null;
        if (! $file || ! isset($file['filename'])) {
            return $this->invalid('file', 'Attach the document as file.');
        }
        $bytes = (string) $file['contents'];
        $kind = match (true) {
            str_starts_with($bytes, '%PDF-') => 'application/pdf',
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, "\x89PNG\r\n\x1A\n") => 'image/png',
            default => null,
        };
        if (! $kind || strlen($bytes) > self::MAX_FILE || strlen($bytes) === 0) {
            return [422, $this->errorBody('document_invalid', $kind ? 'The file is larger than 10 MB.' : 'The file must be a PDF, JPG or PNG.', 'invalid_request_error', ['param' => 'file'])];
        }
        $doc = [
            'object' => 'document', 'id' => 'doc_'.Str::lower(Str::random(16)), 'merchant' => $m['id'], 'type' => $type, 'status' => 'pending_review',
            'rejection_reason' => null, 'filename' => Str::limit((string) $file['filename'], 120, ''), 'content_type' => $kind, 'size' => strlen($bytes),
            'created_at' => now()->utc()->toIso8601ZuluString(),
        ];
        $m['documents'][$doc['id']] = $doc;
        $m['stale'] = array_values(array_diff($m['stale'], [$type]));
        $this->save($m);

        return [201, $doc + ['requirements' => $this->requirements($m)]];
    }

    private function addDomain(?array $m, array $in): array
    {
        $domain = Str::lower(trim((string) ($in['domain'] ?? '')));
        if (! preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $domain)) {
            return $this->invalid('domain', 'domain must be a host name like shop.example.com.');
        }
        $labels = explode('.', $domain);
        if ($m && ($domain === 'lfeen.com' || str_ends_with($domain, '.lfeen.com') || str_ends_with($domain, '.lfeen.sa') || in_array($labels[0], self::RESERVED, true))) {
            return $this->invalid('domain', 'This domain is reserved.');
        }
        $domains = $m ? $m['domains'] : Cache::get(self::PREFIX.'platform_domains', []);
        foreach ($domains as $d) {
            if ($d['domain'] === $domain) {
                return [409, $this->errorBody('return_domain_already_exists', 'This domain is already registered.', 'invalid_request_error')];
            }
        }
        // العقد الحي (ReturnDomainV1): بلا id، والنطاق نفسه هو المفتاح في الحذف
        $d = ['domain' => $domain, 'object' => 'return_domain', 'merchant' => $m['id'] ?? null,
            'status' => $m ? 'active' : 'pending_review', 'created_at' => now()->utc()->toIso8601ZuluString()];
        $domains[$domain] = $d;
        if ($m) {
            $m['domains'] = $domains;
            $this->save($m);
        } else {
            Cache::forever(self::PREFIX.'platform_domains', $domains);
        }

        return [201, $d];
    }

    private function listDomains(?array $m): array
    {
        return [200, ['object' => 'list', 'data' => array_values($m ? $m['domains'] : Cache::get(self::PREFIX.'platform_domains', [])), 'has_more' => false]];
    }

    private function deleteDomain(?array $m, string $domain): array
    {
        $domain = Str::lower(rawurldecode($domain));
        $domains = $m ? $m['domains'] : Cache::get(self::PREFIX.'platform_domains', []);
        if (! isset($domains[$domain])) {
            return $this->missing('return_domain', $domain);
        }
        $removed = $domains[$domain];
        unset($domains[$domain]);
        if ($m) {
            $m['domains'] = $domains;
            $this->save($m);
        } else {
            Cache::forever(self::PREFIX.'platform_domains', $domains);
        }

        return [200, $removed];
    }

    /** يتحقق قبل أي كتابة: أول حقل خاطئ = 422 parameter_invalid مع param */
    /** الآيبان داخل bank_account {iban, holder_name} كما في العقد النهائي، والحقل iban القديم مرفوض كما في الـ API */
    private function bank(array $in): array
    {
        unset($in['iban']);
        if (array_key_exists('bank_account', $in)) {
            $in['iban'] = (string) data_get($in, 'bank_account.iban', '');
            filled(data_get($in, 'bank_account.holder_name')) && $in['holder_name'] = data_get($in, 'bank_account.holder_name');
        }

        return $in;
    }

    private function validate(array $in, bool $creating): ?array
    {
        $has = fn ($k) => array_key_exists($k, $in);
        if ($creating) {
            foreach (['reference', 'legal_name', 'contact'] as $k) {
                if (blank($in[$k] ?? null)) {
                    return $this->invalid($k, $k.' is required.');
                }
            }
            if (blank($in['iban'] ?? null)) {
                return $this->invalid('bank_account.iban', 'bank_account.iban must be a valid Saudi IBAN (SA + 22 digits).');
            }
            if (blank($in['cr_number'] ?? null) && blank($in['freelance_number'] ?? null)) {
                return $this->invalid('cr_number', 'cr_number or freelance_number is required.');
            }
            if (blank(data_get($in, 'display_name.ar'))) {
                return $this->invalid('display_name.ar', 'display_name.ar is required.');
            }
        }

        return match (true) {
            $has('reference') && (! is_string($in['reference']) || ! preg_match('/^[A-Za-z0-9_.:-]{1,64}$/', $in['reference'])) => $this->invalid('reference', 'reference must be up to 64 letters, digits or _.:-'),
            $has('legal_name') && (! is_string($in['legal_name']) || mb_strlen(trim($in['legal_name'])) < 2 || mb_strlen($in['legal_name']) > 200) => $this->invalid('legal_name', 'legal_name must be 2–200 characters.'),
            $has('cr_number') && filled($in['cr_number']) && ! preg_match('/^\d{10}$/', (string) $in['cr_number']) => $this->invalid('cr_number', 'cr_number must be 10 digits.'),
            $has('freelance_number') && filled($in['freelance_number']) && ! preg_match('/^(FL-?)?\d{6,12}$/i', (string) $in['freelance_number']) => $this->invalid('freelance_number', 'freelance_number is invalid.'),
            $has('vat_number') && filled($in['vat_number']) && ! preg_match('/^3\d{13}3$/', (string) $in['vat_number']) => $this->invalid('vat_number', 'vat_number must be 15 digits starting and ending with 3.'),
            $has('iban') && ! Iban::valid((string) $in['iban']) => $this->invalid('bank_account.iban', 'bank_account.iban must be a valid Saudi IBAN (SA + 22 digits).'),
            $has('logo_url') && filled($in['logo_url']) && ! (str_starts_with((string) $in['logo_url'], 'https://') && filter_var($in['logo_url'], FILTER_VALIDATE_URL)) => $this->invalid('logo_url', 'logo_url must be an https URL.'),
            $has('contact') && filled(data_get($in, 'contact.email')) && ! filter_var(data_get($in, 'contact.email'), FILTER_VALIDATE_EMAIL) => $this->invalid('contact.email', 'contact.email is invalid.'),
            $has('contact') && $creating && blank(data_get($in, 'contact.email')) => $this->invalid('contact.email', 'contact.email is required.'),
            $has('contact') && filled(data_get($in, 'contact.phone')) && ! preg_match('/^(\+9665|05)\d{8}$/', (string) data_get($in, 'contact.phone')) => $this->invalid('contact.phone', 'contact.phone must be a Saudi mobile number.'),
            default => null,
        };
    }

    private function apply(array $m, array $in): array
    {
        foreach (['legal_name', 'cr_number', 'freelance_number', 'vat_number', 'logo_url'] as $k) {
            array_key_exists($k, $in) && $m[$k] = $in[$k] === '' ? null : $in[$k];
        }
        if (isset($in['display_name'])) {
            $m['display_name'] = array_merge($m['display_name'] ?? [], array_intersect_key((array) $in['display_name'], ['ar' => 1, 'en' => 1]));
        }
        if (isset($in['contact'])) {
            $m['contact'] = array_merge($m['contact'] ?? [], array_intersect_key((array) $in['contact'], ['name' => 1, 'email' => 1, 'phone' => 1]));
        }
        isset($in['iban']) && $m['iban'] = Iban::normalize($in['iban']);
        isset($in['holder_name']) && $m['holder_name'] = $in['holder_name'];
        isset($in['metadata']) && $m['metadata'] = (array) $in['metadata'];
        if (isset($in['branding'])) { // "" يمسح اللون
            $b = array_merge((array) ($m['branding'] ?? []), array_intersect_key((array) $in['branding'], ['color' => 1, 'color_dark' => 1]));
            $m['branding'] = array_filter($b, fn ($v) => $v !== '' && $v !== null) ?: null;
        }

        return $m;
    }

    private function requirements(array $m): array
    {
        $needed = array_values(array_filter(self::DOC_TYPES, fn ($t) => $t !== 'vat_certificate' || filled($m['vat_number'] ?? null)));
        $due = [];
        foreach ($needed as $type) {
            $latest = null;
            foreach ($m['documents'] as $d) {
                $d['type'] === $type && $latest = $d;
            }
            if (! $latest || $latest['status'] === 'rejected' || in_array($type, $m['stale'], true)) {
                $due[] = $type;
            }
        }

        // كالعقد الحي (TAS-3093): قائمة مسطحة بالمستندات المطلوبة الآن
        return array_map(fn ($t) => 'document.'.$t, $due);
    }

    private function present(array $m): array
    {
        return [
            'object' => 'merchant', 'id' => $m['id'], 'reference' => $m['reference'], 'livemode' => false, 'status' => $m['status'],
            'legal_name' => $m['legal_name'], 'display_name' => $m['display_name'] ?? null, 'logo_url' => $m['logo_url'] ?? null, 'branding' => $m['branding'] ?? null,
            'cr_number' => $m['cr_number'] ?? null, 'freelance_number' => $m['freelance_number'] ?? null, 'vat_number' => $m['vat_number'] ?? null,
            'bank_account' => ['iban_last4' => substr($m['iban'], -4), 'holder_name' => $m['holder_name'] ?? $m['legal_name']], 'contact' => $m['contact'] ?? null, 'capabilities' => $m['capabilities'], 'limits' => $m['limits'],
            'requirements' => $this->requirements($m), 'metadata' => $m['metadata'] ?? (object) [], 'created_at' => $m['created_at'],
        ];
    }

    public function find(string $id): ?array
    {
        $m = Cache::get(self::PREFIX.'m:'.$id);

        return is_array($m) && $m['client'] === $this->clientId ? $m : null;
    }

    private function save(array $m): void
    {
        Cache::forever(self::PREFIX.'m:'.$m['id'], $m);
    }

    private function invalid(string $param, string $message): array
    {
        return [422, $this->errorBody('parameter_invalid', $message, 'invalid_request_error', ['param' => $param])];
    }

    private function missing(string $what, string $id): array
    {
        return [404, $this->errorBody('resource_missing', 'No such '.$what.': '.$id, 'invalid_request_error')];
    }

    private function errorBody(string $code, string $message, string $type, array $extra = []): array
    {
        return ['error' => ['type' => $type, 'code' => $code, 'message' => $message] + $extra];
    }
}
