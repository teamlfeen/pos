<?php

namespace App\Accounting;

use App\Models\CashMovement;
use App\Models\FinancialAccount;
use App\Models\LedgerAccount;

/**
 * دليل الحسابات الافتراضي (على نمط الدليل الموحد للمنشآت الصغيرة في السعودية).
 * الحسابات اللي لها system_key يرحّل عليها النظام تلقائيًا، وكل حساب مالي
 * (صندوق/بنك/محفظة) حساب فرعي تحت مجموعته.
 */
class Chart
{
    /** [code, name, name_en, type, is_group, system_key, children] */
    public static function tree(): array
    {
        $expenses = [];
        $n = 1;
        foreach (CashMovement::EXPENSE_TYPES as $key => $label) {
            $expenses[] = ['52'.str_pad((string) $n++, 2, '0', STR_PAD_LEFT), $label === 'أخرى' ? 'مصروفات أخرى' : 'مصروف '.$label, ucfirst($key).' expense', 'expense', false, 'expense_'.$key];
        }
        $expenses[] = ['52'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'حصة المنشأة في التأمينات الاجتماعية', 'Employer GOSI', 'expense', false, 'expense_gosi'];
        $expenses[] = ['5220', 'مصروف الإهلاك', 'Depreciation expense', 'expense', false, 'depreciation'];
        $expenses[] = ['5221', 'خسائر استبعاد أصول ثابتة', 'Loss on asset disposal', 'expense', false, 'loss_on_disposal'];
        $expenses[] = ['5222', 'مصروف مكافأة نهاية الخدمة', 'End of service expense', 'expense', false, 'eos_expense'];
        $expenses[] = ['5223', 'مصروف برنامج الولاء', 'Loyalty program expense', 'expense', false, 'loyalty_expense'];
        $expenses[] = ['5224', 'مصروف قسائم ترويجية', 'Promotional vouchers expense', 'expense', false, 'gift_card_promo'];
        $expenses[] = ['5225', 'مصروف الكاش باك', 'Cashback expense', 'expense', false, 'cashback_expense'];
        $expenses[] = ['5226', 'رسوم نقاط لفين', 'LFEEN Points fees', 'expense', false, 'lfeen_points_expense'];
        $expenses[] = ['5227', 'اشتراكات وخدمات لفين', 'LFEEN subscriptions & services', 'expense', false, 'lfeen_services_expense'];
        $incomes = [];
        $n = 1;
        foreach (CashMovement::INCOME_TYPES as $key => $label) {
            $incomes[] = ['42'.str_pad((string) $n++, 2, '0', STR_PAD_LEFT), $label === 'أخرى' ? 'إيرادات متنوعة' : 'إيرادات '.$label, ucfirst($key).' income', 'revenue', false, 'income_'.$key];
        }

        $incomes[] = ['4220', 'أرباح بيع أصول ثابتة', 'Gain on asset disposal', 'revenue', false, 'gain_on_disposal'];
        $incomes[] = ['4221', 'إيراد أرصدة بطاقات هدايا غير مستخدمة', 'Gift card breakage', 'revenue', false, 'gift_card_breakage'];

        return [
            ['1', 'الأصول', 'Assets', 'asset', true, null, [
                ['11', 'الأصول المتداولة', 'Current assets', 'asset', true, null, [
                    ['1101', 'النقدية في الصناديق', 'Cash on hand', 'asset', true, 'group_cash'],
                    ['1102', 'البنوك', 'Banks', 'asset', true, 'group_bank'],
                    ['1103', 'المحافظ الإلكترونية', 'E-wallets', 'asset', true, 'group_wallet'],
                    ['1104', 'حساب وسيط التحويلات', 'Transfers clearing', 'asset', false, 'transfer_clearing'],
                    ['1105', 'شيكات تحت التحصيل', 'Cheques under collection', 'asset', true, 'group_cheque_in'],
                    ['1106', 'مستحقات الشبكة (مدى والبطاقات)', 'Card settlements receivable', 'asset', true, 'group_network'],
                    ['1107', 'مستحقات اشتر الآن وادفع لاحقًا', 'BNPL receivables', 'asset', true, 'group_bnpl'],
                    ['1108', 'مستحقات تطبيقات التوصيل', 'Delivery apps receivables', 'asset', true, 'group_delivery'],
                    ['1110', 'العملاء (ذمم مدينة)', 'Accounts receivable', 'asset', false, 'receivable'],
                    ['1120', 'المخزون', 'Inventory', 'asset', false, 'inventory'],
                    ['1130', 'ضريبة القيمة المضافة — المدخلات', 'VAT input', 'asset', false, 'vat_input'],
                    ['1140', 'سلف وعهد الموظفين', 'Employee advances', 'asset', false, 'employee_advances'],
                    ['1150', 'مصروفات مدفوعة مقدمًا', 'Prepaid expenses', 'asset', false, 'prepaid_expenses'],
                    ['1160', 'دفعات مقدمة للموردين', 'Supplier advances', 'asset', false, 'supplier_advances'],
                    ['1170', 'رصيد خدمات لفين', 'LFEEN services balance', 'asset', false, 'lfeen_service_balance'],
                ]],
                ['12', 'الأصول الثابتة', 'Fixed assets', 'asset', true, null, [
                    ['1201', 'الأثاث والتجهيزات', 'Furniture & fixtures', 'asset', false, 'asset_furniture'],
                    ['1202', 'الأجهزة والحاسبات', 'Equipment & computers', 'asset', false, 'asset_equipment'],
                    ['1203', 'السيارات', 'Vehicles', 'asset', false, 'asset_vehicles'],
                    ['1204', 'ديكورات وتحسينات المحلات', 'Leasehold improvements', 'asset', false, 'asset_improvements'],
                    ['1205', 'أصول ثابتة أخرى', 'Other fixed assets', 'asset', false, 'asset_other'],
                    ['1209', 'مجمع الإهلاك', 'Accumulated depreciation', 'asset', false, 'accumulated_depreciation'],
                ]],
            ]],
            ['2', 'الخصوم', 'Liabilities', 'liability', true, null, [
                ['21', 'الخصوم المتداولة', 'Current liabilities', 'liability', true, null, [
                    ['2101', 'الموردون (ذمم دائنة)', 'Accounts payable', 'liability', false, 'payable'],
                    ['2102', 'ضريبة القيمة المضافة — المخرجات', 'VAT output', 'liability', false, 'vat_output'],
                    ['2103', 'الرواتب المستحقة', 'Salaries payable', 'liability', false, 'salaries_payable'],
                    ['2104', 'التأمينات الاجتماعية المستحقة', 'GOSI payable', 'liability', false, 'gosi_payable'],
                    ['2105', 'مصروفات مستحقة', 'Accrued expenses', 'liability', false, null],
                    ['2106', 'ضريبة القيمة المضافة — صافي مستحق للهيئة', 'VAT payable (net)', 'liability', false, 'vat_payable'],
                    ['2107', 'دفعات مقدمة من العملاء (عربون)', 'Customer deposits', 'liability', false, 'customer_deposits'],
                    ['2108', 'التزام نقاط الولاء', 'Loyalty points liability', 'liability', false, 'loyalty_liability'],
                    ['2109', 'التزام بطاقات الهدايا والقسائم', 'Gift cards liability', 'liability', false, 'gift_cards'],
                    ['2110', 'شيكات صادرة مؤجلة الدفع', 'Post-dated cheques payable', 'liability', true, 'group_cheque_out'],
                    ['2111', 'تأمينات الإيجار المستردة', 'Rental security deposits', 'liability', false, 'rental_security'],
                    ['2112', 'التزام الكاش باك', 'Cashback liability', 'liability', false, 'cashback_liability'],
                    ['2113', 'حساب نقاط لفين', 'LFEEN Points account', 'liability', false, 'lfeen_points_account'],
                ]],
                ['22', 'الخصوم طويلة الأجل', 'Long-term liabilities', 'liability', true, null, [
                    ['2201', 'قروض طويلة الأجل', 'Long-term loans', 'liability', false, null],
                    ['2202', 'مخصص مكافأة نهاية الخدمة', 'End of service provision', 'liability', false, 'eos_provision'],
                ]],
            ]],
            ['3', 'حقوق الملكية', 'Equity', 'equity', true, null, [
                ['3101', 'رأس المال', 'Capital', 'equity', false, 'capital'],
                ['3102', 'جارٍ المالك', 'Owner current account', 'equity', false, 'owner_current'],
                ['3103', 'الأرصدة الافتتاحية', 'Opening balances', 'equity', false, 'opening_equity'],
                ['3104', 'الأرباح المحتجزة', 'Retained earnings', 'equity', false, 'retained_earnings'],
            ]],
            ['4', 'الإيرادات', 'Revenue', 'revenue', true, null, [
                ['41', 'إيرادات النشاط', 'Operating revenue', 'revenue', true, null, [
                    ['4101', 'المبيعات', 'Sales', 'revenue', false, 'sales'],
                    ['4102', 'مردودات المبيعات', 'Sales returns', 'revenue', false, 'sales_returns'],
                    ['4103', 'إيرادات تأجير المعدات', 'Equipment rental revenue', 'revenue', false, 'rental_revenue'],
                    ['4190', 'مرفوضات مطالبات التأمين الطبي', 'Medical insurance claim rejections', 'revenue', false, 'insurance_rejections'],
                ]],
                ['42', 'إيرادات أخرى', 'Other income', 'revenue', true, null, $incomes],
            ]],
            ['5', 'المصروفات', 'Expenses', 'expense', true, null, [
                ['51', 'تكلفة المبيعات والمخزون', 'Cost of sales', 'expense', true, null, [
                    ['5101', 'تكلفة البضاعة المباعة', 'Cost of goods sold', 'expense', false, 'cogs'],
                    ['5102', 'تلف وعجز المخزون', 'Inventory loss', 'expense', false, 'inventory_loss'],
                    ['5103', 'فروقات الجرد', 'Stock count variance', 'expense', false, 'count_variance'],
                    ['5104', 'تسويات المخزون', 'Inventory adjustments', 'expense', false, 'inventory_adjustment'],
                ]],
                ['52', 'المصروفات التشغيلية', 'Operating expenses', 'expense', true, null, $expenses],
                ['53', 'المصروفات البنكية', 'Bank charges', 'expense', true, null, [
                    ['5301', 'عمولات أجهزة الشبكة', 'Card terminal fees', 'expense', false, 'card_fees'],
                    ['5302', 'رسوم التحويلات البنكية', 'Transfer fees', 'expense', false, 'transfer_fees'],
                ]],
                ['54', 'فروقات النقدية', 'Cash differences', 'expense', true, null, [
                    ['5401', 'عجز وزيادة الصناديق', 'Cash over/short', 'expense', false, 'cash_over_short'],
                ]],
            ]],
        ];
    }

