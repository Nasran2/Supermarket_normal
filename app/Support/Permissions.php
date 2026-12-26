<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Services\ReportService;
use Illuminate\Support\Facades\DB;

/** The permission catalog is shared by authorization, installation and the role editor. */
class Permissions
{
    public static function all(): array
    {
        static $cached;
        if ($cached !== null) {
            return $cached;
        }
        $catalog = [];
        $add = function ($name, $group, $label, $description, $legacy = []) use (&$catalog) {
            $catalog[$name] = compact('group', 'label', 'description', 'legacy');
        };
        $oldModules = ['categories' => 'products', 'unit-presets' => 'units', 'suppliers' => 'purchases', 'customers' => 'sales', 'expense-categories' => 'expenses', 'payment-methods' => 'settings.payment_methods', 'payment-rules' => 'settings.payment_rules'];
        foreach (Resources::all() + ['sales' => ['title' => 'Sales'], 'purchases' => ['title' => 'Purchases']] as $module => $definition) {
            foreach (['view' => 'View records and details', 'create' => 'Add new records', 'edit' => 'Edit existing records', 'delete' => 'Delete records'] as $action => $description) {
                $old = $oldModules[$module] ?? null;
                $legacy = $old ? [str_starts_with($old, 'settings.') ? $old : $old.'.'.$action] : [];
                $add($module.'.'.$action, $definition['title'], ucfirst($action), (in_array($module, ['sales', 'purchases', 'expenses']) && $action === 'delete' ? 'Reverse the transaction and retain its audit history.' : $description.'.'), $legacy);
            }
        }
        $add('sms.receipt', 'SMS', 'Send receipt SMS', 'Send a public receipt link to the invoice customer.', ['sales.receipt']);
        $add('sms.settings', 'SMS', 'Manage SMS settings', 'Change Textit credentials and admin cheque reminder preferences.', ['settings.system']);
        $add('sms.manage', 'SMS', 'Send messages and reminders', 'Preview and send individual or bulk customer SMS; view SMS history.');
        $add('dashboard.view', 'Dashboard', 'Open dashboard', 'Allow access to the dashboard page. Select its cards separately.');
        foreach (['sales' => 'Sales total', 'profit' => 'Net profit', 'expenses' => 'Expenses total', 'transactions' => 'Transaction count', 'collections' => 'Collections by payment method', 'sales_overview' => 'Sales overview chart', 'register' => 'Register status & opening cash', 'recent_sales' => 'Recent sales', 'low_stock' => 'Low stock alerts', 'top_products' => 'Top product sales', 'recent_expenses' => 'Recent expenses'] as $card => $label) {
            $add('dashboard.'.$card, 'Dashboard', $label, 'Show this dashboard card.'.($card === 'profit' ? ' Also requires View product costs.' : ''), ['dashboard.view']);
        }
        foreach ([
            'pos.access' => ['Point of sale', 'Open POS', 'Search products and build a cart. Completing an order also requires Create sales.', []],
            'pos.discount' => ['Point of sale', 'Apply discounts', 'Apply item and invoice discounts within the configured limits.', ['sales.create', 'sales.edit']],
            'pos.override_price' => ['Point of sale', 'Override selling price', 'Change the price for an order.', ['sales.create', 'sales.edit']],
            'pos.split_payment' => ['Point of sale', 'Split payments', 'Use multiple payment methods on an order.', ['sales.create', 'sales.edit']],
            'pos.due_sale' => ['Point of sale', 'Complete a sale with a balance due', 'Record unpaid or partially paid sales for a named customer.', ['sales.create']],
            'sales.void' => ['Sales', 'Void sale', 'Reverse a completed sale while retaining its audit history.', []],
            'sales.return' => ['Sales', 'Return items', 'Return purchased quantities and record refunds.', ['sales.void']],
            'sales.collect_payment' => ['Sales', 'Collect invoice payment', 'Collect the outstanding balance of an invoice.', ['sales.edit']],
            'sales.receipt' => ['Sales', 'Print receipt', 'Open and print an authorized invoice receipt.', ['sales.view', 'sales.create']],
            'purchases.void' => ['Purchases', 'Void purchase', 'Reverse a purchase and its remaining stock.', ['purchases.delete']],
            'purchases.pay' => ['Purchases', 'Pay supplier balance', 'Record a payment against an outstanding purchase.', ['purchases.edit']],
            'purchases.refund' => ['Purchases', 'Record supplier refund', 'Record money refunded by a supplier.', ['purchases.delete']],
            'purchases.set_balance' => ['Purchases', 'Set previous payment balance', 'Record historical payments before payment tracking started.', ['purchases.edit']],
            'purchases.manage_prices' => ['Purchases', 'Manage delivery prices', 'Change cost and selling prices on existing purchase stock.', []],
            'purchases.manage_charges' => ['Purchases', 'Manage additional charges', 'Add shipping and other charges; expense them or allocate them to product costs.', ['purchases.create', 'purchases.edit']],
            'products.view_cost' => ['Products', 'View product costs', 'See stock costs, margins and cost-based reports.', []],
            'products.manage_prices' => ['Products', 'Manage stock prices & costs', 'Change default product prices and remaining stock selling prices.', []],
            'products.view_history' => ['Products', 'View stock movement history', 'See movements and their related invoice references.', ['products.view']],
            'customers.collect_payment' => ['Customers', 'Collect customer payment', 'Collect and allocate a customer account payment.', ['sales.edit']],
            'customers.ledger' => ['Customers', 'View customer ledger', 'Review the customer account ledger.', ['sales.view']],
            'customers.export' => ['Customers', 'Download customer ledger', 'Export the customer ledger as PDF or CSV.', ['sales.view']],
            'suppliers.ledger' => ['Suppliers', 'View supplier ledger', 'Review purchase and payment history.', ['purchases.view']],
            'suppliers.export' => ['Suppliers', 'Download supplier ledger', 'Export the filtered supplier ledger as PDF or CSV.', ['purchases.view']],
            'units.set_default' => ['Units', 'Set default unit', 'Choose the default unit for new products.', ['units.edit']],
            'register.view' => ['Daily register', 'View own register', 'Review your register and cash summary.', []],
            'register.view_all' => ['Daily register', 'View all registers', 'Review other team members’ registers.', ['reports.register']],
            'register.open' => ['Daily register', 'Open register', 'Start a shift and record opening cash.', []],
            'register.close' => ['Daily register', 'Close register', 'End a shift and record counted cash.', []],
            'register.movement' => ['Daily register', 'Add or remove cash', 'Record a manual cash movement in your register.', ['register.close']],
            'settings.view' => ['Settings', 'View settings overview', 'Open the settings overview.', []],
            'settings.business' => ['Settings', 'Business details', 'Update company name, address, contact details and branding.', []],
            'settings.pos' => ['Settings', 'POS controls', 'Configure checkout defaults and discount limits.', []],
            'settings.receipt' => ['Settings', 'Receipt settings', 'Configure receipt layout and printing.', []],
            'settings.stock' => ['Settings', 'Stock controls', 'Configure stock rules.', ['settings.pos']],
            'settings.system' => ['Settings', 'System settings', 'Configure system preferences.', ['settings.business']],
        ] as $name => [$group, $label, $description, $legacy]) {
            $add($name, $group, $label, $description, $legacy);
        }
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $old = $action === 'view' ? 'products.view' : 'products.edit';
            $add('stock-adjustments.'.$action, 'Stock adjustments', ucfirst($action), match ($action) {
                'view' => 'View stock correction history and details.', 'create' => 'Add a stock correction.', 'edit' => 'Revise an existing stock correction.', 'delete' => 'Reverse a stock correction.',
            }, [$old]);
        }
        foreach (ReportService::TITLES as $report => $title) {
            $name = ReportService::permission($report);
            $legacyReport = match ($report) {
                'returns' => 'reports.sales', 'collections' => 'reports.payments', default => null
            };
            $add($name, 'Reports · '.$title, 'View report', 'View and filter the '.$title.' report.', $legacyReport ? [$legacyReport] : []);
            $add($name.'.pdf', 'Reports · '.$title, 'Download PDF', 'Download a formatted report with company letterhead.', $legacyReport ? [$legacyReport, $legacyReport.'.pdf'] : [$name]);
            if ($report !== 'profit') {
                $add($name.'.export', 'Reports · '.$title, 'Export CSV', 'Export all matching records to CSV.', $legacyReport ? [$legacyReport, $legacyReport.'.export'] : [$name]);
            }
        }

