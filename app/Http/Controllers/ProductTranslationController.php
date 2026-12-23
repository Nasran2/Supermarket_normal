<?php

namespace App\Http\Controllers;

use App\Services\ProductTranslationService;
use App\Support\BillLanguage;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ProductTranslationController extends Controller
{
    public function suggest(Request $request, ProductTranslationService $translations)
    {
        abort_unless(BillLanguage::enabled(), 404);
        $name = trim($request->validate(['name' => ['required', 'string', 'min:2', 'max:255']])['name']);
        if (strlen($name) > 500 || ! preg_match('/[A-Za-z]/', $name) || preg_match('/[\p{Arabic}\p{Tamil}]/u', $name)) {
            throw ValidationException::withMessages(['name' => 'Enter an English product name for an automatic Arabic suggestion.']);
        }
        try {
            return response()->json(['name' => $name, 'name_ar' => $translations->suggest($name)])->header('Cache-Control', 'private, no-store');
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }
}
