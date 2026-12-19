<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\Establishment;
use App\Models\InsuranceApproval;
use App\Models\InsuranceClaimLine;
use App\Models\InvoiceRequest;
use App\Models\InsuranceCompany;
use App\Models\InsurancePlan;
use App\Models\Invoice;
use App\Models\LabOrder;
use App\Models\MedicalClinic;
use App\Models\MedicalVisit;
use App\Models\MedicalVisitItem;
use App\Models\Party;
use App\Models\PatientPolicy;
use App\Models\PatientProfile;
use App\Models\Product;
use App\Models\User;
use App\Support\DocumentNumber;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * المجمعات الطبية والمستشفيات والعيادات (TAS-2979): ملف المريض، والعيادات والأطباء ورسوم الكشف والمتابعة،
 * والزيارة من الاستقبال إلى الفاتورة، والتأمين الطبي: التغطية ونسبة التحمل والاستثناءات والموافقة المسبقة،
 * وفاتورة تفصل حصة المريض عن حصة الشركة (طريقة الدفع insurance) وتُنشئ بند المطالبة.
 */
class Medical
{
    /** أنشطة المجمعات الطبية (ActivityCatalog قطاع الخدمات) */
    public const KINDS = ['medical_center', 'hospital', 'clinic'];

    public const SPECIALTIES = [
        'general' => 'طب عام', 'family' => 'طب الأسرة', 'internal' => 'الباطنة', 'pediatrics' => 'الأطفال', 'obgyn' => 'النساء والولادة',
        'dental' => 'الأسنان', 'dermatology' => 'الجلدية', 'ent' => 'الأنف والأذن والحنجرة', 'ophthalmology' => 'العيون',
        'orthopedics' => 'العظام', 'cardiology' => 'القلب', 'physio' => 'العلاج الطبيعي', 'psychiatry' => 'الطب النفسي', 'other' => 'أخرى',
    ];

    /** عيادات البداية لكل نشاط */
    private const STARTER = [
        'clinic' => ['general'],
        'medical_center' => ['general', 'internal', 'pediatrics', 'dental', 'dermatology'],
        'hospital' => ['general', 'internal', 'pediatrics', 'obgyn', 'dental', 'orthopedics', 'cardiology'],
    ];

    /** شركات التأمين الشائعة في السوق السعودي (الأسماء فقط؛ الفئات ونسبها من عقد كل شركة) */
    public const INSURERS = [
        ['بوبا العربية', 'Bupa Arabia'], ['التعاونية', 'Tawuniya'], ['ميدغلف', 'MedGulf'], ['الراجحي تكافل', 'Al Rajhi Takaful'],
        ['ملاذ للتأمين', 'Malath'], ['ساب تكافل (الأهلي)', 'SAB Takaful'], ['الدرع العربي', 'Arabian Shield'], ['ولاء', 'Walaa'],
    ];

    public function __construct(private readonly SaleService $sales) {}

    // ───────────────────────── التجهيز ─────────────────────────

    /** عيادات البداية وخدمتا الكشف والمتابعة (لا يكرر الموجود) */
    public function starter(Establishment $est, ?Branch $branch = null, ?string $kind = null): int
    {
        $n = 0;
        foreach (self::STARTER[$kind ?? 'medical_center'] ?? self::STARTER['medical_center'] as $i => $key) {
            if (MedicalClinic::where('establishment_id', $est->id)->where('specialty', $key)->exists()) {
                continue;
            }
            MedicalClinic::create(['establishment_id' => $est->id, 'branch_id' => $branch?->id, 'name' => 'عيادة '.self::SPECIALTIES[$key],
                'name_en' => ucfirst($key).' clinic', 'specialty' => $key, 'sort' => $i]);
            $n++;
        }
        $this->feeProduct($est, 'consult');
        $this->feeProduct($est, 'followup');

        return $n;
    }

