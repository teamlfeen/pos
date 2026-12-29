<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\FinancialAccount;
use App\Models\PaymentAttachment;
use App\Models\PaymentTerminal;
use App\Models\User;
use App\Support\SalesPolicy;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * طرق الدفع (TAS-2696): شجرة من مستويين، النوع ثم الطريقة.
 * النوع ثابت (نقد، شبكة، تحويل بنكي، محفظة، اشترِ الآن وادفع لاحقًا، شيك)، والطرق تحته هي الحسابات المالية
 * وأجهزة الشبكة نفسها، فلا تتغير القيود ولا الأرصدة. لكل طريقة حقول ومرفقات يطلبها المالك
 * (إجبارية أو اختيارية)، وبلا إعداد خاص تتبع إعداد النوع، وبلا إعداد للنوع تتبع الافتراضي هنا.
 */
class PaymentMethods
{
    /** النوع => [الاسم، الوصف، أيقونة SVG path] */
    public const TYPES = [
        'cash' => ['نقد', 'نقدية الصناديق في كل فرع، وعهدة المندوبين.', 'M3 7h18v10H3zM12 15a3 3 0 100-6 3 3 0 000 6zM6 10v.01M18 14v.01'],
        'card' => ['شبكة', 'أجهزة الشبكة (مدى والبطاقات): كل جهاز طريقة، وتُحوَّل مبالغه إلى الحساب البنكي المرتبط به.', 'M3 6h18v12H3zM3 10h18M7 15h3'],
        'bank' => ['تحويل بنكي', 'الحسابات البنكية التي يُحوَّل إليها: الراجحي، والأهلي، والرياض…', 'M3 10h18M5 10v8m4-8v8m6-8v8m4-8v8M3 21h18M12 3l9 5H3z'],
        'wallet' => ['محفظة', 'المحافظ الإلكترونية التي تستقبل المدفوعات من الجوال.', 'M4 7h14a2 2 0 012 2v8a2 2 0 01-2 2H4zM4 7l10-3v3M16 13h.01'],
        'bnpl' => ['اشترِ الآن وادفع لاحقًا', 'تابي وتمارا وأمثالهما: يقسّط العميل عندها، والمبلغ مستحق على المزود حتى يحوّله إلى البنك.', 'M12 7v5l3 2M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
        'cheque' => ['شيك', 'الشيكات الواردة والصادرة: رقم الشيك والبنك وتاريخ الاستحقاق مطلوبة دائمًا.', 'M3 7h18v10H3zM6 11h7M6 14h4M15 14h3'],
    ];

    /** الحقل => [الاسم، النوع] (reference يُحفظ في عمود المرجع، والباقي في details) */
    public const FIELDS = [
        'reference' => ['رقم المرجع', 'text'],
        'sender_name' => ['اسم المحوِّل', 'text'],
        'sender_bank' => ['البنك المحوَّل منه', 'text'],
        'transfer_date' => ['تاريخ التحويل', 'date'],
        'card_last4' => ['آخر 4 أرقام من البطاقة', 'last4'],
        'card_scheme' => ['نوع البطاقة', 'card_scheme'],
        'payer_phone' => ['جوال الدافع', 'phone'],
        'payer_id' => ['رقم هوية الدافع', 'id'],
    ];

    /** اسم رقم المرجع حسب النوع */
    public const REFERENCE_LABELS = ['cash' => 'رقم الإيصال', 'card' => 'رقم الموافقة', 'bank' => 'رقم التحويل', 'wallet' => 'رقم العملية', 'bnpl' => 'رقم الطلب', 'cheque' => 'رقم المرجع'];

    public const ATTACHMENTS = [
        'transfer_receipt' => 'إيصال التحويل',
        'card_slip' => 'إيصال الشبكة',
        'order_confirmation' => 'تأكيد الطلب من المزود',
        'cheque_image' => 'صورة الشيك',
        'payer_id_copy' => 'صورة هوية الدافع',
        'other' => 'مرفق آخر',
    ];

    /** ما يُتاح لكل نوع من الحقول والمرفقات */
    public const TYPE_FIELDS = [
        'cash' => ['reference', 'payer_phone', 'payer_id'],
        'card' => ['card_scheme', 'reference', 'card_last4', 'payer_phone'],
        'bank' => ['reference', 'sender_name', 'sender_bank', 'transfer_date', 'payer_phone', 'payer_id'],
        'wallet' => ['reference', 'sender_name', 'payer_phone'],
        'bnpl' => ['reference', 'payer_phone', 'payer_id'],
        'cheque' => ['payer_phone', 'payer_id'],
    ];

    public const TYPE_ATTACHMENTS = [
        'cash' => ['other'],
        'card' => ['card_slip', 'other'],
        'bank' => ['transfer_receipt', 'payer_id_copy', 'other'],
        'wallet' => ['transfer_receipt', 'other'],
        'bnpl' => ['order_confirmation', 'payer_id_copy', 'other'],
        'cheque' => ['cheque_image', 'payer_id_copy', 'other'],
    ];

    /** الافتراضي يطابق السلوك السابق: التحويل والمحفظة والتقسيط برقم مرجع إجباري، والشبكة اختياري */
    public const DEFAULTS = [
        'cash' => [],
        'card' => ['fields' => ['card_scheme' => 'optional', 'reference' => 'optional']],
        'bank' => ['fields' => ['reference' => 'required']],
        'wallet' => ['fields' => ['reference' => 'required']],
        'bnpl' => ['fields' => ['reference' => 'required']],
        'cheque' => [],
    ];

    public const LEVELS = ['optional', 'required'];

    /**
     * أنواع البطاقة في الشبكة (TAS-4134): يختارها الكاشير للجهاز غير المربوط، ويرجعها الجهاز المربوط بنفسه (card_scheme).
     * Apple Pay يُختار يدويًا فقط، فالجهاز المربوط يرجع شبكة البطاقة التي خلفه.
     */
    public const CARD_SCHEMES = ['mada' => 'مدى', 'visa' => 'Visa', 'mastercard' => 'Mastercard', 'applepay' => 'Apple Pay', 'amex' => 'American Express', 'other' => 'أخرى'];

    /** رمز نوع البطاقة من قيمة حرة (التطبيق أو نسخة قديمة): mada أو «مدى» أو MASTER… وnull إن لم يُعرف */
    public static function cardScheme(?string $value): ?string
    {
        $v = strtolower(preg_replace('/[\s_-]+/u', '', (string) $value));

        return match (true) {
            $v === '' => null,
            in_array($v, ['mada', 'مدى'], true) => 'mada',
            in_array($v, ['visa', 'فيزا'], true) => 'visa',
            in_array($v, ['mastercard', 'master', 'mc', 'ماستركارد', 'ماستر'], true) => 'mastercard',
            in_array($v, ['applepay', 'apple', 'أبلباي', 'ابلباي'], true) => 'applepay',
            in_array($v, ['amex', 'americanexpress'], true) => 'amex',
            in_array($v, ['other', 'أخرى', 'اخرى'], true) => 'other',
            default => null,
        };
    }

    /** اسم نوع البطاقة للعرض: من الأنواع اليدوية، وإلا من رموز أجهزة الشبكة */
    public static function cardSchemeLabel(?string $scheme): string
    {
        return $scheme ? (isset(self::CARD_SCHEMES[$scheme]) ? __(self::CARD_SCHEMES[$scheme]) : \App\Models\TerminalTransaction::schemeLabel($scheme)) : __('غير محدد');
    }

    public const MAX_FILE_KB = 5120;

    public const FILE_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'heic', 'pdf'];

