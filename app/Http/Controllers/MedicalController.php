<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentProvider;
use App\Models\Branch;
use App\Models\CashRegister;
use App\Models\InsuranceApproval;
use App\Models\InsurancePlan;
use App\Models\LabOrder;
use App\Models\MedicalClinic;
use App\Models\MedicalVisit;
use App\Models\MedicalVisitDrug;
use App\Models\MedicalVisitItem;
use App\Models\Party;
use App\Models\PatientFile;
use App\Models\PatientPolicy;
use App\Models\PatientProfile;
use App\Models\Product;
use App\Models\User;
use App\Nphies\Checker;
use App\Nphies\Messages;
use App\Services\Medical;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * المجمع الطبي (TAS-2979): الاستقبال والزيارات، وملفات المرضى وبطاقات تأمينهم ومرفقاتهم،
 * والملاحظات السريرية والخدمات والموافقة المسبقة، والفاتورة بحصة المريض وحصة شركة التأمين.
 */
class MedicalController extends Controller
{
    public function __construct(private readonly Medical $medical) {}

    private function ownVisit(User $u, MedicalVisit $visit): void
    {
        abort_unless($visit->establishment_id === $u->establishment_id && $u->branchIds()->contains($visit->branch_id), 404);
    }

    private function findPatient(User $u, int $id): Party
    {
        return Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->findOrFail($id);
    }

    // ───────────────────────── الاستقبال ─────────────────────────

    /** لوحة الاستقبال: زيارات اليوم المفتوحة بالحالة، ومواعيد اليوم التي لم تبدأ زيارتها */
    public function index(Request $request): View
    {
        $u = $request->user();
        $status = $request->query('status');
        $q = trim((string) $request->query('q'));
        $tz = config('app.display_timezone');
        $base = MedicalVisit::where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds());
        $visits = (clone $base)->with('party:id,name,phone', 'clinic:id,name,name_en', 'doctor:id,name', 'policy.plan.company')
            ->when(array_key_exists((string) $status, MedicalVisit::STATUSES), fn ($x) => $x->where('status', $status),
                fn ($x) => $x->when(! $q, fn ($y) => $y->whereIn('status', ['waiting', 'in_room', 'done'])))
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('number', 'like', "%$q%")->orWhereHas('party', fn ($z) => $z->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%"))))
            ->latest('id')->paginate(30)->withQueryString();
        // المفتوحة كلها، والمفوترة والملغاة لليوم فقط
        $counts = (clone $base)->reorder()->where(fn ($x) => $x->whereIn('status', ['waiting', 'in_room', 'done'])->orWhere('created_at', '>=', now($tz)->startOfDay()->setTimezone(config('app.timezone'))))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $started = MedicalVisit::where('establishment_id', $u->establishment_id)->whereNotNull('appointment_id')->where('status', '!=', 'cancelled')->pluck('appointment_id');
        $appointments = Appointment::with('provider:id,name')->where('establishment_id', $u->establishment_id)->whereIn('branch_id', $u->branchIds())
            ->whereIn('status', ['booked', 'arrived'])->whereNotIn('id', $started)
            ->whereBetween('starts_at', [now($tz)->startOfDay()->setTimezone(config('app.timezone')), now($tz)->endOfDay()->setTimezone(config('app.timezone'))])->orderBy('starts_at')->get();

        return view('medical.index', $this->visitForm($u) + [
            'visits' => $visits, 'counts' => $counts, 'status' => $status, 'q' => $q, 'appointments' => $appointments,
        ]);
    }

