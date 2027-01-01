<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\User;
use App\Support\DocumentNumber;
use App\Support\GiftCardArt;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * بطاقات الهدايا والقسائم:
 * - البيع/الشحن: قبض بالصندوق (حركة gift_card ← 2109)، بدون ضريبة لأنها قسيمة متعددة الأغراض؛ الضريبة على فاتورة الاستخدام.
 * - الترويجية: بدون قبض، مصروف 5224 مقابل الالتزام.
 * - الاستخدام: طريقة دفع gift_card في الفاتورة (يقفل الالتزام مقابل الذمة داخل قيد الفاتورة).
 * - المرتجع: يرجع للبطاقة نفسها (لو سارية) أو يصدر «رصيد استرجاع» جديد بدل النقد.
 * - الانتهاء/الإلغاء بدون رد: الرصيد يصير إيراد 4221 (والترويجي يعكس المصروف).
 */
class GiftCardService
{
    public const MAX_AMOUNT = 50000;

    public function __construct(private readonly PaymentRecorder $payments) {}

    private function tz(): string
    {
        return config('app.display_timezone');
    }

    public static function settings(Establishment $est): array
    {
        return ['validity_months' => 12, 'require_pin' => false, 'design' => null, ...($est->settings['gift_cards'] ?? [])];
    }

    /** رقم 16 خانة يبدأ بـ 60 وآخره رقم تحقق Luhn (يُقرأ بأي قارئ باركود ويُكشف الخطأ في الإدخال اليدوي) */
    public function generateCode(int $establishmentId): string
    {
        do {
            $body = '60'.str_pad((string) random_int(0, 9_999_999_999_999), 13, '0', STR_PAD_LEFT);
            $code = $body.self::luhn($body);
        } while (GiftCard::where('establishment_id', $establishmentId)->where('code', $code)->exists());

        return $code;
    }

