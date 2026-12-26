<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchLease;
use App\Models\BranchLeasePayment;
use App\Models\BranchUtility;
use App\Models\CashMovement;
use App\Models\CashRegister;
use App\Services\BranchCosts;
use App\Support\Alerts;
use App\Support\DateRange;
use App\Support\Spreadsheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** ملكية الفرع وعقد إيجاره ودفعاته، وخدماته وفواتيرها، وتقرير ربح الفروع (TAS-2865) */
class BranchCostController extends Controller
{
    public function __construct(private readonly BranchCosts $costs) {}

    private function own(Request $request, $model): void
    {
        abort_unless($model && $model->establishment_id === $request->user()->establishment_id, 404);
    }

    private function back(string $message): RedirectResponse
    {
        Alerts::forget(request()->user());

        return back()->with('status', $message);
    }

    // ───────────── الملكية ─────────────

    public function ownership(Request $request, Branch $branch): RedirectResponse
    {
        $this->own($request, $branch);
        $estId = $request->user()->establishment_id;
        $data = $request->validate([
            'ownership' => ['nullable', Rule::in(array_keys(Branch::OWNERSHIP))],
            'owned_since' => ['nullable', 'date'],
            'property_value' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'deed_number' => ['nullable', 'string', 'max:60'],
            'fixed_asset_id' => ['nullable', Rule::exists('fixed_assets', 'id')->where('establishment_id', $estId)],
        ], [], ['owned_since' => __('تاريخ التملك'), 'property_value' => __('قيمة العقار'), 'deed_number' => __('رقم الصك')]);
        if (($data['ownership'] ?? null) !== 'owned') {
            $data = ['ownership' => $data['ownership'] ?? null, 'owned_since' => null, 'property_value' => null, 'deed_number' => null, 'fixed_asset_id' => null];
        }
        $branch->update($data);

        return $this->back(__('حُفظت ملكية الفرع.'));
    }

    // ───────────── عقد الإيجار ─────────────

    private function leaseRules(Request $request): array
    {
        return [
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('establishment_id', $request->user()->establishment_id)],
            'landlord_name' => ['required', 'string', 'max:150'],
            'landlord_id_number' => ['nullable', 'string', 'max:30'],
            'landlord_phone' => ['nullable', 'string', 'max:30'],
            'landlord_iban' => ['nullable', 'string', 'max:40', function ($attr, $v, $fail) {
                // رقم التحقق mod 97 لا الشكل فقط (TAS-2865)
                if (! \App\Support\Iban::checksum($v)) {
                    $fail(__('رقم الآيبان غير صحيح.'));
                }
            }],
            'contract_number' => ['nullable', 'string', 'max:60'],
            'ejar_number' => ['nullable', 'string', 'max:60'],
            'annual_rent' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'frequency' => ['required', Rule::in(array_keys(BranchLease::FREQUENCIES))],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on', 'before:'.now()->addYears(50)->toDateString()],
            'auto_renew' => ['boolean'],
            'notice_days' => ['required', 'integer', 'min:0', 'max:365'],
            'security_deposit' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'annual_increase' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', Rule::in(array_keys(BranchLease::STATUSES))],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    private function leaseData(Request $request): array
    {
        $data = $request->validate($this->leaseRules($request), [], [
            'landlord_name' => __('اسم المؤجر'), 'annual_rent' => __('الإيجار السنوي'), 'starts_on' => __('تاريخ البداية'), 'ends_on' => __('تاريخ النهاية'),
            'notice_days' => __('مدة الإشعار'), 'landlord_iban' => __('الآيبان'), 'file' => __('ملف العقد'),
        ]);
        $data['landlord_iban'] = isset($data['landlord_iban']) ? \App\Support\Iban::normalize($data['landlord_iban']) : null;
        $data['security_deposit'] = (float) ($data['security_deposit'] ?? 0);
        $data['annual_increase'] = (float) ($data['annual_increase'] ?? 0);
        $data['auto_renew'] = $request->boolean('auto_renew');
        unset($data['file']);

        return $data;
    }

    public function storeLease(Request $request, Branch $branch): RedirectResponse
    {
        $this->own($request, $branch);
        $lease = $this->costs->saveLease($branch, $this->leaseData($request), null, $request->file('file'));

        return $this->back(__('حُفظ عقد الإيجار وجدول دفعاته (:n دفعة).', ['n' => $lease->payments()->count()]));
    }

    public function updateLease(Request $request, BranchLease $lease): RedirectResponse
    {
        $this->own($request, $lease);
        $this->costs->saveLease($lease->branch, $this->leaseData($request), $lease, $request->file('file'));

        return $this->back(__('حُدّث عقد الإيجار وجدول دفعاته.'));
    }

    public function destroyLease(Request $request, BranchLease $lease): RedirectResponse
    {
        $this->own($request, $lease);
        if ($lease->payments()->where('status', 'paid')->exists()) {
            return back()->withErrors(['lease' => __('للعقد دفعات مدفوعة؛ اجعل حالته «منتهٍ» بدل حذفه.')]);
        }
        $lease->file_path && Storage::disk('local')->delete($lease->file_path);
        $lease->delete();

        return $this->back(__('حُذف عقد الإيجار.'));
    }

    public function leaseFile(Request $request, BranchLease $lease): Response
    {
        $this->own($request, $lease);
        abort_unless($lease->file_path && Storage::disk('local')->exists($lease->file_path), 404);

        return Storage::disk('local')->response($lease->file_path, $lease->file_name ?: 'lease', [], $request->boolean('download') ? 'attachment' : 'inline');
    }

    // ───────────── الدفع (صلاحية المحاسبة) ─────────────

    private function payRules(Request $request): array
    {
        return [
            'cash_register_id' => ['required', Rule::in(CashRegister::forUser($request->user())->where('is_active', true)->pluck('id')->all())],
            'method' => ['required', Rule::in(array_keys(CashMovement::METHODS))],
            'payment_terminal_id' => ['nullable', 'required_if:method,card', 'integer'],
            'financial_account_id' => ['nullable', 'required_if:method,transfer', 'integer'],
            'reference' => ['nullable', 'string', 'max:100', 'required_if:method,transfer'],
        ];
    }

    public function payLease(Request $request, BranchLeasePayment $payment): RedirectResponse
    {
        $lease = $payment->lease;
        $this->own($request, $lease);
        $data = $request->validate($this->payRules($request), ['reference.required_if' => __('اكتب رقم التحويل.')]);
        $payment = $this->costs->payLease($payment, CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']), $data, $request->user());

        return $this->back(__('دُفعت دفعة الإيجار :seq (:amount) وسُجّلت مصروفًا مقدمًا :number يُطفأ شهريًا على الفرع.', [
            'seq' => $payment->seq, 'amount' => number_format((float) $payment->amount, 2), 'number' => $payment->prepaid->number]));
    }

    // ───────────── الخدمات ─────────────

    private function utilityData(Request $request): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(BranchUtility::TYPES))],
            'provider' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:60'],
            'meter_number' => ['nullable', 'string', 'max:60'],
            'subscriber_name' => ['nullable', 'string', 'max:150'],
            'avg_bill' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'due_day' => ['nullable', 'integer', 'min:1', 'max:28'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['account_number' => __('رقم الحساب'), 'meter_number' => __('رقم العداد'), 'due_day' => __('يوم التذكير')]);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    public function storeUtility(Request $request, Branch $branch): RedirectResponse
    {
        $this->own($request, $branch);
        $branch->utilities()->create($this->utilityData($request) + ['establishment_id' => $branch->establishment_id]);

        return $this->back(__('أُضيفت الخدمة إلى الفرع.'));
    }

