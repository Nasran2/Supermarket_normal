<?php

namespace App\Services;

use App\Models\Sale;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QrBillingService
{
    public static function enabled(): bool
    {
        return config('features.qr_billing') === true;
    }

    public function url(string $token): string
    {
        return rtrim(config('app.url'), '/').'/b/'.$token;
    }

    public function forSale(Sale $sale): ?array
    {
        if (! self::enabled()) {
            return null;
        }
        $token = DB::transaction(function () use ($sale) {
            $locked = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
            if (! $locked->receipt_token) {
                $locked->receipt_token = Str::random(64);
                $locked->save();
            }

            return $locked->receipt_token;
        });
        $url = $this->url($token);
        // Generate locally: no sale details or receipt links are sent to a third-party QR service.
        $png = (new Writer(new GDLibRenderer(360, 4)))->writeString($url, 'UTF-8', ErrorCorrectionLevel::M());

        return ['url' => $url, 'image' => 'data:image/png;base64,'.base64_encode($png)];
    }
}
