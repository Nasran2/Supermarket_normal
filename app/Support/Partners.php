<?php

namespace App\Support;

use App\Services\SettingsService;

final class Partners
{
    public const PERMISSIONS = [
        'view' => 'View partners and capital balances',
        'create' => 'Add partners',
        'edit' => 'Edit partners',
        'deactivate' => 'Deactivate partners',
        'capital.view' => 'View capital history',
        'capital.record' => 'Record capital investments and withdrawals',
        'profit.view' => 'View automatic profit shares, adjustments and payouts',
        'profit.allocate' => 'Manage profit percentages and adjustments',
        'profit.pay' => 'Record profit payouts',
        'manage_settings' => 'Manage partner settings',
    ];

    public static function enabled(): bool
    {
        return config('features.partners') === true;
    }

    public static function profitSharing(): bool
    {
        return self::enabled() && (bool) app(SettingsService::class)->get('partner_profit_sharing', false);
    }
}