    /** الشركات الشائعة: كل شركة طرف مدين باسمها */
    public function starterInsurers(Establishment $est): int
    {
        $n = 0;
        foreach (self::INSURERS as [$name, $en]) {
            if (! InsuranceCompany::where('establishment_id', $est->id)->where('name', $name)->exists()) {
                $this->saveCompany($est, ['name' => $name, 'name_en' => $en, 'claim_days' => 30, 'is_active' => true]);
                $n++;
            }
        }

        return $n;
    }

    /** خدمة الكشف أو المتابعة (سعرها من الطبيب وقت الزيارة) */
    public function feeProduct(Establishment $est, string $type): Product
    {
        $sku = $type === 'followup' ? 'MED-FOLLOWUP' : 'MED-CONSULT';

        return Product::withTemplates()->where('establishment_id', $est->id)->where('sku', $sku)->first()
            ?? Product::create(['establishment_id' => $est->id, 'sku' => $sku, 'type' => 'service', 'cost' => 0, 'price' => 0,
                'name' => $type === 'followup' ? 'متابعة طبية' : 'كشف طبي', 'name_en' => $type === 'followup' ? 'Follow-up visit' : 'Medical consultation',
                'is_active' => true, 'is_sellable' => true, 'is_purchasable' => false]);
    }

    public function saveCompany(Establishment $est, array $data, ?InsuranceCompany $company = null): InsuranceCompany
    {
        return DB::transaction(function () use ($est, $data, $company) {
            $fields = array_intersect_key($data, array_flip(['name', 'name_en', 'payer_code', 'tpa', 'claim_days', 'is_active']));
            if ($company) {
                $company->update($fields);
                $company->party->update(['name' => $company->name]);

                return $company;
            }
            $party = Party::create(['establishment_id' => $est->id, 'kind' => 'company', 'is_customer' => true, 'name' => $data['name'], 'notes' => 'شركة تأمين طبي']);

            return InsuranceCompany::create($fields + ['establishment_id' => $est->id, 'party_id' => $party->id]);
        });
    }

    // ───────────────────────── ملف المريض ─────────────────────────

    /** ينشئ العميل أو يحدّثه مع ملفه الطبي (رقم ملف لكل مريض) */
    public function savePatient(Establishment $est, array $data, ?Party $party = null): Party
    {
        return DB::transaction(function () use ($est, $data, $party) {
            $base = array_intersect_key($data, array_flip(['name', 'phone', 'gender', 'birth_date', 'national_id', 'email']));
            if ($party) {
                $party->update($base);
            } else {
                $party = Party::create($base + ['establishment_id' => $est->id, 'kind' => 'individual', 'is_customer' => true]);
            }
            $profile = $this->profile($party);
            $profile->update(array_intersect_key($data, array_flip(['id_type', 'nationality', 'occupation', 'marital', 'blood_type', 'allergies', 'chronic', 'medications', 'notes', 'emergency_name', 'emergency_phone'])));

            return $party;
        });
    }

    public function profile(Party $party): PatientProfile
    {
        return PatientProfile::firstOrCreate(['party_id' => $party->id],
            ['establishment_id' => $party->establishment_id, 'file_no' => DocumentNumber::next($party->establishment_id, null, 'patient_file')]);
    }

    public function savePolicy(Party $party, array $data, ?PatientPolicy $policy = null): PatientPolicy
    {
        $plan = InsurancePlan::whereHas('company', fn ($q) => $q->where('establishment_id', $party->establishment_id))->findOrFail($data['insurance_plan_id']);
        $fields = ['insurance_plan_id' => $plan->id] + array_intersect_key($data, array_flip(['member_no', 'policy_no', 'expires_on', 'is_active']));
        if ($policy) {
            $policy->update($fields);

            return $policy;
        }

        return PatientPolicy::create($fields + ['party_id' => $party->id]);
    }

    /** البطاقة السارية الأولى للمريض */
    public function activePolicy(Party $party): ?PatientPolicy
    {
        return PatientPolicy::with('plan.company')->where('party_id', $party->id)->where('is_active', true)->latest('id')->get()->first(fn ($p) => $p->valid());
    }

    // ───────────────────────── الزيارة ─────────────────────────

