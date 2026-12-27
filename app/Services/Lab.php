<?php

namespace App\Services;

use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\InvoiceRequest;
use App\Models\LabOrder;
use App\Models\LabOrderItem;
use App\Models\LabTest;
use App\Models\LabTestParam;
use App\Models\Party;
use App\Models\Product;
use App\Models\User;
use App\Support\Countries;
use App\Support\DocumentNumber;
use App\Support\InvoicePdf;
use App\Support\StoreDomain;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * المختبر الطبي ومركز الأشعة (TAS-2982).
 * الدورة: طلب الفحص ← سحب العينة (باركود لكل أنبوب) ← استلامها في المختبر ← إدخال النتيجة أو تقرير الأشعة ← اعتماد المسؤول
 * ← تسليمها للمريض برابط آمن (/lr/{token} مع آخر 4 أرقام من الجوال) أو برسالة أو واتساب، وتقرير PDF بهوية المنشأة.
 */
class Lab
{
    /** صلاحية رابط النتيجة بالأيام */
    public const LINK_DAYS = 180;

    public const MAX_ATTACHMENTS = 12;

    public function __construct(private readonly InvoiceRequestService $requests) {}

    // ───────────────────────── الدليل ─────────────────────────

    /** حفظ فحص (تحليل بمعاييره، أو أشعة بقالبها، أو باقة بفحوصها) ومزامنة صنف الفاتورة */
    public function saveTest(Establishment $est, array $data, ?LabTest $test = null): LabTest
    {
        return DB::transaction(function () use ($est, $data, $test) {
            $attrs = Arr::only($data, ['kind', 'code', 'name', 'name_en', 'sample', 'modality', 'tat_hours', 'price', 'template', 'instructions', 'is_active', 'sort']);
            $attrs['code'] = strtoupper(trim($attrs['code']));
            $attrs['sample'] = ($attrs['kind'] ?? $test?->kind) === 'lab' ? ($attrs['sample'] ?? null) : null;
            $attrs['modality'] = ($attrs['kind'] ?? $test?->kind) === 'radiology' ? ($attrs['modality'] ?? null) : null;
            if (LabTest::where('establishment_id', $est->id)->where('code', $attrs['code'])->when($test, fn ($q) => $q->whereKeyNot($test->id))->exists()) {
                throw ValidationException::withMessages(['code' => __('الرمز :code مستخدم لفحص آخر.', ['code' => $attrs['code']])]);
            }
            $test ? $test->update($attrs) : $test = LabTest::create($attrs + ['establishment_id' => $est->id]);

            if ($test->kind === 'panel' && (array_key_exists('tests', $data) || $test->wasRecentlyCreated)) {
                $ids = LabTest::where('establishment_id', $est->id)->whereIn('kind', ['lab', 'radiology'])->whereIn('id', (array) $data['tests'])->pluck('id');
                if ($ids->isEmpty()) {
                    throw ValidationException::withMessages(['tests' => __('اختر فحوص الباقة.')]);
                }
                $test->tests()->sync($ids);
            }
            if ($test->kind === 'lab' && array_key_exists('params', $data)) {
                $this->syncParams($test, (array) $data['params']);
            }
            $this->syncProduct($test);

            return $test;
        });
    }

    /** المعايير: الصفوف الفارغة تُهمل، والقيم المرجعية تُرتب، والمحذوف يُحذف (النتائج القديمة تحتفظ بنسختها) */
    public function saveParams(LabTest $test, array $rows): void
    {
        DB::transaction(fn () => $this->syncParams($test, $rows));
    }

