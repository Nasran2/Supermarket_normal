# QR bills and language selection

Set these independent flags in `.env`:

```dotenv
QR_BILLING=true
ARABIC_ENGLISH_BILLING_ENABLED=true
```

Only literal lowercase `true` enables either feature. Missing, false or invalid values disable it. Agent Management and SMS settings do not affect QR billing.

`QR_BILLING=true` adds a locally generated QR code below thermal receipts and tax invoices, including reprints, previews and downloaded English/Arabic tax PDFs. Receipt paper width stays unchanged; its measured print height includes the QR code. No sale data is sent to a QR generation service.

Scanning opens a mobile-friendly customer bill at `APP_URL/b/{private-token}`. Set `APP_URL` to the deployed HTTPS address reachable by customer phones, including any installation subdirectory. A localhost or `127.0.0.1` URL cannot be opened by another device. Existing printed codes retain their original host address.

The page shows shop/customer details, bill reference/date, items, quantities, unit prices, discounts, tax, payment history, returns, totals and balance. Issued tax-invoice purchaser/supplier details are retained. It excludes internal notes, product costs, agent commissions and staff navigation. Anyone with the printed private link can view that bill. Links are not indexed, cached or passed through referrer headers. The route is rate-limited and never accepts sequential sale IDs.

English is always available. The Arabic tab and Arabic requests are enabled only by `ARABIC_ENGLISH_BILLING_ENABLED=true`; Arabic uses the bundled shaping fonts and RTL layout. Both tabs show the same recorded amounts. The print-language popup is centered, scrolls when necessary, and fits small screens. Selecting one language prints that version; cancelling prints nothing.

When QR billing is disabled, QR codes are omitted and public QR bill endpoints return 404. Existing sale/token records remain. Tokens use the existing unique `sales.receipt_token` column and can also be used by the separate SMS receipt workflow; neither feature enables the other's endpoints. No new database migration is required for QR billing.

Deploy with the updated Composer dependencies and built Vite assets (`composer install --no-dev`, `npm ci`, `npm run build`). GD is required for QR PNG generation and is already part of the existing Arabic PDF requirements. After changing environment values, refresh Laravel's configuration cache using the application's normal deployment procedure (`php artisan config:cache`). Do not copy local environment secrets into source control.

Verification: 112 focused and regression tests passed (1,838 assertions), covering the four QR/Arabic flag combinations, strict flag values, public access restrictions, stable token reuse, APP_URL/subdirectory handling, private-data exclusion, unchanged tax snapshots, both PDF languages, existing SMS/billing permissions and developer restrictions. Browser checks covered 320, 390, 768 and 1440px public bills in both languages, centered/scrollable desktop/mobile/landscape popups, one print for each selection and no print on cancellation. A separate ZXing decoder read the generated PNG and QR codes rasterized from both English and Arabic tax PDFs and confirmed the expected bill URL. Physical printer and camera checks remain deployment/hardware checks.
