<?php

namespace App\Http\Controllers;

use App\Models\AppointmentProvider;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\FinancialAccount;
use App\Models\InsuranceClaim;
use App\Models\InsuranceClaimLine;
use App\Models\InsuranceCompany;
use App\Models\InsurancePlan;
use App\Models\MedicalClinic;
use App\Models\Product;
use App\Models\User;
use App\Services\InsuranceClaims;
use App\Services\Medical;
use App\Services\PartyVoucherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** إعداد المجمع الطبي (العيادات، والأطباء ورسومهم، وشركات التأمين وفئاتها) ومطالبات التأمين (TAS-2979) */
class MedicalSetupController extends Controller
{
    public function __construct(private readonly Medical $medical, private readonly InsuranceClaims $claims) {}

    private function company(User $u, InsuranceCompany $company): void
    {
        abort_unless($company->establishment_id === $u->establishment_id, 404);
    }

    // ───────────────────────── الإعداد ─────────────────────────

    public function index(Request $request): View
    {
        $est = $request->user()->establishment_id;

        return view('medical.setup', [
            'tab' => in_array($request->query('tab'), ['clinics', 'doctors', 'insurance'], true) ? $request->query('tab') : 'clinics',
            'clinics' => MedicalClinic::withCount('doctors')->where('establishment_id', $est)->orderBy('sort')->orderBy('id')->get(),
            'doctors' => AppointmentProvider::with('clinic', 'branch:id,name')->where('establishment_id', $est)->orderBy('name')->get(),
            'branches' => $request->user()->branches()->orderBy('branches.id')->get(['branches.id', 'branches.name']),
            'companies' => InsuranceCompany::with('plans')->where('establishment_id', $est)->orderBy('name')->get(),
            'categories' => Category::where('establishment_id', $est)->orderBy('name')->get(['id', 'name']),
            'services' => Product::where('establishment_id', $est)->where('is_active', true)->where('type', 'service')->orderBy('name')->limit(2000)->get(['id', 'name', 'sku']),
        ]);
    }

    public function starter(Request $request): RedirectResponse
    {
        $u = $request->user();
        $n = $this->medical->starter($u->establishment, null, $u->establishment->business_kind);

        return redirect()->route('medical.setup.index')->with('status', $n ? __('أُضيفت عيادات البداية (:count).', ['count' => $n]) : __('عيادات البداية موجودة.'));
    }

    public function storeClinic(Request $request): RedirectResponse
    {
        $data = $request->validate($this->clinicRules($request->user()));
        MedicalClinic::create($data + ['establishment_id' => $request->user()->establishment_id, 'is_active' => true]);

        return redirect()->route('medical.setup.index')->with('status', __('أُضيفت العيادة.'));
    }