    private function syncParams(LabTest $test, array $rows): void
    {
        $keep = [];
        foreach (array_values($rows) as $i => $r) {
            $name = trim((string) ($r['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $ranges = collect($r['ranges'] ?? [])->map(fn ($x) => [
                'sex' => in_array($x['sex'] ?? null, ['male', 'female'], true) ? $x['sex'] : null,
                'age_min' => self::num($x['age_min'] ?? null), 'age_max' => self::num($x['age_max'] ?? null),
                'low' => self::num($x['low'] ?? null), 'high' => self::num($x['high'] ?? null),
                'text' => trim((string) ($x['text'] ?? '')) ?: null,
            ])->filter(fn ($x) => $x['low'] !== null || $x['high'] !== null || $x['text'] !== null)->values()->all();
            $attrs = ['name' => mb_substr($name, 0, 120), 'unit' => mb_substr(trim((string) ($r['unit'] ?? '')), 0, 30) ?: null,
                'type' => ($r['type'] ?? 'number') === 'text' ? 'text' : 'number', 'ranges' => $ranges ?: null, 'sort' => $i];
            $param = ! empty($r['id']) ? $test->params()->whereKey((int) $r['id'])->first() : null;
            $param ? $param->update($attrs) : $param = $test->params()->create($attrs);
            $keep[] = $param->id;
        }
        $test->params()->whereNotIn('id', $keep)->delete();
    }

    private static function num(mixed $v): ?float
    {
        $v = is_string($v) ? trim(strtr($v, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => '.'])) : $v;

        return is_numeric($v) ? (float) $v : null;
    }

    /** كل فحص صنف «خدمة» في الأصناف، فتُحصّل فاتورته في نقطة البيع مثل أي صنف */
    public function syncProduct(LabTest $test): Product
    {
        $attrs = ['name' => $test->name, 'name_en' => $test->name_en, 'price' => $test->price, 'is_active' => true];
        if ($test->product_id && ($p = Product::withTemplates()->withTrashed()->find($test->product_id))) {
            $p->trashed() && $p->restore();
            $p->fill($attrs)->isDirty() && $p->save();

            return $p;
        }
        $p = Product::create($attrs + ['establishment_id' => $test->establishment_id, 'sku' => 'LAB-'.$test->code, 'type' => 'service', 'cost' => 0,
            'is_sellable' => true, 'is_purchasable' => false]);
        $test->forceFill(['product_id' => $p->id])->saveQuietly();

        return $p;
    }

    /** القيمة المرجعية الأدق للمريض: جنسه أولًا ثم أضيق فئة عمرية، وما لا يحدد جنسًا يناسب الكل */
    public static function rangeFor(LabTestParam $param, ?string $sex, ?int $age): ?array
    {
        return collect($param->ranges ?? [])
            ->filter(fn ($r) => (! $r['sex'] || $r['sex'] === $sex)
                && ($r['age_min'] === null || ($age !== null && $age >= $r['age_min']))
                && ($r['age_max'] === null || ($age !== null && $age < $r['age_max'])))
            ->sortBy([fn ($a, $b) => (int) (bool) $b['sex'] <=> (int) (bool) $a['sex'],
                fn ($a, $b) => (($a['age_max'] ?? 200) - ($a['age_min'] ?? 0)) <=> (($b['age_max'] ?? 200) - ($b['age_min'] ?? 0))])
            ->first();
    }

    /** علامة القيمة: L تحت المدى، وH فوقه، وA لنتيجة نصية تخالف المرجع (مثل «إيجابي» والمرجع «سلبي») */
    public static function flag(?string $value, ?float $low, ?float $high, ?string $refText): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        $n = self::num(ltrim($value, '<>=≤≥ '));
        if ($n !== null && ($low !== null || $high !== null)) {
            return match (true) {
                $low !== null && $n < $low => 'L',
                $high !== null && $n > $high => 'H',
                default => null,
            };
        }