    public static function typeOfAccount(FinancialAccount $a): string
    {
        return match ($a->type) {
            'network' => 'card',
            'bank', 'wallet', 'bnpl', 'cash' => $a->type,
            default => 'cheque',
        };
    }

    /** يُبقي المعروف فقط: {fields: {key: optional|required}, attachments: {...}} */
    public static function clean(string $type, ?array $rules): array
    {
        $pick = fn (array $given, array $allowed) => array_filter(array_intersect_key($given, array_flip($allowed)), fn ($v) => in_array($v, self::LEVELS, true));

        return array_filter([
            'fields' => $pick((array) ($rules['fields'] ?? []), self::TYPE_FIELDS[$type] ?? []),
            'attachments' => $pick((array) ($rules['attachments'] ?? []), self::TYPE_ATTACHMENTS[$type] ?? []),
        ]);
    }

    /** إعداد النوع للمنشأة (أو الافتراضي) */
    public static function typeRules(?Establishment $est, string $type): array
    {
        $saved = $est?->settings['payment_types'][$type] ?? null;

        return self::clean($type, is_array($saved) ? $saved : self::DEFAULTS[$type] ?? []);
    }

    /** قواعد الطريقة: إعدادها الخاص، وإلا إعداد النوع. الجهاز المربوط لا يُسأل عن نوع البطاقة، فهو يرجعه بنفسه */
    public static function rulesFor(?Establishment $est, string $type, FinancialAccount|PaymentTerminal|null $leaf = null): array
    {
        $rules = is_array($leaf?->requirements) ? self::clean($type, $leaf->requirements) : self::typeRules($est, $type);
        if ($leaf instanceof PaymentTerminal && $leaf->isIntegrated()) {
            unset($rules['fields']['card_scheme']);
        }

        return $rules;
    }

