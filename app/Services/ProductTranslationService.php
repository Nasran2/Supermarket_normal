<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ProductTranslationService
{
    public function suggest(string $name): string
    {
        if (config('product_translation.provider') !== 'mymemory') {
            throw new RuntimeException('Automatic suggestions are unavailable. You can enter the Arabic name manually.');
        }
        $key = 'product-arabic:v1:'.hash('sha256', $name);
        if ($cached = Cache::get($key)) {
            return $cached;
        }
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(6)->get('https://api.mymemory.translated.net/get', ['q' => $name, 'langpair' => 'en|ar', 'mt' => 1]);
            $value = $response->json('responseData.translatedText');
            if (! $response->successful() || (int) $response->json('responseStatus') !== 200 || $response->json('quotaFinished') || ! is_string($value)) {
                throw new RuntimeException;
            }
            $value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($value === '' || mb_strlen($value) > 255 || ! preg_match('/\p{Arabic}/u', $value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value)) {
                throw new RuntimeException;
            }
            Cache::put($key, $value, now()->addDays(30));

            return $value;
        } catch (Throwable $e) {
            throw new RuntimeException('No Arabic suggestion is available right now. Enter or correct the Arabic name manually.');
        }
    }
}
