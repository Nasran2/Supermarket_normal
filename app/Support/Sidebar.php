<?php

namespace App\Support;

use App\Models\User;
use App\Services\DeveloperRouteAccess;
use App\Services\ReportService;

class Sidebar
{
    public static function sections(User $user): array
    {
        $link = fn ($label, $route, $parameters, $permissions, $active = false) => ['label' => $label, 'url' => route($route, $parameters), 'permissions' => (array) $permissions, 'active' => $active, 'developer_allowed' => DeveloperRouteAccess::navigationAllowed($route, $parameters)];
        $group = function ($label, $icon, $children) use ($user) {
            $children = array_values(array_filter($children, fn ($c) => $c['developer_allowed'] && collect($c['permissions'])->every(fn ($p) => $user->hasPermission($p))));

            return ['label' => $label, 'icon' => $icon, 'children' => $children, 'active' => collect($children)->contains('active', true)];
        };
        $resource = function ($key, $label, $icon, $singular) use ($link, $group) {
            $active = request()->route('resource') === $key;

            return $group($label, $icon, [
                $link('All '.strtolower($label), 'manage.index', $key, Resources::permission($key, 'view'), $active && ! request()->routeIs('manage.create')),
                $link('Add '.$singular, 'manage.create', $key, Resources::permission($key, 'create'), $active && request()->routeIs('manage.create')),
            ]);
        };
        $reportsHidden = class_exists(SecretControl::class) && SecretControl::isHidden('disable_reports');
        $salesLinks = [$link('All sales', 'sales.index', [], 'sales.view', request()->is('sales*')), $link('New sale', 'pos.index', [], ['pos.access', 'sales.create']), $link('Sales Return', 'returns.create', 'sales', 'sales_returns.create', request()->routeIs('returns.create') && request()->route('kind') === 'sales'), $link('Sales Returns Report', 'returns.index', 'sales', 'sales_returns.view', request()->routeIs('returns.index') && request()->route('kind') === 'sales')];
        if (! $reportsHidden) {
            $salesLinks[] = $link('Sales report', 'reports.show', 'sales', 'reports.sales');
        }

        $purchaseLinks = [$link('All purchases', 'purchases.index', [], 'purchases.view', request()->is('purchases*') && ! request()->routeIs('purchases.create')), $link('Add purchase', 'purchases.create', [], 'purchases.create', request()->routeIs('purchases.create')), $link('Purchase Return', 'returns.create', 'purchase', 'purchase_returns.create', request()->routeIs('returns.create') && request()->route('kind') === 'purchase'), $link('Purchase Returns Report', 'returns.index', 'purchase', 'purchase_returns.view', request()->routeIs('returns.index') && request()->route('kind') === 'purchase')];
        if (! $reportsHidden) {
            $purchaseLinks[] = $link('Purchase report', 'reports.show', 'purchases', 'reports.purchases');
        }

        $registerLinks = [$link('Register & history', 'register.index', [], 'register.view', request()->is('register*'))];
        if (! $reportsHidden) {
            $registerLinks[] = $link('Register report', 'reports.show', 'register', 'reports.register');
            $registerLinks[] = $link('Cash summary', 'reports.show', 'cash', 'reports.cash');
        }

        $workspace = [
            $group('Sales', 'receipt-text', $salesLinks),
            $group('Purchases', 'package-open', $purchaseLinks),
            $group('Daily register', 'wallet', $registerLinks),
        ];
        if (Repairs::enabled()) {
            $repairLinks = [
                $link('Repair jobs', 'repairs.index', [], 'repairs.view', request()->routeIs('repairs.index', 'repairs.show')),
                $link('Receive device', 'repairs.create', [], ['repairs.view', 'repairs.create'], request()->routeIs('repairs.create')),
            ];
            if (! $reportsHidden) {
                $repairLinks[] = $link('Repair reports', 'repairs.reports', [], 'repairs.reports', request()->routeIs('repairs.reports'));
            }
            $repairLinks[] = $link('Device catalog', 'repairs.catalog', [], 'repairs.settings', request()->routeIs('repairs.catalog*'));
            $repairLinks[] = $link('Repair settings', 'repairs.settings', [], 'repairs.settings', request()->routeIs('repairs.settings*'));
            $workspace[] = $group('Phone repairs', 'settings-2', $repairLinks);
        }
        if (Agents::enabled()) {
            $workspace[] = $group('Agents', 'contact', [
                $link('All agents', 'agents.index', [], 'agents.view', request()->routeIs('agents.index', 'agents.show', 'agents.edit')),
                $link('Add agent', 'agents.create', [], ['agents.view', 'agents.create'], request()->routeIs('agents.create')),
                $link('Payments', 'agents.payments.index', [], 'agents.commission.view', request()->routeIs('agents.payments.*')),
            ]);
        }
        if (Partners::enabled()) {
            $workspace[] = $group('Partners', 'users', [
                $link('All partners', 'partners.index', [], 'partners.view', request()->routeIs('partners.index', 'partners.show', 'partners.edit')),
                $link('Add partner', 'partners.create', [], ['partners.view', 'partners.create'], request()->routeIs('partners.create')),
                $link('Capital history', 'partners.capital.index', [], 'partners.capital.view', request()->routeIs('partners.capital.*')),
                ...($user->hasPermission('partners.capital.view') || $user->hasPermission('partners.profit.view')) ? [$link('Record payments', 'partners.payments.index', [], [], request()->routeIs('partners.payments.*'))] : [],
                ...Partners::profitSharing() ? [$link('Profit sharing', 'partners.profit.index', [], 'partners.profit.view', request()->routeIs('partners.profit.*'))] : [],
            ]);
        }
        $products = $resource('products', 'Products', 'package', 'product');
        foreach ([$link('Stock adjustments', 'adjustments.index', [], 'stock-adjustments.view', request()->is('stock-adjustments*') && ! request()->routeIs('adjustments.create')), $link('New adjustment', 'adjustments.create', [], 'stock-adjustments.create', request()->routeIs('adjustments.create')), $link('Low stock', 'manage.index', ['resource' => 'products', 'low_stock' => 1], 'products.view')] as $child) {
            if ($child['developer_allowed'] && $user->hasPermission($child['permissions'][0])) {
                $products['children'][] = $child;
            }
        }
        $products['active'] = collect($products['children'])->contains('active', true);
        $expenses = $resource('expenses', 'Expenses', 'circle-dollar-sign', 'expense');
        foreach ([$link('Expense categories', 'manage.index', 'expense-categories', 'expense-categories.view', request()->route('resource') === 'expense-categories'), $link('Add expense category', 'manage.create', 'expense-categories', 'expense-categories.create')] as $child) {
            if ($child['developer_allowed'] && $user->hasPermission($child['permissions'][0])) {
                $expenses['children'][] = $child;
            }
        }
        $expenses['active'] = collect($expenses['children'])->contains('active', true);
        $inventory = [$products, $resource('categories', 'Categories', 'tags', 'category'), $resource('units', 'Units', 'ruler', 'unit'), $resource('unit-presets', 'Multiple units', 'boxes', 'unit preset'), $group('Suppliers', 'truck', [$link('All suppliers', 'manage.index', 'suppliers', 'suppliers.view'), $link('Add supplier', 'manage.create', 'suppliers', 'suppliers.create'), $link('Supplier Returns', 'returns.suppliers', [], 'supplier_returns.view', request()->routeIs('returns.suppliers'))]), $resource('customers', 'Customers', 'contact', 'customer'), $expenses];
        if (config('features.cheque')) {
            $inventory[] = $group('Cheques', 'landmark', [$link('All Cheques', 'cheques.index', [], 'cheques.view', request()->routeIs('cheques.index')), $link('Received Cheques', 'cheques.tab', 'received', 'cheques.view'), $link('Issued Cheques', 'cheques.tab', 'issued', 'cheques.view'), $link('Third-Party Cheques', 'cheques.tab', 'third-party', 'cheques.view'), $link('Due Soon', 'cheques.tab', 'due-soon', 'cheques.view'), $link('Returned Cheques', 'cheques.tab', 'returned', 'cheques.view'), $link('Cheque Report', 'cheques.report', [], 'cheques.view_reports')]);
        }
        if (config('features.barcode')) {
            $inventory[] = $group('Barcode Labels', 'barcode', [$link('Print Labels', 'barcode.index', [], 'barcode.view', request()->routeIs('barcode.index', 'barcode.print')), $link('Presets', 'barcode.presets.index', [], 'barcode.manage_presets', request()->routeIs('barcode.presets.*')), $link('Print history', 'barcode.history', [], 'barcode.view_history', request()->routeIs('barcode.history'))]);
        }
        if ($reportsHidden) {
            $reports = [];
        } else {
            $titles = ReportService::titles();
            $reports = [$link('All reports', 'reports.index', [], [], request()->routeIs('reports.index'))];
            foreach ($titles as $key => $title) {
                $reports[] = $link($title, 'reports.show', $key, ReportService::permission($key), request()->route('report') === $key);
            }
            if (! collect(array_keys($titles))->contains(fn ($kind) => $user->hasPermission(ReportService::permission($kind)))) {
                $reports = [];
            }
            if (Expiry::enabled()) {
                $reports[] = $link('Expiry report', 'expiry.index', [], 'expiry.view', request()->routeIs('expiry.*'));
            }
            if (config('features.cheque')) {
                $reports[] = $link('Cheques', 'cheques.report', [], 'cheques.view_reports', request()->routeIs('cheques.report'));
            }
        }
        $hr = [];
        if (Hr::enabled()) {
            foreach (['hr.view' => ['Overview', 'hr.index'], 'hr.staff.view' => ['Staff', 'hr.staff.index'], 'hr.attendance.view' => ['Attendance', 'hr.attendance'], 'hr.leave.view' => ['Leave requests', 'hr.leave'], 'hr.payroll.view' => ['Payroll', 'hr.payroll.index'], 'hr.payments.view' => ['Payments & advances', 'hr.payments'], 'hr.setup.view' => ['HR setup', 'hr.setup']] as $permission => [$label,$route]) {
                $hr[] = $link($label, $route, [], $permission, request()->routeIs($route) || (in_array($route, ['hr.staff.index', 'hr.payroll.index']) && request()->routeIs(str_replace('.index', '', $route).'.*')));
            }
        }
        if (Hr::enabled() && collect(array_keys(Hr::REPORTS))->contains(fn ($kind) => $user->hasPermission('hr.reports.'.$kind.'.view'))) {
            $hr[] = $link('HR reports', 'hr.reports.index', [], [], request()->routeIs('hr.reports.*'));
        }
        $settings = [$link('Overview', 'settings.index', [], 'settings.view', request()->routeIs('settings.index'))];
        foreach (['branding' => ['Appearance & branding', 'settings.business'], 'business' => ['Business', 'settings.business'], 'pos' => ['Point of sale', 'settings.pos'], 'customer_tax' => ['Tax settings', 'settings.business'], 'receipt' => ['Receipt', 'settings.receipt'], 'stock' => ['Stock controls', 'settings.stock'], 'system' => ['System', 'settings.system']] as $key => [$title, $permission]) {
            if ($key === 'customer_tax' && ! config('features.customer_tax')) {
                continue;
            }
            if ($key === 'branding' && ! Branding::enabled()) {
                continue;
            }
            $settings[] = $link($title, 'settings.edit', $key, $permission, request()->route('group') === $key);
        }
        if (Repairs::enabled()) {
            $settings[] = $link('Repair settings', 'repairs.settings', [], 'repairs.settings', request()->routeIs('repairs.settings'));
        }
        if (config('sms.enabled')) {
            $settings[] = $link('SMS', 'settings.sms', [], 'sms.settings', request()->routeIs('settings.sms*'));
        }
        if (config('features.barcode')) {
            $settings[] = $link('Barcode', 'barcode.settings', [], 'barcode.manage_settings', request()->routeIs('barcode.settings*'));
        }
        if (config('features.cheque')) {
            $settings[] = $link('Cheques', 'cheques.settings', [], 'cheques.manage_settings', request()->routeIs('cheques.settings'));
        }
        if (Partners::enabled()) {
            $settings[] = $link('Partners', 'settings.edit', 'partners', 'partners.manage_settings', request()->route('group') === 'partners');
        }
        if (Scale::enabled()) {
            $settings[] = $link('Weighing scale', 'scale.settings', [], 'scale.manage_settings', request()->routeIs('scale.settings*'));
        }
        if (Expiry::enabled()) {
            $settings[] = $link('Expiry dates', 'settings.edit', 'expiry', 'expiry.manage_settings', request()->route('group') === 'expiry');
        }
        if ($user->isAdministrator()) {
            $settings[] = $link('Database migrations', 'migration.index', [], [], request()->routeIs('migration.*'));
        }
        foreach (['payment-methods' => ['Payment methods', 'payment method']] as $key => [$title, $singular]) {
            $settings[] = $link($title, 'manage.index', $key, Resources::permission($key, 'view'), request()->route('resource') === $key && ! request()->routeIs('manage.create'));
            $settings[] = $link('Add '.$singular, 'manage.create', $key, Resources::permission($key, 'create'), request()->route('resource') === $key && request()->routeIs('manage.create'));
        }

        return ['WORKSPACE' => $workspace, 'INVENTORY' => $inventory, 'MANAGEMENT' => [$group('Human resources', 'users-round', $hr), $group('Reports', 'chart-no-axes-combined', $reports), $resource('users', 'Users', 'users', 'user'), $resource('roles', 'Roles & permissions', 'shield-check', 'role'), $group('Settings', 'settings-2', $settings)]];
    }
}
