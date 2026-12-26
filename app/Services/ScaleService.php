<?php

namespace App\Services;

use App\Models\ScaleProduct;
use App\Support\Scale;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\RoundingNecessaryException;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class ScaleService
{
    public function quantity(ScaleProduct $mapping, string $weight, string $unit): array
    {
        $kg = $unit === 'g' ? BigDecimal::of($weight)->dividedBy(1000, 6, RoundingMode::UNNECESSARY) : BigDecimal::of($weight);
        if ($kg->isLessThanOrEqualTo(0) || $kg->isGreaterThan(Scale::settings()['scale_max_kg'])) {
            $this->fail('Weight must be above zero and within the configured scale capacity.');
        }
        $quantity = $mapping->mass_unit === 'g' ? $kg->multipliedBy(1000) : $kg;
        $precision = $mapping->product->unit->allow_decimal ? (int) app(SettingsService::class)->get('quantity_decimals', 3) : 0;
        try {
            $quantity = $quantity->toScale($precision, RoundingMode::UNNECESSARY)->toScale(3);
        } catch (RoundingNecessaryException) {
            $this->fail('This weight needs more quantity decimal places. Ask a manager to check the product unit and System settings.');
        }

        return ['quantity' => (string) $quantity, 'weight_kg' => (string) $kg];
    }

    public function fail(string $message): never
    {
        throw ValidationException::withMessages(['scale' => $message]);
    }
}
