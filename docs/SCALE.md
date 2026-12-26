# Live weighing scale

The POS receives net weight from a serial device connected to the cashier PC or laptop. Cashiers select a product in the F8 popup, watch weight and price update, then add the exact measured quantity to the normal cart. Product names, prices, stock, tax and discounts come from this system. The scale supplies net weight.

## Installation

1. Set `SCALE=true` in the server `.env`. The default in `.env.example` is false; only the literal true value enables the feature.
2. Run `php artisan migrate --force` and `php artisan config:clear`. The scale migrations install its product eligibility table and permissions. The second migration supports databases that already received the initial development schema.
3. Open Settings → Roles & permissions. Grant `scale.use` to weighing cashiers and `scale.manage_settings` to managers. Existing POS access, register, checkout, price and discount permissions still apply. Existing cashier roles are not automatically granted scale access.
4. Use active products whose primary unit is exactly `kg` or `g`. For kg, allow decimal quantities and use three quantity decimal places in System settings. Enable eligible products under Settings → Weighing scale.
5. Configure the actual serial parameters and output format supplied for the device. Defaults are examples. Use a suitable RS232 cable, supplier-confirmed pinout and USB-to-RS232 adapter/driver if necessary.
6. Open POS in desktop Chrome/Edge using HTTPS or localhost on the cashier computer. Press F8, choose Connect scale to this computer and select the correct port. Select a product and price/batch. Continuous readings then update automatically. The previously chosen port reconnects when reopening the popup during that page session. Reloading requires connection again; Disconnect forgets the selected port for the session.
7. Give the client `output/pdf/scale-client-guide.pdf` and perform its known-weight test before customer sales.

The client guide is also downloaded through the authorized `/scale/guide` route. Its source is `scripts/build-scale-guide.py`, using ReportLab, the supplied device photo and the demonstration screenshot. This PDF contains connection steps, manager setup, cashier instructions, troubleshooting and client acceptance checks.

## Supported serial output

The reader is passive: it sends no device commands and does not guess a polling protocol. It accepts complete CR/LF-terminated lines only:

- Status format: `ST,NT,0.750kg` (stable net), `US,NT,750g` (unstable net).
- Plain format: `0.750 kg` or `750 g`. This output does not convey stability, so the cashier must confirm stability for the current value. Confirmation resets on weight changes.

Both accept optional signs and up to three decimal places. Units must explicitly be kg or g. Gross-weight fields, overload messages, missing units, additional fields, unrecognized framing and overlong messages are rejected. Connection help shows managers the last complete raw message using text content, allowing the actual device format to be identified without guessing.

Only fresh, stable, positive weights within capacity can be added. Frames expire after three seconds without fresh input. A changed reading invalidates the previous quote. Add requests a fresh server quote and checks that the reading is still current before committing the cart line. Disconnecting or closing releases the serial reader and port; late port chooser results cannot open a connection after the popup closes.

The backend converts kg/g into the product's primary unit using exact decimal arithmetic, rejects unsupported quantity precision, and reuses the existing checkout service to validate the combined current cart and candidate line. This checks stock, price/batch, expiry and discounts. The regular checkout persists measured quantity and deducts stock; previewing weight does not write a sale or change stock.

## Feature gating

`SCALE=false` or an absent flag hides POS controls, configuration JSON, settings navigation/cards, role permissions and developer controls. Scale assets are loaded dynamically only when an authorized popup exists. Feature middleware blocks all scale endpoints and guide downloads. Disabled role permissions are preserved but cannot be newly assigned. Scale audit entries are hidden in the audit report while the module is off.

## Hardware verification boundary

No physical CITYPOS CP-LWS201-BLA was available during development. Tests use simulated serial streams and an isolated SQLite browser fixture. The presence of RS232, Ethernet or USB-host ports does not establish live streaming capability or its protocol. The client's supplier must confirm the actual device output, wiring and serial parameters. Devices using different formats or request/response protocols need a matching protocol adapter before live readings can work. Ethernet streaming, scale product uploads and scale calibration are not implemented by this module.

## Validation

- Focused PHP suite: scale, barcode regression and product-unit tests.
- JavaScript: net-weight parsing, framing/overflow, connection cleanup, late chooser cancellation, port reuse, existing scanner and selling-price selection tests.
- Browser: F8, simulated live kg/g pricing, unstable and stale blocking, automatic reconnect, measured cart quantity, mobile action visibility, disabled assets/settings/permissions/routes, and PDF download.
- Production Vite build, PHP syntax and Blade compilation.
- Full-suite regression results and comparison against unchanged HEAD are recorded in `docs/qa/scale-validation.md`.

Run focused checks with:

```sh
php -d memory_limit=512M vendor/bin/phpunit --filter='ScaleIntegrationTest|BarcodeSystemTest|ProductUnitsTest'
node --test tests/scale-reader.test.mjs tests/pos-scanner.test.mjs tests/pos-price-options.test.mjs
npm run build
```

For browser fixtures, `tests/Support/scale-browser-bootstrap.php` refuses to seed any database except a disposable SQLite file named `scale-browser.sqlite`. It does not seed the shop database.
