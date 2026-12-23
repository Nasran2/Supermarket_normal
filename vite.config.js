import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
  plugins: [
    laravel({
      input: [
        'resources/css/app.css',
        'resources/css/public-bill.css',
        'resources/css/pos-workspace.css',
        'resources/js/app.js',
        'resources/js/bill-language.js',
        'resources/js/pos.js',
        'resources/js/purchase.js',
        'resources/js/product-units.js',
        'resources/js/product-name.js',
        'resources/js/product-arabic-name.js',
        'resources/js/product-popup.js',
        'resources/js/stock-adjustments.js',
        'resources/js/sales.js',
        'resources/js/barcode.js',
        'resources/js/barcode-product.js',
        'resources/js/barcode-print.js',
        'resources/js/barcode-preset.js',
      ],
      refresh: true,
    }),
    tailwindcss(),
  ],
  server: {
    watch: {
      ignored: ['**/storage/framework/views/**'],
    },
  },
});