    public function updateUtility(Request $request, BranchUtility $utility): RedirectResponse
    {
        $this->own($request, $utility);
        $utility->update($this->utilityData($request));

        return $this->back(__('حُدّثت بيانات الخدمة.'));
    }

    public function destroyUtility(Request $request, BranchUtility $utility): RedirectResponse
    {
        $this->own($request, $utility);
        if ($utility->bills()->exists()) {
            return back()->withErrors(['utility' => __('للخدمة فواتير مسجّلة؛ أوقفها بدل حذفها.')]);
        }
        $utility->delete();

        return $this->back(__('حُذفت الخدمة.'));
    }

    public function storeBill(Request $request, BranchUtility $utility): RedirectResponse
    {
        $this->own($request, $utility);
        $data = $request->validate($this->payRules($request) + [
            'period' => ['required', 'date_format:Y-m', 'before_or_equal:'.now(config('app.display_timezone'))->format('Y-m')],
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'bill_number' => ['nullable', 'string', 'max:60'],
        ], ['reference.required_if' => __('اكتب رقم التحويل.'), 'period.before_or_equal' => __('لا تُسجَّل فاتورة لشهر لم يأتِ بعد.')], ['period' => __('شهر الفاتورة')]);
        $this->costs->payBill($utility, CashRegister::with('branch', 'openSession')->findOrFail($data['cash_register_id']), $data, $request->user());

        return $this->back(__('سُجّلت فاتورة :type لشهر :period مصروفًا على الفرع.', ['type' => $utility->typeLabel(), 'period' => "\u{2066}".$data['period']."\u{2069}"]));
    }

    // ───────────── تقرير ربح الفروع ─────────────

    public function profit(Request $request): View|Response
    {
        $u = $request->user();
        $range = DateRange::fromRequest($request, 'month');
        [$from, $to] = $range->dates();
        $branches = Branch::where('establishment_id', $u->establishment_id)->whereIn('id', $u->branchIds())->orderBy('id')->get(['id', 'public_id', 'name', 'code', 'ownership']);
        $allocate = $request->boolean('allocate');
        $report = $this->costs->profit($u->establishment_id, $from, $to, $branches->mapWithKeys(fn ($b) => [$b->id => $b->name])->all(), $allocate);
        $months = BranchCosts::monthsIn($from, $to);
        $lines = self::LINES;

        if ($format = Spreadsheet::format($request->query('export'))) {
            $keys = array_keys($report['branches']);

            return Spreadsheet::download('branch-profit-'.$from.'-'.$to, array_merge([__('البند')], array_map(fn ($k) => $report['names'][$k], $keys), [__('الإجمالي')]),
                collect($lines)->map(fn ($label, $f) => array_merge([__($label)], array_map(fn ($k) => number_format((float) $report['branches'][$k][$f], 2, '.', ''), $keys), [number_format((float) ($report['total'][$f] ?? 0), 2, '.', '')]))->values(),
                $format, __('ربح الفروع وخسارتها'));
        }

        return view('accounting.branch-profit', compact('report', 'range', 'branches', 'allocate', 'months', 'lines'));
    }

    /** بنود التقرير بالترتيب */
    public const LINES = [
        'sales' => 'صافي المبيعات', 'cost' => 'تكلفة المبيعات', 'gross' => 'مجمل الربح', 'rent' => 'الإيجار', 'utilities' => 'الخدمات (كهرباء، ماء، اتصالات)',
        'salaries' => 'الرواتب والتأمينات', 'depreciation' => 'الإهلاك', 'fixed' => 'التكاليف الثابتة', 'other_opex' => 'مصروفات تشغيلية أخرى',
        'bank' => 'المصروفات البنكية والعمولات', 'other_income' => 'إيرادات أخرى', 'net' => 'صافي الربح',
    ];
}