    /** ينشئ الدليل الناقص (ما يغيّر الموجود) ويربط الحسابات المالية */
    public static function ensure(int $establishmentId): void
    {
        $existing = LedgerAccount::where('establishment_id', $establishmentId)->get();
        $byCode = $existing->keyBy('code');
        $byKey = $existing->whereNotNull('system_key')->keyBy('system_key');

        $walk = function (array $nodes, ?int $parentId) use (&$walk, $establishmentId, $byCode, $byKey) {
            foreach ($nodes as $node) {
                [$code, $name, $nameEn, $type, $isGroup, $key] = $node;
                $account = ($key ? $byKey->get($key) : null) ?? $byCode->get($code);
                if ($account && $key && ! $account->system_key && $account->code === $code) {
                    $account->update(['system_key' => $key]); // حساب قديم صار النظام يرحّل عليه
                }
                if (! $account) {
                    $account = LedgerAccount::create([
                        'establishment_id' => $establishmentId, 'parent_id' => $parentId, 'code' => $code, 'name' => $name,
                        'name_en' => $nameEn, 'type' => $type, 'is_group' => $isGroup, 'system_key' => $key,
                    ]);
                }
                if (! empty($node[6])) {
                    $walk($node[6], $account->id);
                }
            }
        };
        $walk(self::tree(), null);

        FinancialAccount::where('establishment_id', $establishmentId)->withTrashed()->get()->each(fn ($fa) => self::forFinancial($fa));
    }

