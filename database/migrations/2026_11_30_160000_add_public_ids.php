<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * معرّف عام عشوائي لكل نموذج له صفحة أو رابط (HasPublicId)، فلا تُخمَّن الروابط بالأرقام المتسلسلة.
 */
return new class extends Migration
{
    public const TABLES = ['parties', 'invoice_requests', 'quotations', 'purchase_requests', 'transfer_requests', 'online_orders', 'restaurant_orders', 'table_requests', 'establishments', 'plans', 'data_requests', 'online_payments', 'payment_cards', 'payment_terminals', 'products', 'categories', 'data_imports', 'party_addresses', 'party_payment_methods', 'cash_movements', 'cheque_books', 'cheques', 'cash_registers', 'kitchen_tickets', 'invoices', 'users', 'work_orders', 'work_order_photos', 'service_appointments', 'locations', 'register_sessions', 'purchase_orders', 'purchases', 'stock_transfers', 'gift_cards', 'customer_deposits', 'prepaid_expenses', 'account_transfers', 'product_recalls', 'product_recall_contacts', 'warranty_agents', 'eos_runs', 'eos_settlements', 'employees', 'employee_leaves', 'employee_advances', 'advance_types', 'payroll_runs', 'payroll_items', 'ledger_accounts', 'journal_entries', 'budgets', 'vat_returns', 'depreciation_runs', 'fixed_assets', 'fiscal_years', 'promotions', 'price_lists', 'price_list_items', 'customer_groups', 'stock_batches', 'stock_counts', 'dining_tables', 'kitchen_stations', 'modifier_groups', 'custom_fields', 'tax_rates', 'online_stores', 'online_store_zones', 'branches', 'zatca_egs_units', 'roles'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('public_id', 24)->nullable()->unique();
                });
            }

            DB::table($table)->whereNull('public_id')->orderBy('id')->select('id')
                ->chunkById(500, function ($rows) use ($table) {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update(['public_id' => self::newId()]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'public_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropUnique(['public_id']);
                    $t->dropColumn('public_id');
                });
            }
        }
    }

    private static function newId(): string
    {
        $chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $id = '';
        for ($i = 0; $i < 20; $i++) {
            $id .= $chars[random_int(0, 35)];
        }

        return $id;
    }
};
