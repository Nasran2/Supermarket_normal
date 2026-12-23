# Agent commissions and English / Arabic bills

## Independent flags

`.env.example` documents these independent flags, both false by default:

```dotenv
AGENT_MANAGEMENT_ENABLED=false
ARABIC_ENGLISH_BILLING_ENABLED=false
```

Only the literal lowercase `true` enables each feature. False, missing, uppercase, numeric and invalid values disable it. The working `.env` is not modified by this implementation.

| Agent flag | Bill-language flag | Enabled behavior |
| --- | --- | --- |
| true | false | Agent profiles, searchable POS selection, commissions, statements and payments; original printing. |
| false | true | English / Arabic bill selection; agent UI and endpoints unavailable. |
| true | true | Both features. |
| false | false | Original sales and printing; existing agent records retained. |

Agent endpoints return 404 when disabled, including direct requests from guests. Hidden controls are also enforced by backend authorization. Disabling agents preserves associations, agreements, commission entries and payments. Existing sale corrections still reconcile previously allocated commissions transactionally, so balances remain correct when agents are re-enabled; disabled agents cannot be newly selected or allocated at checkout.

## Install and deploy

```sh
composer install
php artisan migrate --force
php artisan config:clear
npm run build
```

For deployments using cached configuration, rebuild the configuration cache after setting the flags. Deploy the built assets and `public/fonts/billing` with the application.

Migrations:

- `2026_12_23_000001_create_agent_management.php`: agent profiles, permission catalog and nullable legacy `sales.agent_id`.
- `2026_12_23_000002_create_agent_payments.php`: actual payments, user attribution and unique submission tokens.
- `2026_12_23_000003_add_agent_sale_commissions.php`: Bill/Profit basis, multiple agents per sale, commission snapshots and immutable dated commission entries.

All three migrations have been applied to the working database. The third migration keeps earlier single-agent referral links but does **not** invent or retrospectively allocate commission to those bills. Earlier referral-only rows are identified in the statement; account balances use recorded commission and payment entries. The legacy `sales.agent_id` remains as the primary referral for compatibility; the new relation contains every selected agent.

## Confirmed commission rules

The user confirmed these rules before the calculation implementation:

- Each agent has a percentage or fixed monetary agreement. Percentage basis defaults to **Bill**, with **Profit** available when adding or editing an agent.
- **Bill**: final sale amount after item and bill discounts, including VAT, excluding customer payment-processing fees.
- **Profit**: revenue excluding VAT, minus the product cost recorded on the sale and business-paid processing fees recorded at checkout; general operating expenses are excluded. Loss-making bills have zero eligible profit.
- Each selected agent receives their **own full configured commission**. The selected agents do not split one commission pool, and their percentages are not required to total 100%.
- Fixed commission applies **once per bill per selected agent**, regardless of item count or the saved percentage-basis preference.
- Cancellation/full return reverses all commission. Partial returns reduce the original percentage commission in proportion to the discounted bill value returned, for both percentage bases. Fixed commission remains until all items are returned. Cumulative calculation avoids penny drift over repeated partial returns. Cancelling a return restores the corresponding commission through another dated entry.
- Payments already recorded remain unchanged after reversals. Negative balances represent an advance/credit against recorded earnings.
- Later agreement edits affect new bills. Earlier bills retain their type, basis and rate/amount. Authorized bill edits recalculate the amount using that saved agreement and create a correction entry; they do not change the assigned agents.

Example with VAT included: a bill of 236.00 has revenue excluding tax of 200.00 and recorded product cost of 80.00. A Bill agreement at 10% earns 23.60; a Profit agreement at 20% earns 24.00; a fixed agreement of 7.50 earns 7.50. Selecting all three agents records all three amounts. If business-paid processing fees are 23.60, eligible profit is 96.40 and the Profit commission is 19.28. Customer-paid fees do not increase either commission base.

All calculations use the existing decimal helpers and Brick Math, with money rounded to cents. Quotes include private agreement snapshots, so changes between quote and completion require a refreshed quote. Private snapshots and costs are not exposed in cashier quote responses. Sale/agent uniqueness and a unique event key per commission prevent duplicate initial allocations and repeated adjustments. Checkout, stock, payment, commission and audit writes share the same transaction.

Invoice and verified no-receipt returns linked to a bill adjust its commissions. Unlinked no-receipt items have no original bill or referral and therefore do not invent an agent adjustment. Replacement sales do not inherit agents automatically; their associated original bill is reversed according to its returned value.

## POS and agent workspace