    /** زيارة من الاستقبال (أو من موعد): نوعها متابعة إن سبقها كشف عند الطبيب نفسه خلال مدة المتابعة، وبند الرسوم يُضاف تلقائيًا */
    public function startVisit(User $user, array $data): MedicalVisit
    {
        $est = $user->establishment;
        $party = Party::where('establishment_id', $est->id)->where('is_customer', true)->findOrFail($data['party_id']);
        $doctor = ! empty($data['doctor_id']) ? AppointmentProvider::where('establishment_id', $est->id)->findOrFail($data['doctor_id']) : null;
        $appointment = ! empty($data['appointment_id']) ? Appointment::where('establishment_id', $est->id)->findOrFail($data['appointment_id']) : null;
        if ($appointment && MedicalVisit::where('appointment_id', $appointment->id)->where('status', '!=', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['appointment_id' => __('بدأت زيارة لهذا الموعد مسبقًا.')]);
        }
        $doctor ??= $appointment ? AppointmentProvider::find($appointment->appointment_provider_id) : null;
        $policy = null;
        if (! empty($data['policy_id'])) {
            $policy = PatientPolicy::with('plan.company')->where('party_id', $party->id)->findOrFail($data['policy_id']);
            if (! $policy->valid()) {
                throw ValidationException::withMessages(['policy_id' => __('بطاقة التأمين منتهية أو موقوفة.')]);
            }
        }
        $type = $data['type'] ?? $this->visitType($party, $doctor);

        return DB::transaction(function () use ($user, $est, $data, $party, $doctor, $appointment, $policy, $type) {
            $this->profile($party);
            $visit = MedicalVisit::create([
                'establishment_id' => $est->id, 'branch_id' => $data['branch_id'] ?? $appointment?->branch_id ?? $doctor?->branch_id,
                'number' => DocumentNumber::next($est->id, null, 'medical_visit'), 'party_id' => $party->id,
                'medical_clinic_id' => $data['clinic_id'] ?? $doctor?->medical_clinic_id, 'appointment_provider_id' => $doctor?->id,
                'appointment_id' => $appointment?->id, 'patient_policy_id' => $policy?->id, 'type' => $type, 'status' => 'waiting',
                'complaint' => $data['complaint'] ?? null, 'user_id' => $user->id,
            ]);
            $fee = $doctor ? ($type === 'followup' ? $doctor->followup_fee : $doctor->consult_fee) : null;
            if ($fee !== null) {
                $product = $this->feeProduct($est, $type);
                $this->addItem($visit, ['product_id' => $product->id, 'quantity' => 1, 'price' => (float) $fee,
                    'name' => ($type === 'followup' ? 'متابعة' : 'كشف').($doctor ? ' — '.$doctor->name : '')]);
            }
            if ($appointment && $appointment->status === 'booked') {
                app(Bookings::class)->setStatus($appointment, 'arrived');
            }

            return $visit;
        });
    }

    /** متابعة إن كان آخر كشف مكتمل عند الطبيب نفسه خلال مدة المتابعة */
    public function visitType(Party $party, ?AppointmentProvider $doctor): string
    {
        if (! $doctor || ! $doctor->followup_days) {
            return 'consult';
        }
        $last = MedicalVisit::where('party_id', $party->id)->where('appointment_provider_id', $doctor->id)->where('type', 'consult')
            ->whereIn('status', ['done', 'billed'])->latest('id')->first();

        return $last && $last->created_at->gte(now()->subDays((int) $doctor->followup_days)) ? 'followup' : 'consult';
    }

    public function setStatus(MedicalVisit $visit, string $status): MedicalVisit
    {
        $allowed = ['waiting' => ['in_room', 'cancelled'], 'in_room' => ['done', 'waiting', 'cancelled'], 'done' => ['in_room', 'cancelled']];
        if (! in_array($status, $allowed[$visit->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => __('لا يمكن نقل الزيارة إلى هذه الحالة.')]);
        }
        $visit->update(['status' => $status] + match ($status) {
            'in_room' => ['started_at' => $visit->started_at ?? now()],
            'done', 'cancelled' => ['closed_at' => now()],
            default => [],
        });

        return $visit;
    }

