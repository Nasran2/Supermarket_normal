# Partners management

The Partners module uses the existing Laravel/Blade layout, permissions, settings, exact decimal `Money` helpers and audit records.

## Setup and first calculation

1. Deploy the code and run `php artisan migrate --force`. The migrations add partner records, capital and profit ledgers, percentage history and dated adjustments without replacing supermarket transactions.
2. Set `PARTNER=true` in the server `.env`. Only the literal lowercase `true` enables the module; missing, false and invalid values disable it. Clear or rebuild the configuration cache after environment changes.
3. Administrators receive the partner permissions. Grant other roles only the necessary `partners.*` permissions.
4. Add partner profiles. Use **Capital history** to record investments. Investment amounts do not determine profit percentages.
5. Turn on **Settings → Partners → Enable Profit Sharing**. The default remains OFF.
6. Open **Profit sharing → Percentages**, enter the percentages (for example, 10%), choose **Calculate automatically from**, and select **Start automatic sharing**. The initial date may include earlier transactions. Existing manual allocation periods are excluded automatically.
7. Use **Overview** to see automatically calculated shares with Today, Yesterday, This week, Last 7 days, This month, Last month, This year, All time or Custom dates. Date boundaries are inclusive. Select a partner to narrow the earnings table.
8. Use **Record payments → Profit payment** after actually paying a partner. Choose **Return investment** for money taken from their capital instead.

Adding a positive percentage through a new or previously unconfigured partner profile starts that partner’s automatic calculation today. Use the Percentages screen for a chosen earlier initial start date. Deploying the new migration alone does not start automatic entitlements or rewrite saved agreements.

## Automatic profit rules

The user confirmed **net profit after product costs, returns and expenses** as the source. A 10% partner receives **Rs. 69.60** from Rs. 696 net profit, and the business retains **Rs. 626.40**. This is a percentage of net profit, not revenue or invested capital.

- Total partner percentages may be anywhere from 0% to 100%. The rest stays with the business. Values above 100%, including a combined future rate above 100%, are rejected atomically.
- The first configuration uses the selected calculation date. Later percentage changes start tomorrow. Earlier effective rates are retained. Further edits to tomorrow’s pending rate are audited.
- Deactivating a configured partner stops automatic earnings from tomorrow. Their historical earnings remain. Reactivation uses the same prospective rule.
- Net profit uses `ProfitLossService`, including its return reversals, business expenses and enabled repair accounting. It uses the business-wide source, independent of the viewer’s cashier visibility or report display masks. `partners.profit.view` therefore grants access to aggregate business net profit and partner balances, without granting invoice access. Ordinary profit reports retain their existing visibility rules.
- Credit sales count on the sale date, matching the profit report; this is not a cash-collected calculation.
- Losses reduce earnings. Negative balances carry forward rather than being silently reset to zero.
- Calculations are live reads; viewing, filtering or refreshing does not create allocation rows. New sales, returns, source corrections and expenses affect the corresponding dates. This is not a period-closing or frozen general ledger.
- The engine divides calculation periods at dated rate changes and existing manual period boundaries. Exact decimal entitlements are accumulated and rounded using largest fractional remainders, including the business remainder. Partner ID breaks cent ties; the business follows partners. Filtered earnings are the difference between cumulative amounts at the end and before the start, so adjacent filters reconcile. A period’s rounded share can differ by a cent from independently rounding that period’s net profit.

## Adjustments, balances and payments

**Adjustments** records a positive or negative amount, actual date, required reason and recorder. Positive adds earnings; negative subtracts. Each adjustment is audited and immutable. An adjustment can leave a negative balance, which carries forward. It does not change the original net-profit calculation, capital or recorded payments.

Closing unpaid profit is:

`opening unpaid profit + automatic earnings + previous manual shares + signed adjustments − profit payments`

The overview shows earnings and payments within the selected dates, plus opening and closing balances. Earlier unpaid amounts are included in closing balances. The business remainder card covers automatic sharing dates only and all partners; a partner filter narrows the partner share card and table. Percentage history is installation-wide, not limited by the overview date filter.

