<?php

namespace App\Support;

use App\Models\Sale;
use Illuminate\Http\Request;

final class BillLanguage
{
    public static function enabled(): bool
    {
        return config('features.bill_languages') === true;
    }

    public static function resolve(Request $request): string
    {
        if (! self::enabled()) {
            abort_if($request->has('language') && $request->input('language') !== 'en', 404);

            return 'en';
        }

        return $request->validate(['language' => ['nullable', 'string', 'in:en,ar']])['language'] ?? 'en';
    }

    public static function label(string $key, string $language): string
    {
        $labels = config('bill_languages.labels');

        return $labels[$language][$key] ?? $labels['en'][$key] ?? $key;
    }

    public static function itemName($item, string $language): string
    {
        $name = data_get($item, 'name') ?? data_get($item, 'description', '');
        $arabic = data_get($item, 'name_ar') ?? data_get($item, 'description_ar');

        return $language === 'ar' && self::enabled() && filled($arabic) ? $arabic : $name;
    }

    public static function words(string $amount, string $currency, string $language): string
    {
        [$whole, $cents] = explode('.', Money::round($amount));
        $formatter = new \NumberFormatter($language, \NumberFormatter::SPELLOUT);

        return $language === 'ar'
            ? $formatter->format((int) $whole).' '.$currency.' و'.$formatter->format((int) $cents).' جزء من المائة فقط'
            : ucfirst($formatter->format((int) $whole)).' '.$currency.' and '.$formatter->format((int) $cents).' cents only';
    }

    public static function paymentName($payment, string $language): string
    {
        if ($language !== 'ar') {
            return $payment->method_name;
        }
        $key = match ($payment->method_type) {
            'CASH' => 'cash', 'CARD' => 'card', 'BANK' => 'bank', 'CHEQUE' => 'cheque', 'QR' => 'qr', default => null,
        };

        return $key ? self::label($key, $language) : $payment->method_name;
    }

    public static function paymentNames(Sale $sale, string $language): string
    {
        if ($language !== 'ar') {
            return $sale->payment_names ?: self::label('on_account', 'en');
        }
        $names = $sale->payments->filter(fn ($p) => config('features.cheque') || ! $p->cheque_id)
            ->map(fn ($p) => self::paymentName($p, $language))->unique();
        if (Money::compare($sale->return_credit_total, '0') > 0) {
            $names->push(self::label('return_credit', $language));
        }

        return $names->isNotEmpty() ? $names->join(' + ') : self::label('on_account', $language);
    }

    public static function paymentText(string $text): string
    {
        return collect(explode(' + ', $text))->map(fn ($name) => match (strtolower($name)) {
            'cash' => self::label('cash', 'ar'), 'card', 'credit card' => self::label('card', 'ar'),
            'bank', 'bank transfer' => self::label('bank', 'ar'), 'cheque' => self::label('cheque', 'ar'),
            'qr', 'qr payment' => self::label('qr', 'ar'), 'on account' => self::label('credit', 'ar'), default => $name,
        })->join(' + ');
    }
}
