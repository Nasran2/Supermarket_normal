# Arabic product names

`ARABIC_ENGLISH_BILLING_ENABLED=true` enables an optional Arabic product name below the main name on product add/edit, the purchase quick-add form and repair quick-add. The **English + Arabic** switch defaults on. English is the default typing mode while this feature is enabled; the existing Bamini/Tamil option remains available.

The main name remains required and is used by English bills and the ordinary POS catalog. Arabic bills use the saved Arabic name when enabled for that product; otherwise they use the main name. Only the selected name prints. A product without Arabic text can always be sold and billed normally. Switching Arabic off keeps its saved text for later reuse.

English typing requests an Arabic suggestion after a one-second pause. Suggestions are editable. Manual corrections (including deliberately clearing the field) are protected from later automatic replacements. Use **Get Arabic suggestion** to explicitly request a replacement. Superseded responses cannot overwrite newer typing, manual corrections or a disabled switch. Suggestions do not block saving or checkout. Automatic suggestions are not requested for Tamil or Arabic typing.

The default online provider is MyMemory. Only the product name is sent, server-side, to its English-to-Arabic GET endpoint. No prices, stock, customers, bills or API credentials are sent from the browser. Successful suggestions are cached for 30 days, and the authenticated endpoint requires existing product-create/edit permissions and is rate-limited. The [provider specification](https://mymemory.translated.net/doc/spec.php) limits a request to 500 bytes, and its [free anonymous usage](https://mymemory.translated.net/doc/usagelimits.php) is limited to 5,000 characters per day. Quota, network, invalid-response and service failures leave manual entry available; error messages are never stored as product names.

To keep Arabic names entirely manual:

```dotenv
PRODUCT_ARABIC_TRANSLATION_PROVIDER=none
```

The default is `mymemory`. No paid API key is needed. Environment values can be refreshed through the application's normal configuration-cache deployment procedure.

Migration `2026_12_23_000004_add_arabic_product_names` adds nullable `products.name_ar`, `sale_items.name_ar`, and `products.arabic_enabled` (default true). Existing names and sales are retained; historical bills without Arabic snapshots fall back to their original main name. New sales snapshot the chosen Arabic name; changing the product later does not change earlier receipts, QR bills or issued tax invoices. Bill revisions preserve the earlier name snapshot for existing products. Tax invoice snapshots also retain an optional `description_ar`; older snapshots remain valid.

Disabling the billing-language flag hides these controls, disables the suggestion endpoint and ignores submitted Arabic-name changes while preserving saved values. Re-enable it to use those names again. Deploy with `php artisan migrate --force` and `npm run build`; new JavaScript and CSS are bundled through Vite. No live bill translations or migration-time translation requests are performed.

Verification: 132 focused/regression tests passed across Arabic product names, Bamini typing/search, purchase quick-add, product options/units, receipt languages, tax PDFs, QR bills and agent commissions. Twelve JavaScript checks passed, including stale responses, manual corrections, switching off/on and existing Tamil conversion. Browser checks verified a real online suggestion, preserving a manual correction without further provider requests, default English typing, the switch, and forms from 320 to 1440px. A product created through the UI retained both names and a subsequent test sale snapshotted the corrected Arabic text. The migration was applied locally without changing existing product names or bill amounts.