    /** الملاحظات السريرية: العلامات الحيوية والشكوى والتشخيص (ICD-10) والخطة */
    public function saveClinical(MedicalVisit $visit, array $data): MedicalVisit
    {
        $this->assertOpen($visit);
        $vitals = array_filter(array_intersect_key($data['vitals'] ?? [], MedicalVisit::VITALS), fn ($v) => filled($v));
        $icd = collect($data['icd'] ?? [])->map(fn ($r) => ['code' => strtoupper(trim((string) ($r['code'] ?? ''))), 'name' => trim((string) ($r['name'] ?? ''))])
            ->filter(fn ($r) => $r['code'] !== '')->values()->all();
        $visit->update(['vitals' => $vitals ?: null, 'icd' => $icd ?: null] + array_intersect_key($data, array_flip(['complaint', 'history', 'exam', 'diagnosis', 'plan'])));

        return $visit;
    }

    public function addItem(MedicalVisit $visit, array $data): MedicalVisitItem
    {
        $this->assertOpen($visit);
        $product = Product::where('establishment_id', $visit->establishment_id)->where('is_active', true)->findOrFail($data['product_id']);
        $price = round((float) ($data['price'] ?? $product->price), 2);
        $qty = round((float) ($data['quantity'] ?? 1), 2);
        $plan = $visit->policy?->plan;

        return $visit->items()->create([
            'product_id' => $product->id, 'name' => mb_substr($data['name'] ?? $product->name, 0, 160), 'quantity' => $qty, 'price' => $price,
            'needs_approval' => $plan && $plan->approval_over !== null && ! $this->excluded($plan, $product) && $qty * $price > (float) $plan->approval_over,
        ]);
    }

    public function removeItem(MedicalVisit $visit, MedicalVisitItem $item): void
    {
        $this->assertOpen($visit);
        if ($item->insurance_approval_id) {
            throw ValidationException::withMessages(['item' => __('البند ضمن طلب موافقة؛ لا يُحذف.')]);
        }
        $item->delete();
    }

    /** تغيير بطاقة التأمين قبل الفوترة: يعيد حساب حاجة البنود إلى موافقة */
    public function setPolicy(MedicalVisit $visit, ?int $policyId): MedicalVisit
    {
        $this->assertOpen($visit);
        $policy = $policyId ? PatientPolicy::with('plan.company')->where('party_id', $visit->party_id)->findOrFail($policyId) : null;
        if ($policy && ! $policy->valid()) {
            throw ValidationException::withMessages(['policy_id' => __('بطاقة التأمين منتهية أو موقوفة.')]);
        }
        if ($visit->approvals()->exists() && $visit->patient_policy_id !== $policy?->id) {
            throw ValidationException::withMessages(['policy_id' => __('للزيارة طلب موافقة على البطاقة الحالية؛ لا تُغيّر.')]);
        }
        $visit->update(['patient_policy_id' => $policy?->id]);
        $plan = $policy?->plan;
        foreach ($visit->items()->with('product')->get() as $item) {
            $item->update(['needs_approval' => $plan && $plan->approval_over !== null && ! $this->excluded($plan, $item->product) && $item->total() > (float) $plan->approval_over]);
        }

        return $visit->refresh();
    }

    private function assertOpen(MedicalVisit $visit): void
    {
        if (! $visit->open()) {
            throw ValidationException::withMessages(['visit' => __('الزيارة مغلقة (:status).', ['status' => __(MedicalVisit::STATUSES[$visit->status])])]);
        }
    }

    // ───────────────────────── الموافقة المسبقة ─────────────────────────

