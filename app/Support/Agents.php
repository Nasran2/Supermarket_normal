<?php

namespace App\Support;

final class Agents
{
    public const PERMISSIONS = [
        'view' => 'View agent profiles',
        'create' => 'Add agents',
        'edit' => 'Edit agents and commission settings',
        'deactivate' => 'Deactivate or reactivate agents',
        'assign' => 'Associate a sale with an agent',
        'commission.view' => 'View agent payments and commission statements',
        'commission.pay' => 'Record agent payments',
    ];

    public static function enabled(): bool
    {
        return config('features.agents') === true;
    }
}
