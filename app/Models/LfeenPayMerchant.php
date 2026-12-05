<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** المنشأة لدى بوابة دفع لفين في بيئة واحدة (TAS-2851). الحقول نسخة مما يُرجعه لفين في آخر مزامنة */
class LfeenPayMerchant extends Model
{
    protected $guarded = ['id'];

    public const STATUSES = [
        'pending_review' => ['قيد المراجعة لدى لفين', 'badge-warn'],
        'active' => ['مفعّلة للدفع', 'badge-good'],
        'restricted' => ['مقيّدة', 'badge-warn'],
        'suspended' => ['موقوفة', 'badge-bad'],
    ];

    public const DOCUMENTS = [
        'commercial_registration' => 'السجل التجاري أو وثيقة العمل الحر',
        'vat_certificate' => 'شهادة التسجيل في ضريبة القيمة المضافة',
        'iban_letter' => 'خطاب الآيبان من البنك',
        'authorized_id' => 'هوية المفوض بالتوقيع',
    ];

    public const DOCUMENT_STATUSES = [
        'pending_review' => ['قيد المراجعة', 'badge-warn'],
        'accepted' => ['مقبول', 'badge-good'],
        'rejected' => ['مرفوض', 'badge-bad'],
    ];

    public const CAPABILITIES = ['card' => 'بطاقات فيزا وماستركارد', 'mada' => 'مدى', 'apple_pay' => 'Apple Pay'];

    /** القدرة مفعّلة لدى لفين (card | mada | apple_pay | tabby | tamara) */
    public function can(string $capability): bool
    {
        return $this->isActive() && $this->capabilityStatus($capability) === 'active';
    }

    /** حالة القدرة: العقد الحي يرسلها نصًا {"card":"active"} (TAS-3093)، والقديم {"card":{"status":"active"}} */
    public function capabilityStatus(string $capability): ?string
    {
        $c = ((array) $this->capabilities)[$capability] ?? null;

        return is_array($c) ? ($c['status'] ?? null) : $c;
    }

    protected function casts(): array
    {
        return [
            'capabilities' => 'array', 'limits' => 'array', 'requirements' => 'array', 'documents' => 'array',
            'return_domains' => 'array', 'sent' => 'array', 'last_error' => 'array', 'synced_at' => 'datetime',
        ];
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function registered(): bool
    {
        return (bool) $this->merchant_id;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function statusLabel(): string
    {
        return $this->registered() ? __(self::STATUSES[$this->status][0] ?? (string) $this->status) : __('لم تُسجَّل بعد');
    }

    public function statusBadge(): string
    {
        return self::STATUSES[$this->status][1] ?? '';
    }

    /** المستندات المطلوبة التي لم تُرفع أو رُفضت @return list<string> */
    public function documentsDue(): array
    {
        $req = (array) $this->requirements;
        if (array_is_list($req)) {
            // العقد الحي (TAS-3093): قائمة مسطحة ["document.commercial_registration", …]
            return array_values(array_map(fn ($r) => substr($r, 9), array_filter($req, fn ($r) => is_string($r) && str_starts_with($r, 'document.'))));
        }

        return array_values((array) ($req['documents_due'] ?? []));
    }

    /** آخر مستند من كل نوع @return array<string, array> */
    public function latestDocuments(): array
    {
        $out = [];
        foreach ((array) $this->documents as $d) {
            $out[$d['type']] = $d;
        }

        return $out;
    }

    /** حد العملية بالريال من الهللات */
    public function limitSar(string $key): ?float
    {
        $v = data_get($this->limits, $key);

        return is_numeric($v) ? round($v / 100, 2) : null;
    }
}