        foreach (['sales', 'purchase'] as $kind) {
            foreach (['view', 'create', 'approve', 'cancel', ...($kind === 'sales' ? ['refund', 'writeoff', 'return_to_supplier', 'apply_customer_due', 'allocate_other_customer'] : ['receive_refund', 'apply_supplier_credit'])] as $action) {
                $legacy = $kind === 'sales' && in_array($action, ['view', 'create', 'refund']) ? ['sales.return'] : [];
                $add($kind.'_returns.'.$action, ucfirst($kind).' returns', ucfirst(str_replace('_', ' ', $action)), 'Authorize '.str_replace('_', ' ', $action).' for '.$kind.' returns.', $legacy);
            }
        }
        foreach (['no_receipt', 'no_receipt_cash_refund', 'no_receipt_price_override', 'override_credit_price', 'no_receipt_supplier', 'no_receipt_approve'] as $action) {
            $add('sales_returns.'.$action, 'Sales returns · no receipt', ucfirst(str_replace('_', ' ', $action)), 'Authorize '.str_replace('_', ' ', $action).' without an original receipt.', []);
        }
        $add('supplier_returns.view', 'Supplier returns', 'View', 'View pending non-sellable returns.');
        $add('supplier_returns.manage', 'Supplier returns', 'Manage', 'Send and settle supplier returns.');
        $add('returns.view_cost', 'Returns', 'View historical costs', 'See return costs and allocation costs.');
        $add('settings.returns', 'Settings', 'Return settings', 'Configure return business policies.');
        foreach (['expiry.view' => 'View expiry reports', 'expiry.manage_settings' => 'Manage expiry settings', 'expiry.override_expired_sale' => 'Confirm expired sales', 'expiry.writeoff' => 'Write off expired stock', 'expiry.view_cost' => 'View expiry costs', 'purchase.expiry_edit' => 'Edit purchase expiry'] as $name => $label) {
            $add($name, 'Expiry', $label, $label.'.', match ($name) {
                'expiry.view' => ['reports.stock'], 'expiry.manage_settings' => ['settings.stock'], 'expiry.writeoff' => ['sales_returns.writeoff'], 'expiry.view_cost' => ['products.view_cost'], 'purchase.expiry_edit' => ['purchases.manage_prices'], default => []
            });
        }
        foreach (['view' => 'View labels', 'print' => 'Print labels', 'print_bulk' => 'Print multiple products', 'manage_presets' => 'Manage label presets', 'manage_settings' => 'Manage barcode settings', 'generate' => 'Generate barcodes', 'edit_product_barcode' => 'Edit product barcodes', 'view_history' => 'View print history'] as $action => $label) {
            $add('barcode.'.$action, 'Barcode labels', $label, $label.'.');
        }
        foreach (['view' => 'View cheque management', 'create' => 'Create cheque records', 'receive' => 'Receive customer cheques', 'issue' => 'Issue own cheques', 'transfer' => 'Transfer customer cheques', 'reverse_transfer' => 'Reverse a pending transfer', 'pass' => 'Mark cheques passed', 'return' => 'Mark cheques returned', 'cancel' => 'Cancel pending cheques', 'view_customer' => 'View customer cheque balances/history', 'view_supplier' => 'View supplier cheque balances/history', 'manage_settings' => 'Manage cheque settings and bank accounts', 'view_reports' => 'View cheque reports', 'export' => 'Export cheque PDF/CSV reports', 'dashboard' => 'View dashboard cheque alerts', 'override_action_date' => 'Override cheque action date'] as $action => $label) {
            $add('cheques.'.$action, 'Cheques', $label, $label.'.');
        }
        $add('cheques.edit', 'Cheques', 'Edit cheque details', 'Correct pending cheque information with an audit trail.', ['cheques.create']);
        $add('cheques.resolve_return', 'Cheques', 'Resolve returned cheques', 'Record replacement cheques or cleared payments against a returned cheque.', ['cheques.return']);
        foreach (Repairs::PERMISSIONS as $action => $label) {
            $add('repairs.'.$action, 'Phone repairs', $label, $label.'.');
        }
        foreach (Scale::PERMISSIONS as $action => $label) {
            $add('scale.'.$action, 'Weighing scale', $label, $label.'.');
        }
        foreach (Agents::PERMISSIONS as $action => $label) {
            $add('agents.'.$action, 'Agents', $label, $label.'.');
        }
        foreach (Partners::PERMISSIONS as $action => $label) {
            $add('partners.'.$action, 'Partners', $label, $label.'.');
        }
        foreach (Hr::permissions() as $name => [$group, $label]) {
            $add($name, $group, $label, $label.'.', []);
        }