    /** الحساب الفرعي للحساب المالي (ينشأ أول مرة تحت مجموعته) */
    public static function forFinancial(FinancialAccount $fa): LedgerAccount
    {
        $account = LedgerAccount::where('financial_account_id', $fa->id)->first();
        $name = $fa->name.($fa->bank_name && ! str_contains($fa->name, $fa->bank_name) ? ' — '.$fa->bank_name : '');
        if ($account) {
            if ($account->name !== $name || $account->is_active !== (bool) ($fa->is_active && ! $fa->trashed())) {
                $account->update(['name' => $name, 'is_active' => $fa->is_active && ! $fa->trashed()]);
            }

            return $account;
        }
        $group = LedgerAccount::where('establishment_id', $fa->establishment_id)->where('system_key', 'group_'.$fa->type)->first();
        if (! $group) {
            self::ensure($fa->establishment_id);

            return LedgerAccount::where('financial_account_id', $fa->id)->firstOrFail();
        }
        $last = LedgerAccount::where('parent_id', $group->id)->pluck('code')->map(fn ($c) => (int) substr($c, strlen($group->code)))->max() ?? 0;

        return LedgerAccount::create([
            'establishment_id' => $fa->establishment_id, 'parent_id' => $group->id,
            'code' => $group->code.str_pad((string) ($last + 1), 2, '0', STR_PAD_LEFT), 'name' => $name,
            'type' => $group->type, 'financial_account_id' => $fa->id, 'is_active' => $fa->is_active && ! $fa->trashed(),
        ]);
    }
}
