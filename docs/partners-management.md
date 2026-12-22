# Partners management

The Partners module follows the existing Laravel/Blade layouts, `permission:` middleware, role catalog, `settings` storage, decimal `Money` helpers and `Audit` records.

## Setup

1. Back up the database, deploy the code and run `php artisan migrate --force`. The migration creates partners, capital transactions, profit batches and profit transactions, and installs the permissions. Existing supermarket tables and transactions are retained.
2. Set this in the server `.env`:

   ```dotenv
   PARTNER=true
   ```

   Only the literal `true` enables this flag. `false`, a missing value and other values disable the module. Apply environment changes with `php artisan config:clear` (or rebuild the configuration with `php artisan config:cache` for deployments that use it). Restart long-running application workers if applicable.
3. Administrators have the new permissions automatically. Grant other roles the required `partners.*` permissions in Roles & permissions. Existing non-administrator roles receive no new permissions during migration. New Manager roles follow the existing seeder convention.
4. Open Partners to add names, phone, email, address and notes. Record capital investments and withdrawals under Capital history.
5. Under Settings → Partners, turn on **Enable Profit Sharing** if required. It defaults to OFF. Set each active partner's custom profit percentage; active percentages must total exactly 100%.
6. Under Partners → Profit sharing, enter the distributable profit manually and select the period start, period end and allocation date. Enter payouts separately when partners are paid.

The application's developer controls also support disabling Partners, partner profit sharing and partner settings, or individual permissions.

## Agreed profit rules

- Split using **custom percentages** saved on each partner, not an equal or capital-ratio split.
- Source: a **manually entered distributable profit amount**. No amount is pulled from or posted into the existing profit-and-loss calculation.
- Period: the operator chooses the inclusive start and end dates for every allocation; there is no automatic monthly schedule.
- The allocation date must be on or after the period end. Dates cannot be in the future.
- Only active partners participate. Their percentages must total 100%. Zero-percentage partners are retained in the allocation snapshot.
- Each batch saves its amount, manual source, dates, notes, recorder and individual percentage/amount snapshots. Later percentage changes leave older batches unchanged.
- Amounts are rounded down to cents, then leftover cents go to the largest fractional remainders, with partner ID resolving ties. The allocated shares always equal the entered total.
- Overlapping allocation periods are rejected to avoid distributing the same period twice. A repeated submission with the same token and values returns the existing record.

## Financial records and access

Capital investment and capital withdrawal entries live in `partner_capital_transactions`. Profit allocations and payouts live in `partner_profit_transactions`, with allocations linked to `partner_profit_batches`. Capital and profit balances are calculated from their respective entries; no editable balance fields are stored on partners.

Amounts must be positive, plain decimal numbers with at most two decimal places and no more than 999,999,999,999.99. A rounded allocation share may be zero. Withdrawals and payouts must leave the entire chronological ledger nonnegative, including backdated entries. Partner row locks serialize balance checks and inserts on the production MySQL database. Profit writes also lock the persistent profit switch row, coordinating with Settings updates. Writes and their audit records commit together. Submission tokens prevent duplicate form retries.

Financial entries are retained without edit/delete routes. Partner details can be edited, and deactivation preserves every entry. Reactivate a partner before adding further transactions. Deactivation can require adjusting the remaining active percentages before the next allocation.

Capital history and profit history support partner, date and transaction-type filters, pagination and filtered totals. Filtered net movement is a period movement, not an opening or closing balance. Partner details show lifetime capital and authorized profit balances.

These records track partner equity and profit distributions. They do not create sales, purchases, operating expenses or cashier register movements. Record actual bank/cash movement in the appropriate existing workflow if required; this module does not reconcile a bank account or cash drawer.

## Feature switches

| PARTNER | Enable Profit Sharing | Behavior |
| --- | --- | --- |
| true | OFF | Partners and capital available. Profit pages, links, percentage controls, permissions and writes hidden/blocked. |
| true | ON | Partners, capital and authorized profit features available. |
| false / missing / invalid | Either | All partner pages and writes return 404; partner navigation, Settings controls and related audit report records are hidden. |

Turning either switch off never deletes records. Turning it back on restores access subject to role and developer permissions. Disabling profit sharing preserves custom percentages and all allocations/payouts.

The migration's `down()` is an explicit destructive schema rollback; use the feature flag to disable this module instead of rolling the migration back.

Demo installations include the new tables in the existing demo reset allowlist. As with other schema additions, an older demo baseline may require deliberate recreation by the installation owner; automatic resets pause safely when its table list does not match.

## Verification

Run `php artisan test --compact tests/Feature/PartnersModuleTest.php` for flag values, access restrictions, partner maintenance, balances, filters, invalid amounts/dates, duplicate submissions, snapshots, exact allocation rounding, payout separation and preservation across switch changes. The test suite uses an isolated SQLite database. Production concurrency relies on MySQL row locks; SQLite tests verify the accounting behavior and transaction boundaries, not concurrent MySQL execution.


### Implementation verification results

- Partners feature tests: **25 passed, 237 assertions**, covering all four feature-switch combinations and strict environment values, backend restrictions, permissions, balances and retained records.
- Related audit, account reports, demo, developer access and register feature tests: **72 passed, 1,757 assertions**.
- Full regression run: **713 tests, 37 failures**. A separate checkout of the unchanged project produced **693 tests, the same 37 failures**; there were no newly failing test names. The latest expanded Partners tests and related integration checks were rerun after the final access changes.
- Browser checks on disposable SQLite data: investment recorded; a 100.01 manual profit allocation at 60%/40% produced 60.01/40.00; a 10.01 payout left 50.00 unpaid profit and did not change the 1,000.50 capital balance. Turning profit sharing off hid profit details and retained all rows. A separate server with PARTNER=false hid all partner links and returned 404 for a direct capital URL. The mobile partner page fit without horizontal overflow.
- PHP syntax checks passed for all 28 changed/new PHP files; Blade views compiled; the new PHP files passed Pint; `git diff --check` passed.

The main application's `.env` and working database were left unchanged. Run the setup commands above to activate the module on that installation. The full regression suite needs more than the local PHP default of 128 MB for its PDF tests; the comparison used `php -d memory_limit=1G vendor/bin/phpunit`.