    /** للواجهات وAPI: الحقول والمرفقات المطلوبة بأسمائها */
    public static function describe(array $rules, string $type): array
    {
        return [
            'fields' => collect($rules['fields'] ?? [])->map(fn ($level, $key) => [
                'key' => $key, 'label' => __($key === 'reference' ? self::REFERENCE_LABELS[$type] : self::FIELDS[$key][0]),
                'input' => self::FIELDS[$key][1], 'required' => $level === 'required',
            ] + ($key === 'card_scheme' ? ['options' => collect(self::CARD_SCHEMES)->map(fn ($l, $k) => ['value' => $k, 'label' => __($l)])->values()->all()] : []))->values()->all(),
            'attachments' => collect($rules['attachments'] ?? [])->map(fn ($level, $key) => [
                'key' => $key, 'label' => __(self::ATTACHMENTS[$key]), 'required' => $level === 'required',
            ])->values()->all(),
        ];
    }

    /** ملخص قصير للقائمة: «رقم التحويل (إجباري)، إيصال التحويل (اختياري)» */
    public static function summary(array $rules, string $type): string
    {
        $d = self::describe($rules, $type);

        return collect([...$d['fields'], ...$d['attachments']])->map(fn ($x) => $x['label'].' ('.($x['required'] ? __('إجباري') : __('اختياري')).')')->implode(__('، '));
    }

    /**
     * خريطة القواعد للواجهات وAPI: cash/transfer حسب رقم الحساب، وcard حسب رقم الجهاز، وcheque للنوع.
     * لكل طريقة {type, fields, attachments}.
     */
    public static function clientMap(Establishment $est, iterable $terminals, iterable $accounts): array
    {
        $map = ['cash' => [], 'card' => [], 'transfer' => [], 'cheque' => ['type' => 'cheque'] + self::describe(self::typeRules($est, 'cheque'), 'cheque')];
        foreach ($accounts as $a) {
            $type = self::typeOfAccount($a);
            $map[$type === 'cash' ? 'cash' : 'transfer'][$a->id] = ['type' => $type] + self::describe(self::rulesFor($est, $type, $a), $type);
        }
        foreach ($terminals as $t) {
            $map['card'][$t->id] = ['type' => 'card'] + self::describe(self::rulesFor($est, 'card', $t instanceof PaymentTerminal ? $t : PaymentTerminal::find($t['id'] ?? $t->id)), 'card');
        }
        $map['cash_default'] = ['type' => 'cash'] + self::describe(self::typeRules($est, 'cash'), 'cash');

        return $map;
    }

