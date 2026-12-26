<?php

namespace App\Support;

use App\Services\SettingsService;

final class Scale
{
    public const PERMISSIONS = ['use' => 'Weigh products in POS', 'manage_settings' => 'Manage scale connection and products'];

    public static function enabled(): bool
    {
        return config('features.scale') === true;
    }

    public static function settings(): array
    {
        $service = app(SettingsService::class);
        $result = [];
        foreach (config('scale') as $key => $field) {
            $result[$key] = $service->get($key, $field[2]);
        }

        return $result;
    }
}