POS provides a search by active agent name or phone, multiple checkboxes and removable selection chips. The saved cart retains all selected agents. An agent that becomes unavailable remains visibly marked on a restored draft and must be removed before checkout. The backend independently validates the active agents, duplicates, permissions and a maximum of 50 selections. Earlier browser drafts using one agent remain readable.

Agent profiles show contact details, notes, their future agreement and the financial statement. Authorized staff see earned commission, recorded payments and balance; referred bills list the saved agreement and earned amount. Transaction history combines dated commissions, return/revision corrections and payments. All time, Today, Last 7 days, This month and custom inclusive dates are supported. A custom-period balance includes the opening balance; earlier or later movements do not distort it. Bill commissions shown for a historical end date are summed only through that date.

The existing role system controls access:

- `agents.view`, `agents.create`, `agents.edit`, `agents.deactivate`: profile management.
- `agents.assign`: select agents on new sales.
- `agents.commission.view`: financial statements and payment history, independent of profile access.
- `agents.commission.pay`: record actual payments; also requires `agents.commission.view`.

Existing non-administrator roles do not automatically receive new grants. Viewing the financial account requires the commission permission; bill references/links additionally require sales view permission and access to the sale owner under the existing visibility rules. Unauthorized bill references are replaced with a restricted-reference label.

Agent → Payments records money already paid, with date, optional reference/notes, user attribution and audit. Positive plain amounts with at most two decimal places are accepted; invalid/future dates are rejected. Repeating a submission token returns the original payment, while a different payload or recording user with that token is rejected. Inactive agents can receive final payments. Payment records do not independently create another operating expense or cash-register movement; reconcile the actual disbursement using its reference.

The directory, profile, add/edit forms and payments share the active business palette and responsive layouts. Multiline addresses are preserved. Directory, bill-commission and transaction rows become readable cards on phones.

## Bill printing

With `ARABIC_ENGLISH_BILLING_ENABLED=true`, printing opens one modal with **English Bill** and **Arabic Bill**. Selecting either prints only that version once. Cancel, close or Escape prints nothing. Auto-print also waits for the choice, and cancellation after checkout leaves the completed sale intact.

Supported workflows include POS post-checkout and receipt-preview printing, sale reprints, standalone/public SMS receipts, and tax-invoice previews and PDFs. `language=en` or `language=ar` preserves the selected preview/PDF language. Invalid languages are rejected and Arabic requests are blocked when disabled. With the flag off, existing English printing behavior is retained.

Both versions use identical sale/snapshot data and monetary helpers. Labels and payment-type labels are translated. Stored business/customer/product names and custom messages remain the original text. Numbers and identifiers are isolated left-to-right inside Arabic layout. Local DejaVu Sans fonts provide browser shaping; original receipt width and page sizing are retained. Arabic A4 PDFs use mPDF OpenType shaping; English PDFs retain Dompdf. Tax snapshots remain unchanged. Font attribution is bundled with the fonts.

## Verification

The tests cover all four flag combinations and strict environment parsing, permissions and feature restrictions, multiple agent assignment, correct Bill/Profit/fixed calculations, discounts, inclusive/exclusive VAT, business/customer fees, rounding, losses, quote changes, duplicate checkouts, history preservation, partial/full returns, cancelled returns, linked no-receipt returns, fractional quantities, bill revisions, negative balances, custom-period opening balances and legacy migration preservation. Existing billing tests check single-language receipt/PDF output and cancellation.

```sh
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/AgentCommissionsTest.php tests/Feature/AgentBillingFeaturesTest.php tests/Feature/AgentPaymentsTest.php tests/Feature/CustomerTaxInvoiceTest.php --no-progress
npm run build
```

A broader 253-test run included returns, checkout, demo resets, partners, developer access and audits. Its four card-fee failures match the same names and failure details in the previously verified unchanged-project baseline logs; they are unrelated to these commission additions. Browser checks use a disposable SQLite database rather than changing live supermarket bills or sending physical receipts.

Latest verification: **48 focused agent/payment/billing tests, 355 assertions passed**. The passing broader regression selection covered **241 tests, 2,926 assertions** before two additional focused validation/rollback tests were added. The 14 existing POS draft/stock-price JavaScript checks passed. Formatting, Blade compilation, production build and whitespace checks passed.

Browser verification completed a bill with three agents after searching by phone and restoring the saved cart. The bill generated 23.60 (Bill 10%), 24.00 (Profit 20%) and 7.50 (fixed); recording a 10.00 payment changed the Profit agent’s displayed balance to 14.00 and appeared beside the bill commission in history. Twenty page/viewport combinations across 390, 768, 1024 and 1440px had no page overflow; final pages reported no browser console errors or warnings. QA sales and payments were confined to a disposable SQLite database.