    /** طلب موافقة لبنود الزيارة التي تحتاجها ولم تُطلب بعد */
    public function requestApproval(MedicalVisit $visit, User $user): InsuranceApproval
    {
        $this->assertOpen($visit);
        if (! $visit->policy) {
            throw ValidationException::withMessages(['visit' => __('الزيارة بلا بطاقة تأمين.')]);
        }
        $items = $visit->items()->where('needs_approval', true)->whereNull('insurance_approval_id')->get();
        if ($items->isEmpty()) {
            throw ValidationException::withMessages(['visit' => __('لا بنود تحتاج موافقة.')]);
        }

        return DB::transaction(function () use ($visit, $user, $items) {
            $approval = InsuranceApproval::create([
                'establishment_id' => $visit->establishment_id, 'number' => DocumentNumber::next($visit->establishment_id, null, 'insurance_approval'),
                'medical_visit_id' => $visit->id, 'patient_policy_id' => $visit->patient_policy_id,
                'requested' => $items->sum(fn ($i) => $i->total()), 'status' => 'pending', 'user_id' => $user->id,
            ]);
            $items->each->update(['insurance_approval_id' => $approval->id, 'approved_amount' => null]);

            return $approval;
        });
    }

    /** رد الشركة: المبلغ الموافق عليه لكل بند (صفر = مرفوض)، ورقم الموافقة */
    public function decideApproval(InsuranceApproval $approval, array $amounts, ?string $reference, ?string $note): InsuranceApproval
    {
        $this->assertOpen($approval->visit);

        return DB::transaction(function () use ($approval, $amounts, $reference, $note) {
            $approved = 0.0;
            foreach ($approval->items as $item) {
                $amount = round(min(max((float) ($amounts[$item->id] ?? 0), 0), $item->total()), 2);
                $item->update(['approved_amount' => $amount]);
                $approved += $amount;
            }
            $requested = (float) $approval->requested;
            $status = $approved <= 0.004 ? 'rejected' : ($approved + 0.004 >= $requested ? 'approved' : 'partial');
            if ($status !== 'rejected' && blank($reference)) {
                throw ValidationException::withMessages(['reference' => __('اكتب رقم الموافقة من شركة التأمين.')]);
            }
            $approval->update(['status' => $status, 'approved' => round($approved, 2), 'reference' => $reference, 'note' => $note, 'decided_at' => now()]);

            return $approval;
        });
    }

    // ───────────────────────── التغطية ─────────────────────────

    public function excluded(InsurancePlan $plan, Product $product): bool
    {
        $ex = $plan->excluded ?? [];

        return in_array($product->id, array_map('intval', $ex['products'] ?? []), true)
            || ($product->category_id && in_array((int) $product->category_id, array_map('intval', $ex['categories'] ?? []), true));
    }

    /**
     * تقسيم المبلغ: البند المستثنى أو المرفوض على المريض، والموافَق عليه جزئيًا يغطى بمبلغ الموافقة،
     * ثم نسبة التحمل من المغطى بحدها الأعلى للزيارة، والباقي على الشركة.
     *
     * @param  list<array{product: Product, amount: float, needs_approval?: bool, approved?: float|null, name?: string}>  $lines  amount بالضريبة
     * @return array{gross: float, covered: float, copay: float, insurer: float, patient: float, pending: bool, lines: list<array>}
     */
    public function split(array $lines, ?PatientPolicy $policy): array
    {
        $plan = $policy && $policy->valid() ? $policy->plan : null;
        $gross = 0.0;
        $covered = 0.0;
        $pending = false;
        $out = [];
        foreach ($lines as $l) {
            $amount = round((float) $l['amount'], 2);
            $gross += $amount;
            $cover = $amount;
            $why = null;
            if (! $plan) {
                $cover = 0;
            } elseif ($this->excluded($plan, $l['product'])) {
                [$cover, $why] = [0, 'excluded'];
            } elseif (! empty($l['needs_approval'])) {
                if (($l['approved'] ?? null) === null) {
                    [$cover, $why, $pending] = [0, 'pending', true];
                } else {
                    $cover = min($amount, (float) $l['approved']);
                    $why = $cover <= 0.004 ? 'rejected' : ($cover + 0.004 < $amount ? 'partial' : null);
                }
            }
            $covered += $cover;
            $out[] = ['name' => $l['name'] ?? $l['product']->name, 'amount' => $amount, 'covered' => round($cover, 2), 'why' => $why];
        }
        $copay = $plan ? round($covered * (float) $plan->copay_percent / 100, 2) : 0.0;
        if ($plan && $plan->copay_max !== null) {
            $copay = min($copay, (float) $plan->copay_max);
        }
        $insurer = round($covered - $copay, 2);

        return ['gross' => round($gross, 2), 'covered' => round($covered, 2), 'copay' => $copay, 'insurer' => $insurer,
            'patient' => round($gross - $insurer, 2), 'pending' => $pending, 'lines' => $out];
    }