        return $cached = $catalog;
    }

    public static function visible(): array
    {
        return array_filter(self::all(), fn ($info, $name) => app(\App\Services\DeveloperAccess::class)->permissionAllowed($name) && (Registers::enabled() || ! Registers::permission($name)) && (Repairs::enabled() || ! str_starts_with($name, 'repairs.')) && (config('sms.enabled') || ! str_starts_with($name, 'sms.')) && (Units::enabled() || ! Units::permission($name)) && (config('features.cheque') || ! str_starts_with($name, 'cheques.')) && (config('features.barcode') || ! str_starts_with($name, 'barcode.')) && (Scale::enabled() || ! str_starts_with($name, 'scale.')) && (Agents::enabled() || ! str_starts_with($name, 'agents.')) && (Partners::enabled() || ! str_starts_with($name, 'partners.')) && (Partners::profitSharing() || ! str_starts_with($name, 'partners.profit.')) && (Hr::enabled() || ! str_starts_with($name, 'hr.')) && (Expiry::enabled() || (! str_starts_with($name, 'expiry.') && $name !== 'purchase.expiry_edit')), ARRAY_FILTER_USE_BOTH);
    }

    public static function info(string $name): array
    {
        return self::all()[$name] ?? ['group' => 'Other', 'label' => $name, 'description' => '', 'legacy' => []];
    }

    /** Copy existing access only when a permission is introduced, never after revocation. */
    public static function install(): void
    {
        DB::transaction(function () {
            foreach (self::all() as $name => $info) {
                $permission = Permission::firstOrCreate(['name' => $name]);
                if ($permission->wasRecentlyCreated && $info['legacy']) {
                    $roleIds = DB::table('permission_role')->whereIn('permission_id', Permission::whereIn('name', $info['legacy'])->pluck('id'))->distinct()->pluck('role_id');
                    foreach ($roleIds as $roleId) {
                        DB::table('permission_role')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permission->id]);
                    }
                }
            }
            Role::where('name', 'Administrator')->where('system', true)->get()->each(fn ($role) => $role->permissions()->syncWithoutDetaching(Permission::whereIn('name', array_keys(self::all()))->pluck('id')));
        });
    }
}