    public function updateClinic(Request $request, MedicalClinic $clinic): RedirectResponse
    {
        abort_unless($clinic->establishment_id === $request->user()->establishment_id, 404);
        $clinic->update($request->validate($this->clinicRules($request->user()) + ['is_active' => ['sometimes', 'boolean']]) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('medical.setup.index')->with('status', __('حُفظت العيادة.'));
    }

    private function clinicRules(User $u): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'specialty' => ['nullable', Rule::in(array_keys(Medical::SPECIALTIES))],
            'branch_id' => ['nullable', 'integer', Rule::in($u->branchIds()->all())],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
        ];
    }

    private function doctorRules(User $u): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['required', 'integer', Rule::in($u->branchIds()->all())],
            'medical_clinic_id' => ['nullable', 'integer', Rule::exists('medical_clinics', 'id')->where('establishment_id', $u->establishment_id)],
            'specialty' => ['nullable', Rule::in(array_keys(Medical::SPECIALTIES))],
            'license_no' => ['nullable', 'string', 'max:30'],
            'phone' => ['nullable', 'string', 'max:20'],
            'consult_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'followup_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'followup_days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ];
    }

    /** طبيب جديد: مقدم مواعيد بساعات عمل افتراضية (الأحد إلى الخميس، فترتان) تُعدّل من إعداد المواعيد */
    public function storeDoctor(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate($this->doctorRules($u));
        $hours = array_fill_keys(['0', '1', '2', '3', '4'], [['09:00', '13:00'], ['16:00', '21:00']]);
        AppointmentProvider::create($data + ['establishment_id' => $u->establishment_id, 'hours' => $hours, 'is_active' => true,
            'title' => $data['title'] ?? (isset($data['specialty']) ? Medical::SPECIALTIES[$data['specialty']] : null)]);

        return redirect()->route('medical.setup.index', ['tab' => 'doctors'])->with('status', __('أُضيف الطبيب. عدّل ساعات عمله من إعداد المواعيد.'));
    }

    public function updateDoctor(Request $request, AppointmentProvider $doctor): RedirectResponse
    {
        $u = $request->user();
        abort_unless($doctor->establishment_id === $u->establishment_id, 404);
        $doctor->update($request->validate($this->doctorRules($u)));

        return redirect()->route('medical.setup.index', ['tab' => 'doctors'])->with('status', __('حُفظ الطبيب.'));
    }

    // ───────────────────────── شركات التأمين ─────────────────────────

    private function companyRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'name_en' => ['nullable', 'string', 'max:120'],
            'payer_code' => ['nullable', 'string', 'max:30'], 'tpa' => ['nullable', 'string', 'max:120'],
            'claim_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }

    public function insurersStarter(Request $request): RedirectResponse
    {
        $n = $this->medical->starterInsurers($request->user()->establishment);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('أُضيفت :count شركة. أضف فئات كل شركة حسب عقدها.', ['count' => $n]));
    }

    public function storeCompany(Request $request): RedirectResponse
    {
        $this->medical->saveCompany($request->user()->establishment, $request->validate($this->companyRules()) + ['is_active' => true]);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('أُضيفت شركة التأمين.'));
    }

    public function updateCompany(Request $request, InsuranceCompany $company): RedirectResponse
    {
        $this->company($request->user(), $company);
        $this->medical->saveCompany($request->user()->establishment, $request->validate($this->companyRules()) + ['is_active' => $request->boolean('is_active')], $company);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('حُفظت شركة التأمين.'));
    }

    /** ترخيص المنشأة في نفيس (TAS-3063): مرسل رسائل الأهلية والموافقات والمطالبات */
    public function saveNphies(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'license' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'moh_license' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'provider_type' => ['nullable', Rule::in(array_keys(\App\Nphies\Codes::PROVIDER_TYPES))],
        ], ['license.regex' => __('رقم الترخيص: أحرف إنجليزية وأرقام وشرطة فقط.'), 'moh_license.regex' => __('رقم الترخيص: أحرف إنجليزية وأرقام وشرطة فقط.')]);
        $est = $request->user()->establishment;
        $settings = $est->settings ?? [];
        $settings['nphies'] = array_filter(['license' => trim((string) ($data['license'] ?? '')) ?: null, 'moh_license' => trim((string) ($data['moh_license'] ?? '')) ?: null,
            'provider_type' => $data['provider_type'] ?? null]);
        $est->update(['settings' => $settings]);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('حُفظت بيانات نفيس.'));
    }

    private function planData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'], 'network' => ['nullable', 'string', 'max:60'],
            'copay_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'copay_max' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'approval_over' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'excluded_categories' => ['nullable', 'array'], 'excluded_categories.*' => ['integer'],
            'excluded_products' => ['nullable', 'array'], 'excluded_products.*' => ['integer'],
        ]);
        $est = $request->user()->establishment_id;
        $data['excluded'] = array_filter([
            'categories' => Category::where('establishment_id', $est)->whereIn('id', $data['excluded_categories'] ?? [])->pluck('id')->all(),
            'products' => Product::where('establishment_id', $est)->whereIn('id', $data['excluded_products'] ?? [])->pluck('id')->all(),
        ]) ?: null;
        unset($data['excluded_categories'], $data['excluded_products']);

        return $data;
    }

    public function storePlan(Request $request, InsuranceCompany $company): RedirectResponse
    {
        $this->company($request->user(), $company);
        $company->plans()->create($this->planData($request) + ['is_active' => true]);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('أُضيفت الفئة.'));
    }

    public function updatePlan(Request $request, InsurancePlan $plan): RedirectResponse
    {
        $this->company($request->user(), $plan->company);
        $plan->update($this->planData($request) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('medical.setup.index', ['tab' => 'insurance'])->with('status', __('حُفظت الفئة.'));
    }

    // ───────────────────────── المطالبات ─────────────────────────

    public function claims(Request $request): View
    {
        $est = $request->user()->establishment_id;
        $status = $request->query('status');

        return view('medical.claims', [
            'status' => $status,
            'pending' => InsuranceClaimLine::with('company')->where('establishment_id', $est)->whereNull('insurance_claim_id')->reorder()
                ->selectRaw('insurance_company_id, COUNT(*) as n, SUM(amount) as total, MIN(service_date) as oldest')->groupBy('insurance_company_id')->get(),
            'claims' => InsuranceClaim::with('company')->where('establishment_id', $est)
                ->when(array_key_exists((string) $status, InsuranceClaim::STATUSES), fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(30)->withQueryString(),
            'companies' => InsuranceCompany::where('establishment_id', $est)->orderBy('name')->get(),
        ]);
    }

    public function storeClaim(Request $request): RedirectResponse
    {
        $u = $request->user();
        $data = $request->validate(['insurance_company_id' => ['required', 'integer'], 'to' => ['nullable', 'date']]);
        $company = InsuranceCompany::where('establishment_id', $u->establishment_id)->findOrFail($data['insurance_company_id']);
        $claim = $this->claims->create($company, $u, $data['to'] ?? null);

        return redirect()->route('medical.claims.show', $claim)->with('status', __('أُنشئت المطالبة :number مسودة.', ['number' => $claim->number]));
    }

    private function ownClaim(User $u, InsuranceClaim $claim): void
    {
        abort_unless($claim->establishment_id === $u->establishment_id, 404);
    }

    public function showClaim(Request $request, InsuranceClaim $claim): View
    {
        $u = $request->user();
        $this->ownClaim($u, $claim);
        $claim->load('company', 'movement', 'lines.invoice', 'lines.party', 'lines.policy');

        return view('medical.claim', [
            'claim' => $claim,
            'registers' => CashRegister::whereIn('branch_id', $u->branchIds())->where('is_active', true)->orderBy('id')->get(['id', 'name']),
            'accounts' => FinancialAccount::where('establishment_id', $u->establishment_id)->where('type', 'bank')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function submit(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $this->ownClaim($request->user(), $claim);
        $this->claims->submit($claim);

        return back()->with('status', __('أُرسلت المطالبة. سجّل رد الشركة عند وصوله.'));
    }

    public function respond(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $this->ownClaim($request->user(), $claim);
        $data = $request->validate(['lines' => ['nullable', 'array'], 'lines.*.rejected' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'lines.*.reason' => ['nullable', 'string', 'max:255']]);
        $claim = $this->claims->respond($claim, $data['lines'] ?? []);

        return back()->with('status', __('سُجّل رد الشركة: :status.', ['status' => __(InsuranceClaim::STATUSES[$claim->status][0])]));
    }

    public function pay(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $u = $request->user();
        $this->ownClaim($u, $claim);
        $data = $request->validate(['cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')->whereIn('branch_id', $u->branchIds()->all())]]
            + PartyVoucherService::paymentRules(), array_map('__', PartyVoucherService::PAYMENT_MESSAGES));
        $register = CashRegister::findOrFail($data['cash_register_id']);
        unset($data['cash_register_id']);
        $movement = $this->claims->pay($claim, $register, $data, $u);

        return back()->with('status', __('سُجّل السداد بسند القبض :number.', ['number' => $movement->voucher_number]));
    }

    public function removeLine(Request $request, InsuranceClaim $claim, InsuranceClaimLine $line): RedirectResponse
    {
        $this->ownClaim($request->user(), $claim);
        abort_unless($line->insurance_claim_id === $claim->id, 404);
        $claim = $this->claims->detach($claim, $line);

        return $claim->exists ? back()->with('status', __('أُخرج البند من المطالبة.')) : redirect()->route('medical.claims.index')->with('status', __('حُذفت المطالبة الفارغة.'));
    }

    public function export(Request $request, InsuranceClaim $claim): Response
    {
        $this->ownClaim($request->user(), $claim);

        return response($this->claims->csv($claim), 200, ['Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$claim->number.'.csv"']);
    }
}
