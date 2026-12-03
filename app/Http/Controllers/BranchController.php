<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\BranchUtility;
use App\Models\CashRegister;
use App\Models\Employee;
use App\Models\FinancialAccount;
use App\Models\FixedAsset;
use App\Models\OrgDocument;
use App\Models\Party;
use App\Models\PaymentTerminal;
use App\Services\BranchCosts;
use App\Support\BranchBrand;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** صفحة الفروع (من القائمة الجانبية تحت المنشأة)، ونافذة معاينة الفرع بتبويباتها */
class BranchController extends Controller
{
    public function index(Request $request): View
    {
        $est = $request->user()->establishment->load('activities');
        $branches = $est->branches()->with('locations', 'departments.location', 'departments.members:id,public_id,name', 'cashRegisters')->get();

        return view('branches.index', [
            'establishment' => $est,
            'branches' => $branches,
            // فريق القسم من الموظفين النشطين (من أي فرع)
            'employees' => Employee::with('branch:id,public_id,name')->where('establishment_id', $est->id)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'code', 'job_title', 'branch_id']),
            'docCounts' => OrgDocument::current()->where('establishment_id', $est->id)->whereNotNull('branch_id')
                ->reorder()->groupBy('branch_id')->selectRaw('branch_id, count(*) as n')->pluck('n', 'branch_id'),
            'employeeCounts' => Employee::where('establishment_id', $est->id)->where('status', 'active')->whereNotNull('branch_id')
                ->reorder()->groupBy('branch_id')->selectRaw('branch_id, count(*) as n')->pluck('n', 'branch_id'),
            // نوافذ الملكية والإيجار والخدمات (TAS-2865)، وحقول الدفع لمن له صلاحية المحاسبة
            'suppliers' => Party::where('establishment_id', $est->id)->where('is_supplier', true)->orderBy('name')->get(['id', 'name', 'phone']),
            'assets' => FixedAsset::where('establishment_id', $est->id)->where('status', 'active')->orderBy('code')->get(['id', 'code', 'name', 'branch_id']),
            ...($request->user()->can('accounting') ? [
                'registers' => CashRegister::with('branch', 'openSession')->forUser($request->user())->where('is_active', true)->get(),
                'terminals' => PaymentTerminal::whereIn('branch_id', $request->user()->branchIds())->where('is_active', true)->orderBy('name')->get(),
                'accounts' => FinancialAccount::where('establishment_id', $est->id)->where('is_active', true)->whereIn('type', FinancialAccount::TRANSFER_TYPES)->orderBy('name')->get(),
            ] : []),
        ]);
    }

    /** هوية الفرع (TAS-2971): لمنشأة منحتها المنصة الميزة فقط؛ الاسم بالعربية والإنجليزية وشعاران ولون، أو يتبع المنشأة */
    public function brand(Request $request, Branch $branch): RedirectResponse
    {
        $est = $request->user()->establishment;
        abort_unless($branch->establishment_id === $est->id && BranchBrand::enabled($est), 404);
        $img = ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'];
        $data = $request->validate([
            'brand_on' => ['boolean'],
            'brand_name' => ['nullable', 'string', 'max:'.BranchBrand::NAME_MAX],
            'brand_name_en' => ['nullable', 'string', 'max:'.BranchBrand::NAME_MAX],
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => $img, 'logo_dark' => $img,
            'remove_logo' => ['boolean'], 'remove_logo_dark' => ['boolean'],
        ], ['brand_color.regex' => __('اللون بصيغة ‎#RRGGBB.')], ['brand_name' => __('اسم العلامة'), 'brand_name_en' => __('اسم العلامة بالإنجليزية'), 'logo' => __('الشعار'), 'logo_dark' => __('شعار الوضع الداكن')]);
        $old = BranchBrand::get($branch);
        $hasLogo = $request->hasFile('logo') || ($old['logo'] && ! $request->boolean('remove_logo'));
        if ($request->boolean('brand_on') && blank($data['brand_name'] ?? null) && blank($data['brand_name_en'] ?? null) && ! $hasLogo) {
            return back()->withErrors(['brand_name' => __('اكتب اسم العلامة أو ارفع شعار الفرع.')])->withInput();
        }
        BranchBrand::save($branch, [
            'on' => $request->boolean('brand_on'), 'name' => $data['brand_name'] ?? null, 'name_en' => $data['brand_name_en'] ?? null, 'color' => $data['brand_color'] ?? null,
            'remove_logo' => $request->boolean('remove_logo'), 'remove_logo_dark' => $request->boolean('remove_logo_dark'),
        ], $request->file('logo'), $request->file('logo_dark'));

        return back()->with('status', __('حُفظت هوية الفرع.'));
    }

    /** معاينة الفرع (X-Peek)؛ الطلب العادي يفتح صفحة الفروع ثم النافذة */
    public function show(Request $request, Branch $branch): View|RedirectResponse
    {
        abort_unless($branch->establishment_id === $request->user()->establishment_id, 404);
        if (! $request->header('X-Peek')) {
            return redirect()->route('branches.index', ['open' => $branch->public_id]);
        }
        $branch->load([
            'activity', 'locations', 'departments.location', 'departments.members:id,public_id,name',
            'cashRegisters' => fn ($q) => $q->with('location:id,name', 'department:id,name')->orderBy('code'),
            'paymentTerminals' => fn ($q) => $q->with('cashRegister:id,name')->orderBy('name'),
            'fixedAsset:id,public_id,code,name,cost', 'leases.payments.prepaid:id,public_id,number', 'leases.party:id,name',
            'utilities.bills' => fn ($q) => $q->with('movement:id,public_id,method'),
        ]);

        return view('branches._peek', [
            'branch' => $branch,
            'est' => $request->user()->establishment,
            'documents' => OrgDocument::current()->where('establishment_id', $branch->establishment_id)->where('branch_id', $branch->id)->orderBy('expires_on')->get(),
            'profit' => $request->user()->can('accounting') ? app(BranchCosts::class)->summary($branch) : null,
            'expectedPeriod' => BranchUtility::expectedPeriod(),
            'staff' => Employee::where('establishment_id', $branch->establishment_id)->where('branch_id', $branch->id)->where('status', 'active')->with('department:id,name')->orderBy('name')->get(),
        ]);
    }
}
