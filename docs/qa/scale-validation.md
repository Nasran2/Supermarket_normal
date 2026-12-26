# Live scale validation

## Result

Live weighing development is complete. The physical CITYPOS CP-LWS201-BLA was not available; the user confirmed that the client will perform device testing. No physical compatibility claim is made. The client guide explains the cable, browser, supplier settings, supported output and known-weight checks.

- Focused PHP checks: 42 tests, 444 assertions, all passed (8 scale integration tests plus existing barcode and product-unit regression coverage).
- JavaScript checks: 18 tests passed, including serial parsing/framing, resource cleanup, cancellation of a pending port chooser, port reuse, and existing scanner/price selection regressions.
- Browser checks: F8 popup; simulated live kg/g weight and price updates; product/default discount; unstable/stale blocking; previously selected port reuse; measured cart quantity; mobile total/Add visibility; feature-disabled POS/settings/roles/routes/assets; authorized PDF download.
- Production Vite build, new PHP syntax checks, Prettier checks, Blade compilation and git whitespace checks passed.
- Client PDF: six A4 pages, all rendered and visually inspected. Device photo is user-provided; the application screenshots use simulated serial readings.
- Local environment: SCALE=true enabled and both scale migrations applied. Barcode input and manual weight entry are not part of this live weighing popup.

## Full-suite regression comparison

Tests used disposable SQLite databases. An isolated worktree of unchanged HEAD d32e7a5 was run with its original test suite and dependencies, then removed. Its failure names were compared with the final changed project.

- Baseline: Tests: 825, Assertions: 35215, Failures: 37.
- Final project: Tests: 833, Assertions: 35288, Failures: 37.
- New failures: 0. Resolved unrelated failures: 0. The 37 failure names match exactly.

The full suite needs a 512 MB PHP memory allowance; the default 128 MB run exhausted memory while rendering an existing PDF test. Existing failures concern fees/payment rules, some permissions/visibility assertions, documentation language and unit presentation. They are outside the scale implementation.

<details><summary>Existing failing tests in both runs</summary>

- `Tests\Feature\DocumentationLanguagesTest::test_other_application_screens_stay_english`
- `Tests\Feature\DueCheckoutTest::test_partial_card_allocation_charges_only_the_paid_share_and_leaves_rest_due`
- `Tests\Feature\PosWorkflowTest::test_customer_card_fee_increases_receipt_and_never_creates_expense`
- `Tests\Feature\PosWorkflowTest::test_business_card_fee_creates_expense_and_reduces_profit_once`
- `Tests\Feature\PosWorkflowTest::test_qr_above_threshold_charges_ten_percent`
- `Tests\Feature\PosWorkflowTest::test_rules_support_fixed_fees_and_priority`
- `Tests\Feature\PosWorkflowTest::test_sale_void_restores_stock_reverses_fee_and_keeps_audit`
- `Tests\Feature\PosWorkflowTest::test_closed_register_prevents_sale_void`
- `Tests\Feature\PosWorkflowTest::test_sale_rolls_back_all_writes_if_expense_creation_fails`
- `Tests\Feature\PosWorkflowTest::test_overlapping_rules_at_same_priority_are_rejected`
- `Tests\Feature\PosWorkflowTest::test_discount_is_calculated_before_payment_charge`
- `Tests\Feature\PosWorkflowTest::test_all_admin_screens_reports_and_exports_render_with_real_transactions`
- `Tests\Feature\PosWorkflowTest::test_fee_percent_and_maximum_ranges_are_validated`
- `Tests\Feature\PosWorkflowTest::test_zero_percent_tiers_are_supported_but_fixed_zero_is_rejected`
- `Tests\Feature\PosWorkflowTest::test_money_values_and_percentage_rules_enforce_their_numeric_limits`
- `Tests\Feature\PosWorkflowTest::test_payment_snapshots_survive_configuration_changes`
- `Tests\Feature\PosWorkflowTest::test_payment_rules_can_inherit_the_method_bearer_or_override_it`
- `Tests\Feature\RegisterCheckoutTest::test_repeated_card_entries_keep_independent_amounts_fees_and_references`
- `Tests\Feature\RegisterCheckoutTest::test_repeated_fixed_business_fees_create_an_expense_for_each_entry`
- `Tests\Feature\RegisterCheckoutTest::test_closing_summary_lists_all_sales_methods_fees_and_cash_difference`
- `Tests\Feature\RolePermissionsTest::test_web_setup_cannot_change_roles_or_provision_accounts`
- `Tests\Feature\SaleAftercareTest::test_multi_product_full_return_reconciles_invoice_discount_and_retains_processing_fees`
- `Tests\Feature\SaleLineTest::test_processing_fee_threshold_uses_the_amount_after_line_discount`
- `Tests\Feature\SaleRevisionTest::test_repeated_card_entries_rebuild_business_fees_and_remove_original_cash_total`
- `Tests\Feature\SaleRevisionTest::test_returns_later_collections_closed_register_and_other_cashier_block_editing`
- `Tests\Feature\SalesVisibilityTest::test_role_scope_can_be_saved_by_admin_and_cannot_be_forged_or_widened_by_limited_staff`
- `Tests\Feature\SplitPaymentTest::test_cash_and_card_save_separate_payments_change_and_one_register_transaction`
- `Tests\Feature\SplitPaymentTest::test_three_methods_charge_only_their_shares_using_full_bill_thresholds`
- `Tests\Feature\SplitPaymentTest::test_business_borne_fees_create_two_expenses_and_void_reverses_every_payment`
- `Tests\Feature\SplitPaymentTest::test_mixed_fee_bearers_preserve_profit_and_receipt_totals`
- `Tests\Feature\SplitPaymentTest::test_incorrect_tender_cannot_be_hidden_by_other_methods_overpayment`
- `Tests\Feature\SplitPaymentTest::test_retry_does_not_duplicate_split_payments_or_stock_movements`
- `Tests\Feature\SplitPaymentTest::test_failure_on_second_processing_expense_rolls_back_the_whole_sale`
- `Tests\Feature\SplitPaymentTest::test_references_are_editable_per_payment_without_changing_its_financial_amount`
- `Tests\Feature\StockBatchTest::test_sidebar_has_all_report_sublinks_and_existing_crud_links_and_enforces_permissions`
- `Tests\Feature\StockPriceLayersTest::test_cashier_never_receives_cost_metadata_and_cannot_reprice`
- `Tests\Feature\UnitModuleTest::test_purchase_and_stock_adjustment_require_no_browser_unit_and_keep_primary_basis`

</details>