The **Record payments** tab supports two separate sources:

- **Profit payment** reduces unpaid profit using automatic earnings, previous manual allocations and adjustments.
- **Return investment** creates a capital withdrawal and reduces remaining investment only.

Payments and capital entries require positive plain decimal amounts, at most two decimals and no more than 999,999,999,999.99. Adjustments allow signed amounts with the same magnitude limit and cannot be zero. Future transaction dates are rejected. Payouts are checked against their dated balance, today’s available balance and subsequent recorded payout dates. Capital withdrawals check the entire chronological capital ledger. Inactive partners must be reactivated before new financial entries.

MySQL partner locks serialize balance checks and inserts. Profit writes and profile rate changes also lock the persistent profit switch row, coordinating with settings changes. Entries and audits commit together. Submission tokens make identical payment/adjustment retries idempotent and reject reuse for different data. SQLite tests cover accounting behavior, not concurrent MySQL execution.

These records do not transfer money, post operating expenses or create cashier register movements. Actual cash/bank reconciliation remains in the appropriate existing workflow.

## Existing data and migration

Existing investments, withdrawals, profit batches, allocations and payouts are retained. Old manual batch periods remain authoritative and are skipped in automatic earnings to avoid double counting. Previous manual shares keep their recorded dates and percentage snapshots. The old manual allocation endpoint supports legacy records until automatic setup starts; afterward it rejects new allocations and directs corrections to Adjustments.

`partner_profit_rates` stores effective dates and percentage history. `partner_profit_adjustments` stores signed corrections. No editable balance field is stored on partners. Existing profit payout rows remain in `partner_profit_transactions`; capital stays in `partner_capital_transactions`.

The original migration uses a short MySQL batch/partner unique index name and repairs missing transaction indexes when retried after a partial MySQL DDL failure. The automatic-profit migration adds two tables without seeding or changing financial agreements. Migration rollbacks drop their tables; disable features with switches instead.

Demo reset includes the new tables. Older demo baselines may require deliberate recreation by the installation owner; automatic reset pauses on a schema mismatch.

## Access and switches

`partners.profit.allocate` permits profit adjustments. Changing percentages additionally requires `partners.view` and `partners.edit`. Payments use `partners.profit.pay` or `partners.capital.record` and the matching view permission. Read-only users can inspect authorized history without submitting transactions. Existing developer access controls remain enforced.

| PARTNER | Enable Profit Sharing | Behavior |
| --- | --- | --- |
| true | OFF | Profiles and capital remain available. Profit pages, controls, permissions, records in combined payment history and writes are hidden or blocked. |
| true | ON | Authorized partner, capital and profit features are available. |
| false / missing / invalid | Either | Partner routes return 404 and partner navigation/settings/audit records are hidden. |

Turning a switch off preserves all data and configured effective rates; it hides access rather than pausing the earning agreement. Turning it back on recalculates from those retained dates. Profile status changes still schedule the appropriate future zero rate.

## Verification

Run:

```sh
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/PartnersModuleTest.php tests/Feature/PartnerAutomaticProfitTest.php --no-progress
node --test tests/partner-profit-preview.test.mjs
npm run build
```

Coverage includes strict environment flags, switch combinations, role restrictions, capital separation, manual record preservation, partial percentages, future percentage changes, net profit with returns/expenses/losses, inclusive quick/custom filters, cumulative rounding, duplicate payments/adjustments and dated overdraft prevention. Browser verification uses a disposable SQLite database.

Latest verification: **144 PHP tests, 2,192 assertions** passed across partner, automatic profit, developer access, audit, account report and return suites. All four JavaScript decimal-preview checks and the production asset build passed. Browser checks confirmed 10% of 696 = 69.60, a -9.60 adjustment plus a 20.00 payout left 40.00, quick/custom date filtering worked, and the 390px mobile layout had no page overflow or console errors. The additive automatic-profit migration was applied successfully to the local MySQL database; a repeat reported nothing to migrate. Existing financial agreements were not seeded or changed by that migration.
