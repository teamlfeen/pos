<?php

namespace App\PublicApi;

use App\Models\CustomerGroup;
use App\Models\Establishment;
use App\Models\Party;
use App\Models\User;
use App\Services\Loyalty;
use App\Services\PartyPhones;
use App\Support\Currency;
use App\Wallet\CustomerHub;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * العملاء والولاء في الواجهة البرمجية العامة (TAS-3371، المرحلة 2).
 * العميل طرف is_customer، والجوال فريد في المنشأة (PartyPhones) فلا ينشئ التكامل عميلًا مكررًا.
 * balance = المستحق على العميل (موجب) أو له (سالب)، والولاء من دفاتر المنشأة نفسها.
 */
class Customers
{
    public function __construct(private Establishment $est) {}

    public function query()
    {
        return Party::query()->where('parties.establishment_id', $this->est->id)->where('parties.is_customer', true);
    }

    public function find(string $id, string $param = 'customer'): Party
    {
        return $this->query()->where('public_id', $id)->first()
            ?? throw new ApiError(404, 'invalid_request_error', 'resource_missing', __('العميل غير موجود.'), $param);
    }

    public function present(Party $p, bool $full = false): array
    {
        $p->loadMissing('group:id,public_id');
        $out = [
            'id' => $p->public_id, 'object' => 'customer', 'code' => $p->code, 'kind' => $p->kind, 'name' => $p->name,
            'phone' => $p->phone, 'email' => $p->email, 'gender' => $p->gender, 'birth_date' => $p->birth_date?->toDateString(),
            'vat_number' => $p->vat_number, 'cr_number' => $p->cr_number, 'group' => $p->group?->public_id,
            'credit_limit' => Catalog::money($p->credit_limit), 'balance' => Catalog::money($p->balance), 'currency' => Currency::code($this->est->currency),
            'loyalty_points' => Loyalty::enabled($this->est) ? (int) $p->loyalty_points : null,
            'notes' => $p->notes,
            'created_at' => $p->created_at?->toIso8601ZuluString(), 'updated_at' => $p->updated_at?->toIso8601ZuluString(),
        ];
        if ($full) {
            $out['wallet'] = $this->wallet($p);
        }

        return $out;
    }

    /** رصيد العميل في المنشأة: النقاط وقيمتها، وبطاقات الهدية والقسائم، والرصيد الدائن */
    public function wallet(Party $p): array
    {
        $loyalty = Loyalty::enabled($this->est) ? Loyalty::settings($this->est) : null;
        $cards = CustomerHub::cards($p);

        return [
            'points' => $loyalty ? (int) $p->loyalty_points : null,
            'points_value' => $loyalty ? Catalog::money((int) $p->loyalty_points * $loyalty['point_value']) : null,
            'gift_card_balance' => Catalog::money($cards->where('type', '!=', 'promo')->sum('balance')),
            'voucher_balance' => Catalog::money($cards->where('type', 'promo')->sum('balance')),
            'credit' => Catalog::money(max(0, -(float) $p->balance)),
        ];
    }

    /** الإنشاء أو التعديل الجزئي: الجوال يُوحَّد (05xxxxxxxx) ويُرفض المكرر برقم العميل الحالي */
    public function save(array $in, ?Party $p = null): Party
    {
        if (array_key_exists('phone', $in)) {
            $in['phone'] = PartyPhones::normalize($in['phone']);
        }
        $d = Validator::make($in, [
            'kind' => [$p ? 'sometimes' : 'nullable', Rule::in(array_keys(Party::KINDS))],
            'name' => [$p ? 'sometimes' : 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'regex:/^05\d{8}$/'], 'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'gender' => ['sometimes', 'nullable', Rule::in(array_keys(Party::GENDERS))], 'birth_date' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before:today'],
            'vat_number' => ['sometimes', 'nullable', 'digits:15'], 'cr_number' => ['sometimes', 'nullable', 'string', 'max:20'],
            'group' => ['sometimes', 'nullable', 'string', 'max:40'], 'credit_limit' => ['sometimes', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ], ['phone.regex' => __('يجب أن يكون رقم الجوال سعوديًا (05xxxxxxxx).')])->validate();

        $attrs = collect($d)->only(['kind', 'name', 'phone', 'email', 'gender', 'birth_date', 'vat_number', 'cr_number', 'credit_limit', 'notes'])->all();
        if (array_key_exists('group', $d)) {
            $attrs['customer_group_id'] = blank($d['group']) ? null : (CustomerGroup::where('establishment_id', $this->est->id)->where('public_id', $d['group'])->value('id')
                ?? throw new ApiError(422, 'invalid_request_error', 'group_missing', __('مجموعة العملاء غير موجودة.'), 'group'));
        }
        if (($attrs['kind'] ?? $p?->kind ?? 'individual') === 'individual') {
            $attrs['vat_number'] = $attrs['cr_number'] = null; // الفرد بلا رقم ضريبي ولا سجل كما في صفحة العميل
        }
        if (filled($attrs['phone'] ?? null) && ($owner = PartyPhones::owner($this->est->id, $attrs['phone'], $p?->id))) {
            throw new ApiError(409, 'invalid_request_error', 'phone_taken', __('الجوال مسجّل لعميل آخر (:id).', ['id' => $owner->public_id]), 'phone');
        }

        return DB::transaction(function () use ($p, $attrs) {
            if ($p) {
                $p->update($attrs);
            } else {
                $p = Party::create($attrs + ['establishment_id' => $this->est->id, 'kind' => 'individual', 'is_customer' => true, 'balance' => 0]);
            }

            return $p->fresh();
        });
    }

    /** إضافة نقاط أو خصمها يدويًا (points موجب أو سالب) بسبب يظهر في سجل نقاط العميل */
    public function adjustPoints(Party $p, array $in, User $actor): array
    {
        if (! Loyalty::enabled($this->est)) {
            throw new ApiError(409, 'invalid_request_error', 'loyalty_disabled', __('برنامج الولاء غير مفعّل في المنشأة.'));
        }
        $d = Validator::make($in, ['points' => ['required', 'integer', 'not_in:0', 'min:-1000000', 'max:1000000'], 'note' => ['required', 'string', 'max:255']])->validate();
        app(Loyalty::class)->adjust($p, (int) $d['points'], $d['note'], $actor);

        return $this->wallet($p->fresh());
    }
}