    /** بيانات نافذة «زيارة جديدة» */
    private function visitForm(User $u): array
    {
        $est = $u->establishment_id;

        return [
            'branches' => Branch::whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'name']),
            'clinics' => MedicalClinic::where('establishment_id', $est)->where('is_active', true)->orderBy('sort')->get(),
            'doctors' => AppointmentProvider::where('establishment_id', $est)->where('is_active', true)->whereIn('branch_id', $u->branchIds())->orderBy('name')->get(),
            'parties' => Party::where('establishment_id', $est)->where('is_customer', true)->whereDoesntHave('insuranceCompany')->orderBy('name')->limit(2000)->get(['id', 'name', 'phone']),
            'policies' => PatientPolicy::with('plan.company')->whereHas('party', fn ($q) => $q->where('establishment_id', $est))->where('is_active', true)->get()
                ->filter->valid()->groupBy('party_id'),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate([
            'branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())],
            'party_id' => ['required', 'integer'],
            'clinic_id' => ['nullable', 'integer', Rule::exists('medical_clinics', 'id')->where('establishment_id', $u->establishment_id)],
            'doctor_id' => ['nullable', 'integer'],
            'appointment_id' => ['nullable', 'integer'],
            'policy_id' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::in(array_keys(MedicalVisit::TYPES))],
            'complaint' => ['nullable', 'string', 'max:500'],
        ], ['party_id.required' => __('اختر المريض.')]);
        $visit = $this->medical->startVisit($u, $data);

        return redirect()->route('medical.visits.show', $visit)->with('status', __('بدأت الزيارة :number.', ['number' => $visit->number]));
    }

    // ───────────────────────── المرضى ─────────────────────────

    public function patients(Request $request): View
    {
        $u = $request->user();
        $q = trim((string) $request->query('q'));
        $patients = Party::where('establishment_id', $u->establishment_id)->where('is_customer', true)->whereHas('patientProfile')
            ->with('patientProfile')
            ->when($q, fn ($x) => $x->where(fn ($y) => $y->where('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")->orWhere('national_id', 'like', "%$q%")
                ->orWhereHas('patientProfile', fn ($z) => $z->where('file_no', 'like', "%$q%"))))
            ->latest('id')->paginate(30)->withQueryString();

        return view('medical.patients', ['patients' => $patients, 'q' => $q]);
    }

    private function patientRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ]{7,20}$/'],
            'gender' => ['nullable', Rule::in(array_keys(Party::GENDERS))],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today', 'after:1900-01-01'],
            'id_type' => ['nullable', Rule::in(array_keys(PatientProfile::ID_TYPES))],
            'national_id' => ['nullable', 'string', 'max:20'],
            'nationality' => ['nullable', 'string', 'max:60'],
            'occupation' => ['nullable', Rule::in(array_keys(PatientProfile::OCCUPATIONS))],
            'marital' => ['nullable', Rule::in(array_keys(PatientProfile::MARITAL))],
            'blood_type' => ['nullable', Rule::in(PatientProfile::BLOOD)],
            'allergies' => ['nullable', 'string', 'max:500'],
            'chronic' => ['nullable', 'string', 'max:500'],
            'medications' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'emergency_name' => ['nullable', 'string', 'max:120'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function storePatient(Request $request): RedirectResponse
    {
        $data = $request->validate($this->patientRules() + ['party_id' => ['nullable', 'integer']]);
        $u = $request->user();
        $party = ! empty($data['party_id']) ? $this->findPatient($u, (int) $data['party_id']) : null;
        $party = $this->medical->savePatient($u->establishment, $data, $party);

        return redirect()->route('medical.patients.show', $party->id)->with('status', __('حُفظ ملف المريض :file.', ['file' => $party->patientProfile->file_no]));
    }

    public function patient(Request $request, int $party): View
    {
        $u = $request->user();
        $patient = $this->findPatient($u, $party);
        $profile = $this->medical->profile($patient);

        return view('medical.patient', [
            'patient' => $patient, 'profile' => $profile,
            'policies' => PatientPolicy::with('plan.company')->where('party_id', $patient->id)->latest('id')->get(),
            // الفئات الفعالة، وفئات بطاقات المريض الحالية ولو أُوقفت (حتى لا يتغير اختيارها عند التعديل)
            'plans' => InsurancePlan::with('company')->whereHas('company', fn ($q) => $q->where('establishment_id', $u->establishment_id))
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', PatientPolicy::where('party_id', $patient->id)->pluck('insurance_plan_id')))->get(),
            'visits' => MedicalVisit::with('clinic', 'doctor:id,name', 'invoice:id,public_id,number,total')->where('party_id', $patient->id)->latest('id')->limit(50)->get(),
            'labOrders' => LabOrder::where('party_id', $patient->id)->latest('id')->limit(20)->get(),
            'files' => PatientFile::where('party_id', $patient->id)->latest('id')->get(),
        ]);
    }

    public function updatePatient(Request $request, int $party): RedirectResponse
    {
        $patient = $this->findPatient($request->user(), $party);
        $this->medical->savePatient($request->user()->establishment, $request->validate($this->patientRules()), $patient);

        return back()->with('status', __('حُفظ ملف المريض.'));
    }

    private function policyRules(): array
    {
        return [
            'insurance_plan_id' => ['required', 'integer'],
            'member_no' => ['required', 'string', 'max:40'],
            'policy_no' => ['nullable', 'string', 'max:40'],
            'expires_on' => ['nullable', 'date', 'after:2000-01-01'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function storePolicy(Request $request, int $party): RedirectResponse
    {
        $patient = $this->findPatient($request->user(), $party);
        $this->medical->savePolicy($patient, $request->validate($this->policyRules()) + ['is_active' => true]);

        return back()->with('status', __('أُضيفت بطاقة التأمين.'));
    }

    public function updatePolicy(Request $request, int $party, PatientPolicy $policy): RedirectResponse
    {
        $patient = $this->findPatient($request->user(), $party);
        abort_unless($policy->party_id === $patient->id, 404);
        $this->medical->savePolicy($patient, $request->validate($this->policyRules()) + ['is_active' => $request->boolean('is_active')], $policy);

        return back()->with('status', __('حُفظت بطاقة التأمين.'));
    }

    public function upload(Request $request, int $party): RedirectResponse
    {
        $u = $request->user();
        $patient = $this->findPatient($u, $party);
        $data = $request->validate(['title' => ['required', 'string', 'max:160'], 'file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:20480'],
            'medical_visit_id' => ['nullable', 'integer', Rule::exists('medical_visits', 'id')->where('party_id', $patient->id)]],
            ['file.mimes' => __('المرفق صورة (JPG أو PNG أو WebP) أو ملف PDF.'), 'file.max' => __('حجم المرفق أكبر من 20 ميجابايت.')]);
        $f = $data['file'];
        PatientFile::create(['party_id' => $patient->id, 'medical_visit_id' => $data['medical_visit_id'] ?? null, 'title' => $data['title'],
            'path' => $f->store('patients/'.$u->establishment_id, 'local'), 'mime' => $f->getMimeType(), 'size' => (int) $f->getSize(), 'user_id' => $u->id]);

        return back()->with('status', __('أُضيف المرفق.'));
    }

    public function file(Request $request, int $party, PatientFile $file): StreamedResponse
    {
        $patient = $this->findPatient($request->user(), $party);
        abort_unless($file->party_id === $patient->id, 404);

        return Storage::disk('local')->response($file->path, $file->title.'.'.pathinfo($file->path, PATHINFO_EXTENSION));
    }

    public function remove(Request $request, int $party, PatientFile $file): RedirectResponse
    {
        $patient = $this->findPatient($request->user(), $party);
        abort_unless($file->party_id === $patient->id, 404);
        Storage::disk('local')->delete($file->path);
        $file->delete();

        return back()->with('status', __('حُذف المرفق.'));
    }

    // ───────────────────────── الزيارة ─────────────────────────

    public function show(Request $request, MedicalVisit $visit): View
    {
        $u = $request->user();
        $this->ownVisit($u, $visit);
        $visit->load('party.patientProfile', 'clinic', 'doctor', 'policy.plan.company', 'approvals.items', 'invoice', 'appointment', 'drugs.product', 'drugs.invoice:id,public_id,number');
        $lines = $this->medical->visitLines($visit);

        return view('medical.visit', [
            'visit' => $visit, 'lines' => $lines, 'split' => $lines ? $this->medical->split($lines, $visit->policy) : null,
            // رسائل نفيس (TAS-3063): ما ينقص كل رسالة، للزيارة ببطاقة تأمين فقط
            'nphies' => $visit->policy ? collect(array_keys(\App\Nphies\Codes::MESSAGES))->mapWithKeys(fn ($t) => [$t => app(Checker::class)->missing($visit, $t, $t === 'eligibility' ? [] : $lines)])->all() : [],
            'policies' => PatientPolicy::with('plan.company')->where('party_id', $visit->party_id)->where('is_active', true)->get()->filter->valid(),
            'products' => Product::where('establishment_id', $u->establishment_id)->where('is_active', true)->where('is_sellable', true)
                ->orderByRaw("CASE type WHEN 'service' THEN 0 ELSE 1 END")->orderBy('name')->limit(3000)->get(['id', 'name', 'name_en', 'sku', 'price', 'type']),
            'registers' => CashRegister::where('branch_id', $visit->branch_id)->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'history' => MedicalVisit::with('doctor:id,name')->where('party_id', $visit->party_id)->where('id', '!=', $visit->id)->latest('id')->limit(10)->get(),
            'files' => PatientFile::where('party_id', $visit->party_id)->latest('id')->limit(20)->get(),
            // أدوية الوصفة (TAS-2980): أصناف بيانات الدواء أولًا
            'drugProducts' => Product::where('establishment_id', $u->establishment_id)->where('is_active', true)->where('is_sellable', true)->where('type', '!=', 'service')
                ->orderByRaw('CASE WHEN drug_key IS NULL THEN 1 ELSE 0 END')->orderBy('name')->limit(3000)->get(['id', 'name', 'drug_ingredient', 'drug_strength', 'drug_form']),
        ]);
    }

    /** رسالة نفيس للزيارة (TAS-3063) ملف JSON: الأهلية أو الموافقة المسبقة أو المطالبة، وما ينقص في الترويسة X-Nphies-Missing */
    public function nphies(Request $request, MedicalVisit $visit, string $type): Response
    {
        $this->ownVisit($request->user(), $visit);
        $visit->load('establishment', 'party.patientProfile', 'doctor', 'policy.plan.company');
        $lines = $type === 'eligibility' ? [] : $this->medical->visitLines($visit);
        $bundle = app(Messages::class)->build($visit, $type, $lines, $lines ? $this->medical->split($lines, $visit->policy) : null);
        $missing = app(Checker::class)->missing($visit, $type, $lines);

        return response(json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, [
            'Content-Type' => 'application/fhir+json; charset=utf-8',
            'Content-Disposition' => ($request->boolean('download') ? 'attachment' : 'inline').'; filename="nphies-'.$type.'-'.$visit->number.'.json"',
            'X-Nphies-Missing' => (string) count($missing),
        ]);
    }

    public function clinical(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        $data = $request->validate([
            'complaint' => ['nullable', 'string', 'max:500'], 'diagnosis' => ['nullable', 'string', 'max:1000'], 'plan' => ['nullable', 'string', 'max:5000'],
            'history' => ['nullable', 'string', 'max:1000'], 'exam' => ['nullable', 'string', 'max:1000'],
            'vitals' => ['nullable', 'array'], 'vitals.*' => ['nullable', 'string', 'max:20'],
            'icd' => ['nullable', 'array', 'max:12'], 'icd.*.code' => ['nullable', 'string', 'max:10', 'regex:/^[A-Za-z][0-9A-Za-z.]{1,9}$/'], 'icd.*.name' => ['nullable', 'string', 'max:160'],
        ], ['icd.*.code.regex' => __('رمز ICD-10 مثل J06.9.')]);
        $this->medical->saveClinical($visit, $data);

        return back()->with('status', __('حُفظت ملاحظات الزيارة.'));
    }

    public function status(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        $data = $request->validate(['status' => ['required', Rule::in(['waiting', 'in_room', 'done', 'cancelled'])]]);
        $this->medical->setStatus($visit, $data['status']);

        return back()->with('status', __('الزيارة: :status.', ['status' => __(MedicalVisit::STATUSES[$data['status']])]));
    }

    public function policy(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        $data = $request->validate(['policy_id' => ['nullable', 'integer']]);
        $this->medical->setPolicy($visit, ! empty($data['policy_id']) ? (int) $data['policy_id'] : null);

        return back()->with('status', __('حُدّثت بطاقة التأمين للزيارة.'));
    }

    public function storeItem(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        $data = $request->validate(['product_id' => ['required', 'integer'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);
        $this->medical->addItem($visit, $data);

        return back()->with('status', __('أُضيفت الخدمة.'));
    }

    public function destroyItem(Request $request, MedicalVisit $visit, MedicalVisitItem $item): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        abort_unless($item->medical_visit_id === $visit->id, 404);
        $this->medical->removeItem($visit, $item);

        return back()->with('status', __('حُذفت الخدمة.'));
    }

    /** دواء في وصفة الزيارة (TAS-2980): صنف من المخزون، أو اسم يُكتب حين لا يتوفر في الصيدلية */
    public function storeDrug(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        abort_if($visit->status === 'cancelled', 422, __('الزيارة ملغاة.'));
        $data = $request->validate([
            'product_id' => ['nullable', 'integer', 'required_without:name', Rule::exists('products', 'id')->where('establishment_id', $visit->establishment_id)],
            'name' => ['nullable', 'string', 'max:190', 'required_without:product_id'],
            'dose' => ['nullable', 'string', 'max:60'], 'frequency' => ['nullable', 'string', 'max:60'],
            'days' => ['nullable', 'integer', 'min:1', 'max:365'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'note' => ['nullable', 'string', 'max:300'],
        ], ['product_id.required_without' => __('اختر الدواء أو اكتب اسمه.'), 'name.required_without' => __('اختر الدواء أو اكتب اسمه.')]);
        $product = isset($data['product_id']) ? Product::find($data['product_id']) : null;
        $visit->drugs()->create(['product_id' => $product?->id, 'name' => $product?->name ?? $data['name']] + Arr::only($data, ['dose', 'frequency', 'days', 'quantity', 'note']));

        return back()->with('status', __('أُضيف الدواء إلى الوصفة.'));
    }

    public function destroyDrug(Request $request, MedicalVisit $visit, MedicalVisitDrug $drug): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        abort_unless($drug->medical_visit_id === $visit->id, 404);
        abort_if($drug->invoice_id !== null, 422, __('صُرف هذا الدواء، فلا يُحذف من الوصفة.'));
        $drug->delete();

        return back()->with('status', __('حُذف الدواء من الوصفة.'));
    }

    public function storeApproval(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        $a = $this->medical->requestApproval($visit, $request->user());

        return back()->with('status', __('سُجّل طلب الموافقة :number. أرسله لشركة التأمين ثم سجّل ردها.', ['number' => $a->number]));
    }

    public function decide(Request $request, MedicalVisit $visit, InsuranceApproval $approval): RedirectResponse
    {
        $this->ownVisit($request->user(), $visit);
        abort_unless($approval->medical_visit_id === $visit->id, 404);
        $data = $request->validate(['amounts' => ['required', 'array'], 'amounts.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'reference' => ['nullable', 'string', 'max:40'], 'note' => ['nullable', 'string', 'max:500']]);
        $a = $this->medical->decideApproval($approval, $data['amounts'], $data['reference'] ?? null, $data['note'] ?? null);

        return back()->with('status', __('سُجّل رد الشركة: :status.', ['status' => __(InsuranceApproval::STATUSES[$a->status][0])]));
    }

    private function payRules(): array
    {
        return [
            'cash_register_id' => ['required', 'integer'],
            'method' => ['required', Rule::in(['cash', 'card', 'transfer', 'credit'])],
            'reference' => ['nullable', 'required_if:method,transfer', 'string', 'max:100'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
        ];
    }

    public function invoice(Request $request, MedicalVisit $visit): RedirectResponse
    {
        $u = $request->user();
        $this->ownVisit($u, $visit);
        $data = $request->validate($this->payRules(), ['reference.required_if' => __('اكتب رقم التحويل.'), 'financial_account_id.required_if' => __('اختر الحساب البنكي.')]);
        $invoice = $this->medical->invoice($visit, (int) $data['cash_register_id'], $data, $u);

        return redirect()->route('medical.visits.show', $visit)->with('status', __('صدرت الفاتورة :number.', ['number' => $invoice->number]));
    }

    /** فاتورة طلب الفحص بالتأمين (من صفحة الطلب) */
    public function labInvoice(Request $request, LabOrder $order): RedirectResponse
    {
        $u = $request->user();
        abort_unless($order->establishment_id === $u->establishment_id && $u->branchIds()->contains($order->branch_id), 404);
        $data = $request->validate($this->payRules() + ['policy_id' => ['required', 'integer']], ['reference.required_if' => __('اكتب رقم التحويل.'), 'financial_account_id.required_if' => __('اختر الحساب البنكي.')]);
        $policy = PatientPolicy::with('plan.company')->where('party_id', $order->party_id)->findOrFail($data['policy_id']);
        $invoice = $this->medical->invoice($order, (int) $data['cash_register_id'], $data, $u, $policy);

        return back()->with('status', __('صدرت الفاتورة :number.', ['number' => $invoice->number]));
    }
}