        return $refText !== null && $refText !== '' && mb_strtolower($value) !== mb_strtolower(trim($refText)) ? 'A' : null;
    }

    // ───────────────────────── الطلب ─────────────────────────

    /**
     * طلب فحص: الباقة تُفك إلى فحوصها بسعر الباقة، وكل نوع عينة في التحاليل أنبوب بباركود واحد، وكل فحص أشعة رقم وصول مستقل.
     *
     * @param  array{branch_id:int, party_id?:?int, patient_name:string, patient_phone?:?string, patient_sex?:?string, patient_birth_date?:?string, source:string, doctor_name?:?string, referrer?:?string, notes?:?string, tests:list<int>}  $data
     */
    public function createOrder(User $user, array $data): LabOrder
    {
        $est = $user->establishment;
        $chosen = LabTest::with('tests')->where('establishment_id', $est->id)->where('is_active', true)->whereIn('id', array_unique(array_map('intval', $data['tests'] ?? [])))->get();
        if ($chosen->isEmpty()) {
            throw ValidationException::withMessages(['tests' => __('اختر فحصًا واحدًا على الأقل.')]);
        }
        $party = ! empty($data['party_id']) ? Party::where('establishment_id', $est->id)->where('is_customer', true)->find($data['party_id']) : null;
        if (! $party && ! empty($data['patient_phone'])) {
            $party = Party::where('establishment_id', $est->id)->where('is_customer', true)->where('phone', $data['patient_phone'])->first();
        }

        return DB::transaction(function () use ($user, $est, $data, $chosen, $party) {
            $lines = [];
            $panels = [];
            foreach ($chosen->where('kind', 'panel') as $panel) {
                $panels[] = ['id' => $panel->id, 'code' => $panel->code, 'name' => $panel->name, 'name_en' => $panel->name_en, 'price' => (float) $panel->price];
                foreach ($panel->tests->where('is_active', true) as $t) {
                    $lines[$t->id] ??= [$t, $panel->id];
                }
            }
            foreach ($chosen->whereIn('kind', ['lab', 'radiology']) as $t) {
                $lines[$t->id] = [$t, null]; // المطلوب منفردًا يُحسب بسعره
            }
            $total = array_sum(array_column($panels, 'price')) + collect($lines)->sum(fn ($l) => $l[1] ? 0 : (float) $l[0]->price);

            $order = LabOrder::create([
                'establishment_id' => $est->id, 'branch_id' => $data['branch_id'], 'number' => DocumentNumber::next($est->id, null, 'lab_order'),
                'party_id' => $party?->id,
                'patient_name' => ($data['patient_name'] ?? null) ?: $party?->name, 'patient_phone' => $data['patient_phone'] ?? $party?->phone,
                'patient_sex' => $data['patient_sex'] ?? $party?->gender, 'patient_birth_date' => $data['patient_birth_date'] ?? $party?->birth_date,
                'source' => $data['source'], 'doctor_name' => $data['source'] === 'doctor' ? ($data['doctor_name'] ?? null) : null,
                'referrer' => $data['referrer'] ?? null, 'notes' => $data['notes'] ?? null,
                'status' => 'ordered', 'total' => round($total, 2), 'panels' => $panels ?: null, 'user_id' => $user->id,
                'token' => rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='),
            ]);
            // ملف العميل يُكمل بما لا يعرفه (الجنس وتاريخ الميلاد) للطلبات القادمة
            if ($party) {
                $fill = array_filter(['gender' => $party->gender ? null : $order->patient_sex, 'birth_date' => $party->birth_date ? null : $order->patient_birth_date]);
                $fill && $party->forceFill($fill)->save();
            }

            $base = str_replace('-', '', $order->number);
            $tubes = [];
            $seq = 0;
            foreach ($lines as [$t, $panelId]) {
                $barcode = $t->kind === 'lab'
                    ? ($tubes[$t->sample ?: 'other'] ??= $base.'-'.(++$seq))
                    : $base.'-'.(++$seq);
                $order->items()->create([
                    'lab_test_id' => $t->id, 'panel_id' => $panelId, 'kind' => $t->kind, 'code' => $t->code, 'name' => $t->name, 'name_en' => $t->name_en,
                    'price' => $panelId ? 0 : $t->price, 'sample' => $t->sample, 'modality' => $t->modality, 'barcode' => $barcode,
                    // الأشعة لا عينة لها: تبدأ «في المختبر» (بانتظار التصوير والتقرير)
                    'status' => $t->kind === 'radiology' ? 'in_lab' : 'ordered', 'received_at' => $t->kind === 'radiology' ? now() : null,
                    'report' => $t->kind === 'radiology' ? $t->template : null,
                ]);
            }
            $this->refresh($order);

            return $order;
        });
    }

    /**
     * تقدّم عينة بالباركود أو بنود الطلب كلها: بانتظار العينة ← سُحبت ← في المختبر.
     * $to = collected | in_lab
     */
    public function advance(LabOrder $order, string $to, ?string $barcode = null): int
    {
        $from = ['collected' => ['ordered'], 'in_lab' => ['ordered', 'collected']][$to];
        $n = $order->items()->where('kind', 'lab')->whereIn('status', $from)->when($barcode, fn ($q) => $q->where('barcode', $barcode))
            ->update(['status' => $to, $to === 'collected' ? 'collected_at' : 'received_at' => now(), 'updated_at' => now()]
                + ($to === 'in_lab' ? ['collected_at' => DB::raw('COALESCE(collected_at, CURRENT_TIMESTAMP)')] : []));
        if (! $n) {
            throw ValidationException::withMessages(['barcode' => __('لا عينة بانتظار هذه الخطوة.')]);
        }
        $this->refresh($order);

        return $n;
    }

    /** مسح باركود العينة من أي شاشة: يُنقلها خطوة واحدة (سُحبت ثم في المختبر) */
    public function scan(int $establishmentId, string $barcode): LabOrder
    {
        $item = LabOrderItem::whereHas('order', fn ($q) => $q->where('establishment_id', $establishmentId)->where('status', '!=', 'cancelled'))
            ->where('barcode', strtoupper(trim($barcode)))->first();
        if (! $item) {
            throw ValidationException::withMessages(['barcode' => __('لا عينة بهذا الباركود.')]);
        }
        $order = $item->order;
        if (in_array($item->status, ['ordered', 'collected'], true) && $item->kind === 'lab') {
            $this->advance($order, $item->status === 'ordered' ? 'collected' : 'in_lab', $item->barcode);
        }

        return $order;
    }

    /**
     * حفظ نتيجة بند: قيم المعايير بالمدى المرجعي للمريض وعلامة غير الطبيعي، أو تقرير الأشعة ورابط PACS.
     * $ready = إنهاء الإدخال (النتيجة جاهزة للاعتماد)، وإلا تُحفظ مسودة.
     */
    public function saveResult(LabOrderItem $item, array $data, bool $ready): void
    {
        $order = $item->order;
        if (! $order->isOpen() || $item->status === 'approved' || $item->status === 'cancelled') {
            throw ValidationException::withMessages(['item' => __('النتيجة معتمدة، ولا تُعدَّل إلا بإلغاء اعتمادها.')]);
        }
        if ($item->kind === 'lab' && in_array($item->status, ['ordered', 'collected'], true)) {
            throw ValidationException::withMessages(['item' => __('استلم العينة في المختبر أولًا.')]);
        }

        DB::transaction(function () use ($item, $data, $ready, $order) {
            if ($item->kind === 'lab') {
                $params = $item->test?->params ?? collect();
                $values = (array) ($data['values'] ?? []);
                $item->results()->delete();
                if ($params->isEmpty()) {
                    // فحص بلا معايير: نتيجة واحدة باسم الفحص
                    $item->results()->create(['name' => $item->name, 'value' => mb_substr(trim((string) ($values['main'] ?? '')), 0, 120) ?: null, 'sort' => 0]);
                }
                foreach ($params as $i => $p) {
                    $range = self::rangeFor($p, $order->patient_sex, $order->ageYears());
                    $value = mb_substr(trim((string) ($values[$p->id] ?? '')), 0, 120) ?: null;
                    $item->results()->create([
                        'lab_test_param_id' => $p->id, 'name' => $p->name, 'unit' => $p->unit, 'value' => $value, 'sort' => $i,
                        'low' => $range['low'] ?? null, 'high' => $range['high'] ?? null, 'ref_text' => $range['text'] ?? null,
                        'flag' => self::flag($value, $range['low'] ?? null, $range['high'] ?? null, $range['text'] ?? null),
                    ]);
                }
                if ($ready && $item->results()->whereNull('value')->exists()) {
                    throw ValidationException::withMessages(['values' => __('أكمل كل القيم قبل إنهاء النتيجة.')]);
                }
                $item->report = trim((string) ($data['report'] ?? '')) ?: null;
            } else {
                $item->report = trim((string) ($data['report'] ?? '')) ?: null;
                $item->pacs_url = trim((string) ($data['pacs_url'] ?? '')) ?: null;
                if ($ready && ! $item->report) {
                    throw ValidationException::withMessages(['report' => __('اكتب تقرير الأشعة قبل إنهائه.')]);
                }
            }
            $item->status = $ready ? 'ready' : 'in_lab';
            $item->resulted_at = $ready ? now() : null;
            $item->save();
            $this->refresh($order);
        });
    }

    /** اعتماد النتيجة من المسؤول (صلاحية lab.approve): بعدها لا تُعدّل، ويكتمل الطلب باعتماد كل بنوده */
    public function approve(LabOrderItem $item, User $user): void
    {
        if ($item->status !== 'ready') {
            throw ValidationException::withMessages(['item' => __('النتيجة ليست جاهزة للاعتماد.')]);
        }
        $item->update(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $user->id]);
        $this->refresh($item->order);
    }

    /** إلغاء الاعتماد لتصحيح نتيجة (قبل تسليمها) */
    public function unapprove(LabOrderItem $item): void
    {
        if ($item->status !== 'approved' || $item->order->status === 'delivered') {
            throw ValidationException::withMessages(['item' => __('لا يُلغى اعتماد نتيجة سُلّمت للمريض.')]);
        }
        $item->update(['status' => 'ready', 'approved_at' => null, 'approved_by' => null]);
        $this->refresh($item->order);
    }

    /** حالة الطلب = أبطأ بنوده (الملغى منها لا يُحسب) */
    public function refresh(LabOrder $order): void
    {
        if (in_array($order->status, ['delivered', 'cancelled'], true)) {
            return;
        }
        $states = $order->items()->where('status', '!=', 'cancelled')->pluck('status');
        $min = $states->map(fn ($s) => LabOrderItem::ORDER[$s] ?? 0)->min() ?? 0;
        $status = array_search($min, LabOrderItem::ORDER, true);
        $order->update(['status' => $status, 'approved_at' => $status === 'approved' ? ($order->approved_at ?? now()) : null]);
    }

    public function cancel(LabOrder $order): void
    {
        if (in_array($order->status, ['approved', 'delivered'], true)) {
            throw ValidationException::withMessages(['order' => __('لا يُلغى طلب اعتُمدت نتيجته.')]);
        }
        DB::transaction(function () use ($order) {
            if (in_array(LabOrder::whereKey($order->id)->lockForUpdate()->value('status'), ['approved', 'delivered'], true)) {
                throw ValidationException::withMessages(['order' => __('لا يُلغى طلب اعتُمدت نتيجته.')]);
            }
            $order->items()->update(['status' => 'cancelled']);
            $order->update(['status' => 'cancelled']);
        });
    }

    // ───────────────────────── المرفقات ─────────────────────────

    /** صور الأشعة أو ملف PDF على القرص الخاص، وتُعرض للمريض من رابطه */
    public function attach(LabOrderItem $item, UploadedFile $file): void
    {
        $list = $item->attachments ?? [];
        if (count($list) >= self::MAX_ATTACHMENTS) {
            throw ValidationException::withMessages(['files' => __('الحد :n مرفقًا لكل فحص.', ['n' => self::MAX_ATTACHMENTS])]);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $path = $file->storeAs('lab/'.$item->lab_order_id, bin2hex(random_bytes(12)).'.'.($ext === 'jpeg' ? 'jpg' : $ext), 'local');
        $list[] = ['path' => $path, 'name' => mb_substr($file->getClientOriginalName(), 0, 120), 'mime' => $file->getMimeType()];
        $item->update(['attachments' => $list]);
    }

    public function detach(LabOrderItem $item, int $index): void
    {
        $list = $item->attachments ?? [];
        if (isset($list[$index])) {
            Storage::disk('local')->delete($list[$index]['path']);
            array_splice($list, $index, 1);
            $item->update(['attachments' => $list ?: null]);
        }
    }

    // ───────────────────────── التسليم والفاتورة ─────────────────────────

    /** العمر بصيغة العدد العربية */
    public static function ageLabel(int $years): string
    {
        return match (true) {
            $years === 0 => __('أقل من سنة'),
            $years === 1 => __('سنة واحدة'),
            $years === 2 => __('سنتان'),
            $years <= 10 => __(':n سنوات', ['n' => $years]),
            default => __(':n سنة', ['n' => $years]),
        };
    }

    /** رابط النتيجة للمريض على نطاق بوابة لفين الطبي، حتى إن أُرسل من نقطة البيع أو مهمة خلفية (BUG-4573)، إلا لمنشأة لها نطاقها الخاص */
    public static function resultUrl(LabOrder $order): string
    {
        $med = \App\Support\Brand::root('med');
        if ($med && ! $order->establishment?->verifiedDomain('main')) {
            return $med.route('lab-result.show', $order->token, false);
        }

        return StoreDomain::route('lab-result.show', $order->token, true, $order->establishment);
    }

    public static function linkOpen(LabOrder $order): bool
    {
        return in_array($order->status, ['approved', 'delivered'], true) && ($order->approved_at ?? $order->updated_at)->gt(now()->subDays(self::LINK_DAYS));
    }

    public static function text(LabOrder $order): string
    {
        $order->loadMissing('establishment');

        $vars = ['store' => $order->establishment->brand_name ?: $order->establishment->name, 'number' => $order->number, 'link' => self::resultUrl($order)];

        return \App\Support\MessageTexts::apply($order->establishment, 'lab_result', __('نتيجة فحصك في :store جاهزة (طلب :number). اطّلع عليها وحمّلها من الرابط، وأدخل آخر 4 أرقام من جوالك: :link', $vars), $vars);
    }

    public static function whatsappUrl(LabOrder $order): ?string
    {
        return $order->patient_phone ? 'https://wa.me/'.Countries::intl($order->patient_phone).'?text='.rawurlencode(self::text($order)) : null;
    }

    /** تسليم النتيجة المعتمدة: رسالة نصية برابطها إن طُلب، ويُسجَّل وقت التسليم */
    public function deliver(LabOrder $order, bool $sms): bool
    {
        if (! in_array($order->status, ['approved', 'delivered'], true)) {
            throw ValidationException::withMessages(['order' => __('اعتمد كل النتائج قبل تسليمها.')]);
        }
        $sent = false;
        if ($sms && $order->patient_phone) {
            try {
                $sent = Outbox::send($order->establishment, $order->patient_phone, self::text($order), 'lab_result');
            } catch (\Throwable $e) {
                Log::warning('Lab result message failed', ['order' => $order->id, 'error' => $e->getMessage()]);
            }
        }
        $order->update(['status' => 'delivered', 'delivered_at' => $order->delivered_at ?? now()]);

        return $sent;
    }

    /** تحقق صفحة المريض: آخر 4 أرقام من الجوال (وبلا جوال يكفي الرابط) */
    public static function verify(LabOrder $order, ?string $digits): bool
    {
        $phone = preg_replace('/\D+/', '', (string) $order->patient_phone);

        return $phone === '' || (strlen($phone) >= 4 && hash_equals(substr($phone, -4), preg_replace('/\D+/', '', strtr((string) $digits, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']))));
    }

    /** تقرير PDF بهوية المنشأة (الشعار والاسم والعنوان) وتوقيع المعتمد */
    public static function pdf(LabOrder $order): string
    {
        $order->loadMissing('establishment', 'branch', 'items.results', 'items.approver:id,name');

        return InvoicePdf::fromHtml(view('lab.report', ['order' => $order, 'pdf' => true])->render(), $order->number);
    }

    /** طلب فاتورة إلى صندوق الفرع: سطر لكل باقة بسعرها، ولكل فحص منفرد بسعره */
    public function requestInvoice(LabOrder $order, int $registerId, User $user): InvoiceRequest
    {
        if ($order->status === 'cancelled') {
            throw ValidationException::withMessages(['order' => __('الطلب ملغى.')]);
        }
        if ($order->invoice_request_id && in_array($order->invoiceRequest?->status, ['pending', 'accepted'], true)) {
            throw ValidationException::withMessages(['order' => __('أُرسل طلب الفاتورة مسبقًا (:number).', ['number' => $order->invoiceRequest->number])]);
        }
        $register = CashRegister::where('branch_id', $order->branch_id)->where('is_active', true)->findOrFail($registerId);
        $items = $this->invoiceItems($order);

        return DB::transaction(function () use ($order, $register, $user, $items) {
            // الطلب يُقفل ويُعاد فحصه: نقرتان، أو فوترة التأمين في اللحظة نفسها، لا ترسلان طلب فاتورة ثانيًا
            $fresh = LabOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status === 'cancelled' || $fresh->invoice_id
                || in_array(InvoiceRequest::whereKey($fresh->invoice_request_id)->value('status'), ['pending', 'accepted'], true)) {
                throw ValidationException::withMessages(['order' => __('الطلب ملغى أو مفوتر.')]);
            }
            $req = $this->requests->submit($register, ['party_id' => $order->party_id, 'items' => $items,
                'notes' => mb_substr('طلب فحص '.$order->number.' — '.$order->patient_name, 0, 500)], $user, true);
            $order->update(['invoice_request_id' => $req->id]);

            return $req;
        });
    }

    /** بنود الفاتورة: سطر لكل باقة بسعرها وقت الطلب، وسطر لكل فحص منفرد غير ملغى (وللتأمين في Medical::labLines) */
    public function invoiceItems(LabOrder $order): array
    {
        if ($order->invoice_id) {
            throw ValidationException::withMessages(['order' => __('الطلب مفوتر.')]);
        }
        $tests = LabTest::where('establishment_id', $order->establishment_id)->get()->keyBy('id');
        $items = [];
        foreach ($order->panels ?? [] as $p) {
            if ($t = $tests[$p['id']] ?? null) {
                $items[] = ['product_id' => $this->syncProduct($t)->id, 'quantity' => 1, 'price' => (float) $p['price']];
            }
        }
        foreach ($order->items()->whereNull('panel_id')->where('status', '!=', 'cancelled')->get() as $i) {
            if ($t = $tests[$i->lab_test_id] ?? null) {
                $items[] = ['product_id' => $this->syncProduct($t)->id, 'quantity' => 1, 'price' => (float) $i->price];
            }
        }
        if (! $items) {
            throw ValidationException::withMessages(['order' => __('لا بنود تُفوتر.')]);
        }

        return $items;
    }

    // ───────────────────────── دليل جاهز ─────────────────────────

    /** دليل البداية: تحاليل شائعة بقيمها المرجعية، وفحوص أشعة بقوالب تقاريرها، وباقتان. لا يكرر رمزًا موجودًا */
    public function starter(Establishment $est): int
    {
        $n = 0;
        $made = [];
        foreach (LabStarter::TESTS as $t) {
            if (LabTest::where('establishment_id', $est->id)->where('code', $t['code'])->exists()) {
                continue;
            }
            $made[$t['code']] = $this->saveTest($est, $t + ['is_active' => true, 'sort' => $n]);
            $n++;
        }
        foreach (LabStarter::PANELS as $p) {
            if (LabTest::where('establishment_id', $est->id)->where('code', $p['code'])->exists()) {
                continue;
            }
            $ids = LabTest::where('establishment_id', $est->id)->whereIn('code', $p['tests'])->pluck('id')->all();
            $this->saveTest($est, ['kind' => 'panel', 'tests' => $ids, 'is_active' => true, 'sort' => $n++] + Arr::except($p, 'tests'));
        }

        return $n;
    }
}