    public static function luhn(string $body): int
    {
        $sum = 0;
        foreach (array_reverse(str_split($body)) as $i => $d) {
            $d = (int) $d * ($i % 2 === 0 ? 2 : 1);
            $sum += $d > 9 ? $d - 9 : $d;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function validCode(string $code): bool
    {
        return (bool) preg_match('/^\d{16}$/', $code) && self::luhn(substr($code, 0, 15)) === (int) $code[15];
    }

    // ───────────────────────── الإصدار ─────────────────────────

    /**
     * بيع بطاقة (أو عدة بطاقات بنفس القيمة) من الصندوق.
     *
     * @param  array{amount:float, quantity?:int, method:string, payment_terminal_id?:int, financial_account_id?:int, reference?:string, party_id?:int, recipient_name?:string, recipient_phone?:string, message?:string, expires_on?:string}  $d
     * @return Collection<int, GiftCard>
     */
    public function sell(CashRegister $register, array $d, User $user): Collection
    {
        $register->loadMissing('branch.establishment', 'openSession');
        if (! $register->openSession) {
            throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
        }
        $amount = $this->amount($d['amount'] ?? 0);
        $qty = max(1, min(100, (int) ($d['quantity'] ?? 1)));
        $est = $register->branch->establishment;

        return DB::transaction(function () use ($register, $d, $user, $amount, $qty, $est) {
            $batch = $qty > 1 ? DocumentNumber::next($est->id, null, 'gift_card_batch') : null;
            $cards = collect();
            for ($i = 0; $i < $qty; $i++) {
                $card = $this->newCard($est, $register->branch_id, 'gift', $amount, $d, $user, ['cash_register_id' => $register->id, 'batch' => $batch]);
                $movement = $this->payments->record($register, 'in', ['amount' => $amount] + $d, 'gift_card', $user, $card, $card->party_id,
                    'بيع بطاقة هدية '.$card->maskedCode().($card->recipient_name ? ' — '.$card->recipient_name : ''));
                $this->log($card, 'issue', $amount, $user, ['cash_movement_id' => $movement->id, 'branch_id' => $register->branch_id]);
                $cards->push($card);
            }

            return $cards;
        });
    }

    /** قسائم ترويجية مجانية (حملة/تعويض عميل): مصروف تسويق مقابل الالتزام */
    public function issuePromo(Establishment $est, ?int $branchId, array $d, User $user): Collection
    {
        $amount = $this->amount($d['amount'] ?? 0);
        $qty = max(1, min(500, (int) ($d['quantity'] ?? 1)));

        return DB::transaction(function () use ($est, $branchId, $d, $user, $amount, $qty) {
            $batch = $qty > 1 ? DocumentNumber::next($est->id, null, 'gift_card_batch') : null;
            $cards = collect();
            for ($i = 0; $i < $qty; $i++) {
                $card = $this->newCard($est, $branchId, 'promo', $amount, $d, $user, ['batch' => $batch]);
                $this->log($card, 'issue', $amount, $user, ['counter' => 'gift_card_promo', 'branch_id' => $branchId, 'note' => $d['note'] ?? 'قسيمة ترويجية']);
                $cards->push($card);
            }

            return $cards;
        });
    }

    /** رصيد استرجاع: يصدر من إشعار المرتجع بدل رد النقد (القيد داخل قيد الإشعار) */
    public function issueCredit(Invoice $note, float $amount, User $user): GiftCard
    {
        $note->loadMissing('establishment', 'party');
        $card = $this->newCard($note->establishment, $note->branch_id, 'credit', $this->amount($amount), [
            'party_id' => $note->party_id, 'recipient_name' => $note->party?->name ?? $note->buyer_name, 'recipient_phone' => $note->party?->phone,
        ], $user, ['invoice_id' => $note->id, 'cash_register_id' => $note->cash_register_id]);
        $this->log($card, 'issue', (float) $card->initial_amount, $user, ['invoice_id' => $note->id, 'branch_id' => $note->branch_id, 'note' => 'رصيد استرجاع — '.$note->number]);

        return $card;
    }

    /** رصيد شراء من نقاط الإحالة (TAS-2974): بطاقة رصيد باسم العميل، والقيد مصروف الولاء ↔ التزام البطاقات */
    public function issueFromPoints(Establishment $est, Party $party, float $amount, ?User $user, string $note): GiftCard
    {
        $card = $this->newCard($est, null, 'credit', $this->amount($amount), [
            'party_id' => $party->id, 'recipient_name' => $party->name, 'recipient_phone' => $party->phone,
        ], $user);
        $this->log($card, 'issue', (float) $card->initial_amount, $user, ['counter' => 'loyalty_expense', 'note' => $note]);

        return $card;
    }

    /**
     * شحن الرصيد المدفوع مسبقًا بدفعة إلكترونية مؤكدة (TAS-3372): بطاقة العميل الوحيدة من نوع prepaid (تُنشأ عند أول شحن بلا انتهاء ولا رمز سري)،
     * وحركة قبض بالتحويل على حساب مدفوعات المتجر مقابل التزام البطاقات (2109)، خارج الوردية. يُستدعى داخل معاملة الدفع.
     */
    public function topUpOnline(Party $party, CashRegister $register, float $amount, array $pay, User $user): GiftCard
    {
        $est = $register->branch->establishment;
        $card = GiftCard::where('establishment_id', $est->id)->where('party_id', $party->id)->where('type', 'prepaid')
            ->whereIn('status', ['active', 'redeemed'])->lockForUpdate()->orderBy('id')->first();
        $method = ['method' => 'transfer', 'amount' => $amount] + $pay;
        if (! $card) {
            $card = $this->newCard($est, null, 'prepaid', $this->amount($amount), ['party_id' => $party->id, 'no_expiry' => true], $user, ['pin' => null]);
            $movement = $this->payments->record($register, 'in', $method, 'gift_card', $user, $card, $party->id, 'شحن رصيد مدفوع مسبقًا '.$card->maskedCode().' — '.$party->name);
            $this->log($card, 'issue', $amount, $user, ['cash_movement_id' => $movement->id, 'branch_id' => $register->branch_id, 'note' => 'شحن من حساب العميل']);

            return $card;
        }
        if ((float) $card->balance + $amount > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount' => __('الحد الأعلى لرصيد البطاقة :max.', ['max' => number_format(self::MAX_AMOUNT)])]);
        }
        $movement = $this->payments->record($register, 'in', $method, 'gift_card', $user, $card, $party->id, 'شحن رصيد مدفوع مسبقًا '.$card->maskedCode().' — '.$party->name);
        $card->update(['balance' => round((float) $card->balance + $amount, 2), 'status' => 'active']);
        $this->log($card, 'topup', $amount, $user, ['cash_movement_id' => $movement->id, 'branch_id' => $register->branch_id, 'note' => 'شحن من حساب العميل']);

        return $card;
    }

    /** مدد الصلاحية الجاهزة في نافذتي الإصدار (بالأشهر)، ثم «بدون انتهاء» و«تاريخ محدد» */
    public const VALIDITY_MONTHS = [3, 6, 12, 24, 36];

    /**
     * يحوّل اختيار الصلاحية (validity) إلى expires_on أو no_expiry:
     * فارغ = الافتراضي من الإعدادات (أو expires_on إن أُرسل)، وعدد = أشهر من اليوم، وnone = بدون انتهاء، وcustom = التاريخ المكتوب
     */
    public function resolveValidity(array $d): array
    {
        $v = (string) ($d['validity'] ?? '');
        if ($v === 'none') {
            return ['expires_on' => null, 'no_expiry' => true] + $d;
        }
        if (ctype_digit($v)) {
            return ['expires_on' => now($this->tz())->addMonthsNoOverflow((int) $v)->toDateString()] + $d;
        }

        return $d; // الافتراضي (أو تاريخ أُرسل مباشرة) و«تاريخ محدد»
    }

    private function newCard(Establishment $est, ?int $branchId, string $type, float $amount, array $d, ?User $user, array $extra = []): GiftCard
    {
        $months = (int) self::settings($est)['validity_months'];
        $party = ! empty($d['party_id']) ? Party::where('establishment_id', $est->id)->find($d['party_id']) : null;

        return GiftCard::create([
            'establishment_id' => $est->id, 'branch_id' => $branchId, 'code' => $this->generateCode($est->id), 'public_token' => \Illuminate\Support\Str::random(32),
            'pin' => self::settings($est)['require_pin'] ? str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT) : null,
            'type' => $type, 'status' => 'active', 'initial_amount' => $amount, 'balance' => $amount,
            'party_id' => $party?->id, 'recipient_name' => $d['recipient_name'] ?? $party?->name, 'recipient_phone' => $d['recipient_phone'] ?? $party?->phone,
            'message' => $d['message'] ?? null,
            'design' => isset(GiftCardArt::DESIGNS[$d['design'] ?? '']) ? $d['design'] : GiftCardArt::suggest($est),
            'expires_on' => ! empty($d['no_expiry']) ? null : ($d['expires_on'] ?? ($months > 0 ? now($this->tz())->addMonthsNoOverflow($months)->toDateString() : null)),
            'user_id' => $user?->id, ...$extra,
        ]);
    }

    // ───────────────────────── الاستخدام ─────────────────────────

    /** البحث عن بطاقة بالرقم (مع التحقق من الرمز السري لو مفعّل) */
    public function find(int $establishmentId, ?string $code, ?string $pin = null, bool $checkPin = true): GiftCard
    {
        $code = GiftCard::normalize($code);
        $card = $code !== '' ? GiftCard::where('establishment_id', $establishmentId)->where('code', $code)->first() : null;
        if (! $card) {
            throw ValidationException::withMessages(['gift_card' => preg_match('/^\d{16}$/', $code) && ! self::validCode($code) ? __('رقم البطاقة غير صحيح — تأكد من الأرقام.') : __('البطاقة غير موجودة.')]);
        }
        if ($checkPin && $card->pin && $card->pin !== trim((string) $pin)) {
            throw ValidationException::withMessages(['gift_card' => __('الرمز السري للبطاقة غير صحيح.')]);
        }

        return $card;
    }

    /** سبب عدم صلاحية البطاقة للاستخدام (null = صالحة) */
    public static function problem(GiftCard $card): ?string
    {
        return match (true) {
            $card->status === 'cancelled' => __('البطاقة ملغاة.'),
            $card->status === 'expired' || $card->isExpired() => ($card->expires_on ? __('انتهت صلاحية البطاقة في :date.', ['date' => $card->expires_on->format('Y-m-d')]) : __('انتهت صلاحية البطاقة.')),
            (float) $card->balance <= 0 => __('رصيد البطاقة مستخدم بالكامل.'),
            default => null,
        };
    }

    /** خصم مبلغ من البطاقة لفاتورة (داخل transaction البيع، بقفل الصف) */
    public function redeem(Invoice $invoice, int $cardId, float $amount, User $user): GiftCard
    {
        $card = GiftCard::where('establishment_id', $invoice->establishment_id)->lockForUpdate()->findOrFail($cardId);
        if ($problem = self::problem($card)) {
            throw ValidationException::withMessages(['payments' => $problem]);
        }
        $amount = round($amount, 2);
        if ($amount - (float) $card->balance > 0.004) {
            throw ValidationException::withMessages(['payments' => __('رصيد البطاقة :code هو :balance فقط.', ['code' => $card->maskedCode(), 'balance' => number_format((float) $card->balance, 2)])]);
        }
        $card->balance = round((float) $card->balance - $amount, 2);
        $card->status = $card->balance <= 0 ? 'redeemed' : 'active';
        $card->last_used_at = now();
        $card->party_id ??= $invoice->party_id;
        $card->save();
        $this->log($card, 'redeem', -$amount, $user, ['invoice_id' => $invoice->id, 'branch_id' => $invoice->branch_id, 'note' => $invoice->number]);

        return $card;
    }

    /**
     * رد مبلغ في مرتجع: للبطاقة اللي انسدد منها لو ما انتهت/انلغت، وإلا رصيد استرجاع جديد.
     * card_id = null → رصيد استرجاع جديد دائمًا.
     */
    public function refund(Invoice $note, ?int $cardId, float $amount, User $user): GiftCard
    {
        $card = $cardId ? GiftCard::where('establishment_id', $note->establishment_id)->lockForUpdate()->find($cardId) : null;
        if (! $card || in_array($card->status, ['cancelled', 'expired'], true) || $card->isExpired()) {
            return $this->issueCredit($note, $amount, $user);
        }
        $card->balance = round((float) $card->balance + $amount, 2);
        $card->status = 'active';
        $card->save();
        $this->log($card, 'refund', $amount, $user, ['invoice_id' => $note->id, 'branch_id' => $note->branch_id, 'note' => 'مرتجع '.$note->number]);

        return $card;
    }

    /** البطاقة اللي انسدد منها أكبر مبلغ في الفاتورة الأصلية (للرد عليها) */
    public function paidWith(Invoice $original): ?int
    {
        return $original->payments()->where('method', 'gift_card')->whereNotNull('gift_card_id')->orderByDesc('amount')->value('gift_card_id');
    }

    // ───────────────────────── الإدارة ─────────────────────────

    public function topUp(GiftCard $card, CashRegister $register, array $d, User $user): GiftCard
    {
        $register->loadMissing('branch', 'openSession');
        if (! $register->openSession) {
            throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
        }
        $amount = $this->amount($d['amount'] ?? 0);

        return DB::transaction(function () use ($card, $register, $d, $user, $amount) {
            // الحالة والرصيد بعد القفل: شحن تزامن مع إلغاء البطاقة لا يعيدها نشطة (BUG-4333)
            $card = GiftCard::lockForUpdate()->find($card->id);
            if (! in_array($card->type, ['gift', 'prepaid'], true) || ! in_array($card->status, ['active', 'redeemed'], true) || $card->isExpired()) {
                throw ValidationException::withMessages(['amount' => __('الشحن متاح لبطاقات الهدايا السارية فقط.')]);
            }
            if ((float) $card->balance + $amount > self::MAX_AMOUNT) {
                throw ValidationException::withMessages(['amount' => __('الحد الأعلى لرصيد البطاقة :max.', ['max' => number_format(self::MAX_AMOUNT)])]);
            }
            $movement = $this->payments->record($register, 'in', ['amount' => $amount] + $d, 'gift_card', $user, $card, $card->party_id, 'شحن '.GiftCard::TYPES[$card->type].' '.$card->maskedCode());
            $card->update(['balance' => round((float) $card->balance + $amount, 2), 'status' => 'active']);
            $this->log($card, 'topup', $amount, $user, ['cash_movement_id' => $movement->id, 'branch_id' => $register->branch_id]);

            return $card;
        });
    }

    /**
     * إلغاء البطاقة: برد الرصيد للعميل من الصندوق (بطاقة مباعة/رصيد استرجاع) أو بدون رد
     * (الترويجية تعكس المصروف، وغيرها يصير إيراد أرصدة غير مستخدمة).
     */
    public function cancel(GiftCard $card, User $user, string $note, ?CashRegister $register = null, array $pay = []): GiftCard
    {
        return DB::transaction(function () use ($card, $user, $note, $register, $pay) {
            $card = GiftCard::lockForUpdate()->find($card->id);
            if (in_array($card->status, ['cancelled', 'expired'], true)) {
                throw ValidationException::withMessages(['note' => __('البطاقة :status مسبقًا.', ['status' => __(GiftCard::STATUSES[$card->status])])]);
            }
            if ($register && $card->type === 'promo') {
                throw ValidationException::withMessages(['method' => __('لا يُرد رصيد القسيمة الترويجية نقدًا.')]);
            }
            $balance = (float) $card->balance;
            $extra = ['note' => $note, 'branch_id' => $register?->branch_id ?? $card->branch_id];
            if ($balance > 0 && $register) {
                $register->loadMissing('branch', 'openSession');
                if (! $register->openSession) {
                    throw ValidationException::withMessages(['cash_register_id' => __('افتح وردية على الصندوق أولًا.')]);
                }
                $extra['cash_movement_id'] = $this->payments->record($register, 'out', ['amount' => $balance] + $pay, 'gift_card_refund', $user, $card, $card->party_id,
                    'استرداد رصيد بطاقة '.$card->maskedCode().' — '.$note)->id;
            } else {
                $extra['counter'] = $card->type === 'promo' ? 'gift_card_promo' : 'gift_card_breakage';
            }
            $card->update(['balance' => 0, 'status' => 'cancelled']);
            $this->log($card, 'cancel', -$balance, $user, $extra);

            return $card;
        });
    }

    public function extend(GiftCard $card, string $date, User $user): GiftCard
    {
        return DB::transaction(fn () => $this->extendLocked(GiftCard::lockForUpdate()->findOrFail($card->id), $date, $user));
    }

    /** التمديد بعد القفل: بطاقة أنهاها أمر الانتهاء أو أُلغيت من جهاز آخر لا تُمدَّد (BUG-4349) */
    private function extendLocked(GiftCard $card, string $date, User $user): GiftCard
    {
        if ($card->status === 'cancelled') {
            throw ValidationException::withMessages(['expires_on' => __('البطاقة ملغاة.')]);
        }
        if ($card->status === 'expired') {
            throw ValidationException::withMessages(['expires_on' => __('انتهت البطاقة وتحوّل رصيدها لإيراد — أصدر بطاقة جديدة بدلها.')]);
        }
        $old = $card->expires_on?->format('Y-m-d') ?? 'بدون';
        $card->update(['expires_on' => $date]);
        $this->log($card, 'extend', 0, $user, ['note' => 'من '.$old.' إلى '.$date]);

        return $card;
    }

    /** إنهاء البطاقات اللي فات تاريخها وعليها رصيد (يوميًا) */
    public function expire(?int $establishmentId = null): int
    {
        $today = now($this->tz())->toDateString();
        $count = 0;
        GiftCard::where('status', 'active')->whereNotNull('expires_on')->where('expires_on', '<', $today)
            ->when($establishmentId, fn ($q) => $q->where('establishment_id', $establishmentId))
            ->each(function (GiftCard $card) use (&$count, $today) {
                DB::transaction(function () use ($card, &$count, $today) {
                    // الرصيد والحالة والتاريخ بعد القفل: سداد أو تمديد أو إلغاء جرى بعد قراءة القائمة لا يُكتب فوقه (BUG-4349)
                    $card = GiftCard::lockForUpdate()->find($card->id);
                    if (! $card || $card->status !== 'active' || ! $card->expires_on || $card->expires_on->format('Y-m-d') >= $today) {
                        return;
                    }
                    $balance = (float) $card->balance;
                    $card->update(['balance' => 0, 'status' => 'expired']);
                    if ($balance > 0) {
                        $this->log($card, 'expire', -$balance, null, ['counter' => $card->type === 'promo' ? 'gift_card_promo' : 'gift_card_breakage', 'branch_id' => $card->branch_id, 'note' => 'انتهت الصلاحية '.$card->expires_on->format('Y-m-d')]);
                    }
                    $count++;
                });
            });

        return $count;
    }

    private function amount($v): float
    {
        $amount = round((float) $v, 2);
        if ($amount <= 0 || $amount > self::MAX_AMOUNT) {
            throw ValidationException::withMessages(['amount' => __('قيمة البطاقة بين 1 و:max.', ['max' => number_format(self::MAX_AMOUNT)])]);
        }

        return $amount;
    }

    private function log(GiftCard $card, string $type, float $amount, ?User $user, array $extra = []): GiftCardTransaction
    {
        return GiftCardTransaction::create([
            'establishment_id' => $card->establishment_id, 'gift_card_id' => $card->id, 'type' => $type,
            'amount' => round($amount, 2), 'balance_after' => (float) $card->balance, 'user_id' => $user?->id, ...$extra,
        ]);
    }
}