    /** بنود الزيارة بأسعارها النهائية (بالضريبة) للتقسيم والفاتورة */
    public function visitLines(MedicalVisit $visit): array
    {
        $items = $visit->items()->with('product')->get();
        if ($items->isEmpty()) {
            return [];
        }
        $priced = $this->sales->priceLines($visit->establishment, $items->map(fn ($i) => ['product_id' => $i->product_id, 'quantity' => (float) $i->quantity, 'price' => (float) $i->price])->all(), (int) $visit->branch_id);

        return $items->values()->map(fn ($i, $k) => ['item' => $i, 'product' => $i->product, 'name' => $i->name, 'quantity' => (float) $i->quantity, 'price' => (float) $i->price,
            'amount' => (float) $priced[$k]['line_total'], 'vat' => (float) ($priced[$k]['vat'] ?? 0), 'needs_approval' => $i->needs_approval,
            'approved' => $i->approved_amount === null ? null : (float) $i->approved_amount])->all();
    }

    /** بنود طلب الفحص (الباقات بسعرها والفحوص المنفردة) */
    public function labLines(LabOrder $order): array
    {
        $rows = app(Lab::class)->invoiceItems($order);
        $priced = $this->sales->priceLines($order->establishment, $rows, (int) $order->branch_id);
        $products = Product::whereIn('id', array_column($rows, 'product_id'))->get()->keyBy('id');

        return array_map(fn ($r, $k) => ['product' => $products[$r['product_id']], 'name' => $products[$r['product_id']]->name, 'quantity' => 1, 'price' => (float) $r['price'],
            'amount' => (float) $priced[$k]['line_total']], $rows, array_keys($rows));
    }

    // ───────────────────────── الفاتورة ─────────────────────────

