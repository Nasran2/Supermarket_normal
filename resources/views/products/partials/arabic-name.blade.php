@php($arabicAutomatic = config('product_translation.provider') === 'mymemory')
@php($arabicProduct = ($record ?? null) instanceof \App\Models\Product ? $record : null)
<div class="product-arabic-name" data-product-arabic data-auto-translation="{{ $arabicAutomatic ? 1 : 0 }}" data-translation-url="{{ route('products.arabic-name.suggest') }}">
    <div class="product-arabic-heading">
        <div><strong>English + Arabic</strong><p>Keep the main name in English. Add an Arabic name for Arabic bills.</p></div>
        <label class="product-arabic-switch"><input type="hidden" name="arabic_enabled" value="0"><input type="checkbox" role="switch" name="arabic_enabled" value="1" aria-label="Use Arabic product name" data-arabic-toggle @checked(old('arabic_enabled', $arabicProduct?->arabic_enabled ?? true))><span aria-hidden="true"></span></label>
    </div>
    <div data-arabic-fields @if(!old('arabic_enabled', $arabicProduct?->arabic_enabled ?? true))hidden @endif>
        <div class="product-arabic-label"><label for="product-name-ar">Arabic product name <small>optional</small></label><button type="button" class="text-link" data-arabic-suggest @if(!$arabicAutomatic)hidden @endif>Get Arabic suggestion</button></div>
        <input id="product-name-ar" name="name_ar" lang="ar" dir="rtl" maxlength="255" value="{{ old('name_ar', $arabicProduct?->name_ar) }}" placeholder="اسم المنتج بالعربية" data-arabic-input autocomplete="off" aria-describedby="product-arabic-status">
        <p id="product-arabic-status" class="product-arabic-status" data-arabic-status role="status" aria-live="polite">{{ $arabicAutomatic ? 'Type an English name above for an automatic suggestion. Check the Arabic text and correct it if needed.' : 'Enter the Arabic name manually. English bills will keep the main name.' }}</p>
        @error('name_ar')<small class="text-danger">{{ $message }}</small>@enderror
        @error('arabic_enabled')<small class="text-danger">{{ $message }}</small>@enderror
    </div>
    <p class="product-arabic-off" data-arabic-off @if(old('arabic_enabled', $arabicProduct?->arabic_enabled ?? true))hidden @endif>English only. Your saved Arabic name is kept if you switch this on again.</p>
</div>
@once
    @push('scripts')@vite('resources/js/product-arabic-name.js')@endpush
@endonce