    /**
     * شجرة طرق الدفع للمستخدم (API v1): النوع ثم طرقه، ولكل طريقة method وid (الجهاز أو الحساب) وحقولها ومرفقاتها.
     * الأنواع بلا طرق تُحذف، والنقد والشيك طريقة واحدة لكل منهما.
     */
    public static function tree(User $user): array
    {
        $est = $user->establishment;
        $accounts = FinancialAccount::where('establishment_id', $user->establishment_id)->visibleTo($user)->where('is_active', true)
            ->whereNull('custodian_id')->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get();
        $terminals = PaymentTerminal::whereIn('branch_id', $user->branchIds())->where('is_active', true)->orderBy('name')->get();
        $leaf = fn (string $type, string $method, $model, string $name, array $extra = []) => ['method' => $method, 'id' => $model?->id, 'name' => $name] + $extra
            + self::describe(self::rulesFor($est, $type, $model), $type);

        $methods = [
            'cash' => [$leaf('cash', 'cash', null, __('نقد'))],
            'card' => $terminals->map(fn ($t) => $leaf('card', 'card', $t, $t->name, ['branch_id' => $t->branch_id, 'terminal_id' => $t->terminal_id, 'integrated' => $t->isIntegrated()]))->all(),
            'bank' => $accounts->where('type', 'bank')->map(fn ($a) => $leaf('bank', 'transfer', $a, $a->name, ['provider' => $a->bank_name]))->values()->all(),
            'wallet' => $accounts->where('type', 'wallet')->map(fn ($a) => $leaf('wallet', 'transfer', $a, $a->name, ['provider' => $a->bank_name]))->values()->all(),
            'bnpl' => $accounts->where('type', 'bnpl')->map(fn ($a) => $leaf('bnpl', 'transfer', $a, $a->name, ['provider' => $a->bank_name]))->values()->all(),
            'cheque' => [$leaf('cheque', 'cheque', null, __('شيك'))],
        ];

        return collect(self::TYPES)->map(fn ($t, $k) => ['type' => $k, 'label' => __($t[0]), 'methods' => $methods[$k]])
            ->filter(fn ($t) => count($t['methods']))->values()->all();
    }

    /** يقرأ قواعد الحقول والمرفقات من نموذج الإعدادات: req[fields][key] = ''|optional|required */
    public static function fromRequest(string $type, mixed $input): ?array
    {
        if (! is_array($input) || ! empty($input['inherit'])) {
            return null;
        }

        return self::clean($type, $input);
    }