    /**
     * فاتورة الزيارة أو طلب الفحص: المريض يدفع حصته الآن بالطريقة المختارة، وحصة الشركة دفعة «insurance»
     * تُسجل ذمة على حساب الشركة (Ledger::invoice) وتنشئ بند مطالبة.
     *
     * @param  array{method: string, reference?: ?string, financial_account_id?: ?int}  $patientPay
     */
    public function invoice(MedicalVisit|LabOrder $source, int $registerId, array $patientPay, User $user, ?PatientPolicy $policy = null): Invoice
    {
        $isVisit = $source instanceof MedicalVisit;
        if ($isVisit ? ! in_array($source->status, ['in_room', 'done', 'waiting'], true) : ($source->status === 'cancelled' || $source->invoice_id)) {
            throw ValidationException::withMessages(['invoice' => $isVisit ? __('الزيارة مغلقة (:status).', ['status' => __(MedicalVisit::STATUSES[$source->status])]) : __('الطلب ملغى أو مفوتر.')]);
        }
        if (! $isVisit && (! $source->party_id || in_array($source->invoiceRequest?->status, ['pending', 'accepted'], true))) {
            throw ValidationException::withMessages(['invoice' => $source->party_id ? __('أُرسل طلب الفاتورة مسبقًا (:number).', ['number' => $source->invoiceRequest->number]) : __('سجّل المريض عميلًا أولًا لفوترة التأمين.')]);
        }
        $register = CashRegister::forUser($user)->where('branch_id', $source->branch_id)->where('is_active', true)->findOrFail($registerId);
        $policy = $isVisit ? $source->policy : $policy;
        if ($policy && ($policy->party_id !== $source->party_id || ! $policy->valid())) {
            throw ValidationException::withMessages(['policy_id' => __('بطاقة التأمين منتهية أو موقوفة.')]);
        }
        $lines = $isVisit ? $this->visitLines($source) : $this->labLines($source);
        if (! $lines) {
            throw ValidationException::withMessages(['invoice' => __('لا بنود تُفوتر.')]);
        }
        $split = $this->split($lines, $policy);
        if ($split['pending']) {
            throw ValidationException::withMessages(['invoice' => __('بنود تنتظر رد شركة التأمين على الموافقة المسبقة.')]);
        }
        $company = $policy?->plan->company;
        $payments = [];
        if ($company && $split['insurer'] > 0) {
            $payments[] = ['method' => 'insurance', 'amount' => $split['insurer'],
                'meta' => ['payer_party_id' => $company->party_id, 'insurance_company_id' => $company->id, 'member_no' => $policy->member_no]];
        }
        if ($split['patient'] > 0) {
            $payments[] = ['method' => $patientPay['method'], 'amount' => $split['patient']] + array_intersect_key($patientPay, array_flip(['reference', 'financial_account_id', 'payment_terminal_id']));
        }
        $items = array_map(fn ($l) => ['product_id' => $l['product']->id, 'quantity' => $l['quantity'], 'price' => $l['price']], $lines);

        return DB::transaction(function () use ($source, $isVisit, $register, $user, $items, $payments, $split, $company, $policy) {
            // الزيارة أو الطلب يُقفل ويُعاد فحصه: نقرتان أو جهازان لا يفوتران مرتين ولا يُنشئان حصتي تأمين على الشركة
            $fresh = $source::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if ($isVisit ? ! in_array($fresh->status, ['in_room', 'done', 'waiting'], true) || $fresh->invoice_id
                : $fresh->status === 'cancelled' || $fresh->invoice_id || in_array(InvoiceRequest::whereKey($fresh->invoice_request_id)->value('status'), ['pending', 'accepted'], true)) {
                throw ValidationException::withMessages(['invoice' => $isVisit ? __('الزيارة مغلقة (:status).', ['status' => __(MedicalVisit::STATUSES[$fresh->status])]) : __('الطلب ملغى أو مفوتر.')]);
            }
            $approvals = $isVisit ? $source->approvals()->whereNotNull('reference')->pluck('reference')->implode(', ') : null;
            $invoice = $this->sales->create($register, ['party_id' => $source->party_id, 'items' => $items, 'payments' => $payments,
                'notes' => mb_substr(($isVisit ? 'زيارة ' : 'طلب فحص ').$source->number.($policy ? ' — '.$policy->label() : ''), 0, 500)],
                $user, ['insurance' => $split['insurer'], 'meta' => ['medical' => array_filter([
                    'source' => $isVisit ? 'medical_visit' : 'lab_order', 'number' => $source->number,
                    'insurer' => $company?->name, 'member_no' => $policy?->member_no, 'insurer_share' => $split['insurer'], 'patient_share' => $split['patient'],
                    'approval' => $approvals ?: null])]]);
            if ($company && $split['insurer'] > 0) {
                InsuranceClaimLine::create([
                    'establishment_id' => $source->establishment_id, 'insurance_company_id' => $company->id, 'invoice_id' => $invoice->id,
                    'party_id' => $source->party_id, 'patient_policy_id' => $policy->id, 'source_type' => $isVisit ? 'medical_visit' : 'lab_order',
                    'source_id' => $source->id, 'approval_ref' => $approvals ?: null, 'service_date' => now(config('app.display_timezone'))->toDateString(),
                    'gross' => $split['gross'], 'patient_share' => $split['patient'], 'amount' => $split['insurer'],
                ]);
            }
            $isVisit
                ? $source->update(['status' => 'billed', 'invoice_id' => $invoice->id, 'closed_at' => $source->closed_at ?? now()])
                : $source->update(['invoice_id' => $invoice->id]);

            return $invoice;
        });
    }
}