    /**
     * يتحقق من حقول الدفعة ومرفقاتها حسب طريقتها، ويرجعها جاهزة للحفظ:
     * details (القيم غير المرجع)، وattachment_ids (مرفقات مرفوعة يملكها المستخدم وغير مرتبطة).
     * $bag = مفتاح الخطأ الواحد (نقطة البيع: payments)، وبدونه يظهر الخطأ تحت حقله (reference، details.x، attachments.x).
     */
    public function check(CashRegister $register, array $p, User $user, ?string $bag = null, bool $offline = false): array
    {
        $method = $p['method'] ?? null;
        if (! in_array($method, ['cash', 'card', 'transfer', 'cheque'], true) || ! empty($p['system'])) {
            return $p;
        }
        $register->loadMissing('branch.establishment');
        $est = $register->branch->establishment;
        [$type, $leaf, $integrated] = match ($method) {
            'cash' => ['cash', FinancialAccount::find($register->cash_account_id), false],
            'card' => (function () use ($register, $p) {
                $t = app(PaymentRecorder::class)->terminal($register, $p['payment_terminal_id'] ?? null);

                return ['card', $t, $t->isIntegrated()];
            })(),
            'transfer' => (function () use ($register, $p) {
                $a = app(PaymentRecorder::class)->account($register, $p['financial_account_id'] ?? null);

                return [self::typeOfAccount($a), $a, false];
            })(),
            'cheque' => ['cheque', null, false],
        };
        $rules = self::rulesFor($est, $type, $leaf);
        $name = $leaf?->name ?? __(self::TYPES[$type][0]);
        $errors = [];
        $fail = function (string $key, string $msg) use (&$errors, $bag) {
            $errors[$bag ?? $key][] = $msg;
        };

        $given = is_array($p['details'] ?? null) ? $p['details'] : [];
        $details = [];
        foreach ($rules['fields'] ?? [] as $key => $level) {
            $raw = $key === 'reference' ? ($p['reference'] ?? $given['reference'] ?? null) : ($given[$key] ?? null);
            $value = is_scalar($raw) ? trim((string) $raw) : '';
            $label = __($key === 'reference' ? self::REFERENCE_LABELS[$type] : self::FIELDS[$key][0]);
            $errKey = $key === 'reference' ? 'reference' : 'details.'.$key;
            // جهاز الشبكة المربوط يرجع رقم العملية بنفسه
            if ($value === '' && $level === 'required' && ! ($key === 'reference' && $integrated) && ! ($method === 'cheque' && $key === 'reference')) {
                $fail($errKey, __('اكتب :field (:method).', ['field' => $label, 'method' => $name]));

                continue;
            }
            if ($value === '') {
                continue;
            }
            $value = strtr($value, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
            $bad = match (self::FIELDS[$key][1]) {
                'last4' => ! preg_match('/^\d{4}$/', $value) ? __(':field 4 أرقام.', ['field' => $label]) : null,
                'card_scheme' => ($value = self::cardScheme($value) ?? '') === '' ? __('اختر :field.', ['field' => $label]) : null,
                'phone' => ! preg_match('/^(\+?966|0)?5\d{8}$/', preg_replace('/[\s-]/', '', $value)) ? __(':field غير صحيح (مثل 05xxxxxxxx).', ['field' => $label]) : null,
                'id' => ! preg_match('/^[12]\d{9}$/', $value) ? __(':field 10 أرقام تبدأ بـ 1 أو 2.', ['field' => $label]) : null,
                'date' => Validator::make(['d' => $value], ['d' => 'date_format:Y-m-d|before_or_equal:today|after:2000-01-01'])->fails() ? __(':field غير صحيح.', ['field' => $label]) : null,
                default => mb_strlen($value) > 100 ? __(':field أطول من 100 حرف.', ['field' => $label]) : null,
            };
            if ($bad) {
                $fail($errKey, $bad);

                continue;
            }
            $key === 'reference' ? $p['reference'] = $value : $details[$key] = $value;
        }

        $ids = [];
        $files = is_array($p['attachments'] ?? null) ? $p['attachments'] : [];
        foreach ($rules['attachments'] ?? [] as $key => $level) {
            $item = $files[$key] ?? null;
            if ($item instanceof UploadedFile) {
                $item = $this->store($item, $key, $user)->public_id;
            }
            $found = filled($item) && is_scalar($item)
                ? PaymentAttachment::where(['establishment_id' => $user->establishment_id, 'user_id' => $user->id, 'kind' => $key])->whereNull('cash_movement_id')->where('public_id', (string) $item)->first()
                : null;
            if (filled($item) && ! $found) {
                $fail('attachments.'.$key, __('المرفق «:name» غير موجود، أعد رفعه.', ['name' => __(self::ATTACHMENTS[$key])]));
            } elseif (! $found && $level === 'required' && ! $offline) {
                $fail('attachments.'.$key, __('أرفق :name (:method).', ['name' => __(self::ATTACHMENTS[$key]), 'method' => $name]));
            } elseif ($found) {
                $ids[] = $found->id;
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        unset($p['attachments']);
        $p['details'] = $details ?: null;
        $p['attachment_ids'] = $ids;

        return $p;
    }

    /** @param list<array> $payments */
    public function checkAll(CashRegister $register, array $payments, User $user, bool $offline = false): array
    {
        if (! $offline) {
            self::assertShown($register, $payments);
        }

        return array_map(fn ($p) => $this->check($register, $p, $user, 'payments', $offline), $payments);
    }

    /**
     * الطرق التي أخفاها التاجر من نقطة البيع (TAS-2900): «على الحساب» و«اشترِ الآن وادفع لاحقًا» (حساب من نوع bnpl).
     * الفاتورة التي بيعت دون اتصال تُقبل كما هي، لأن البيع تم فعلًا قبل المزامنة.
     */
    public static function assertShown(CashRegister $register, array $payments): void
    {
        $register->loadMissing('branch.establishment');
        $pos = SalesPolicy::for($register->branch->establishment)['pos'];
        if ($pos['credit'] && $pos['bnpl']) {
            return;
        }
        $bnpl = $pos['bnpl'] ? [] : FinancialAccount::query()->where('establishment_id', $register->branch->establishment_id)
            ->where('type', 'bnpl')->pluck('id')->all();
        foreach ($payments as $i => $p) {
            $method = $p['method'] ?? null;
            if ((float) ($p['amount'] ?? 0) <= 0) {
                continue;
            }
            if ($method === 'credit' && ! $pos['credit'] && empty($p['link'])) { // رابط الدفع (TAS-3003) طريقة مستقلة
                throw ValidationException::withMessages(["payments.$i.method" => __('الدفع «على الحساب» غير مفعّل في نقطة البيع.')]);
            }
            if ($method === 'transfer' && in_array((int) ($p['financial_account_id'] ?? 0), $bnpl, true)) {
                throw ValidationException::withMessages(["payments.$i.method" => __('«اشترِ الآن وادفع لاحقًا» غير مفعّل في نقطة البيع.')]);
            }
        }
    }

    /** يرفع ملفًا ويرجعه غير مرتبط (يُربط عند حفظ الدفعة) */
    public function store(UploadedFile $file, string $kind, User $user): PaymentAttachment
    {
        abort_unless(isset(self::ATTACHMENTS[$kind]), 422);
        Validator::make(['file' => $file], ['file' => ['file', 'mimes:'.implode(',', self::FILE_MIMES), 'max:'.self::MAX_FILE_KB]], [], ['file' => __(self::ATTACHMENTS[$kind])])
            ->validate();
        $path = $file->store('payment-attachments/'.$user->establishment_id, 'local');

        return PaymentAttachment::create([
            'establishment_id' => $user->establishment_id, 'user_id' => $user->id, 'kind' => $kind, 'path' => $path,
            'name' => mb_substr($file->getClientOriginalName() ?: $kind, 0, 150), 'mime' => $file->getMimeType(), 'size' => (int) $file->getSize(),
        ]);
    }

    /** يحفظ القيم ويربط المرفقات بالحركة (بعد check) */
    public static function persist(CashMovement $movement, array $p): void
    {
        if (! empty($p['details']) && $movement->details !== $p['details']) {
            $movement->forceFill(['details' => $p['details']])->saveQuietly();
        }
        if (! empty($p['attachment_ids'])) {
            PaymentAttachment::whereIn('id', $p['attachment_ids'])->whereNull('cash_movement_id')->update(['cash_movement_id' => $movement->id]);
        }
    }

    /** القيم للعرض في الفاتورة والسجل: [[الاسم، القيمة]] */
    public static function detailRows(CashMovement $m): array
    {
        return collect($m->details ?? [])->filter(fn ($v, $k) => isset(self::FIELDS[$k]))
            ->map(fn ($v, $k) => [__(self::FIELDS[$k][0]), $v])->values()->all();
    }
}
