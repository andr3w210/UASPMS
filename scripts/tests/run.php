<?php

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'spams' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'common.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'spams' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'security.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'spams' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'inventory_reports.php';
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'dynamic_sql_fingerprint.php';
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'spams' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'navigation.php';

$passed = 0;
$failed = 0;

$assertNear = static function (float $actual, float $expected, float $tolerance = 0.01): void {
    if (abs($actual - $expected) > $tolerance) {
        throw new RuntimeException('Expected ' . $expected . ', got ' . $actual);
    }
};

$tests = [
    'only approved disposal requests may be posted and active requests lock their assets' => static function (): void {
        foreach (['draft', 'pending_approval', 'rejected', 'cancelled', 'posted', 'legacy'] as $status) {
            if (disposal_request_status_allows_posting($status)) {
                throw new RuntimeException('Non-approved request status allowed disposal posting: ' . $status);
            }
        }
        if (!disposal_request_status_allows_posting('approved')) {
            throw new RuntimeException('Approved requests must be eligible for disposal posting.');
        }
        foreach (['pending_approval', 'approved'] as $status) {
            if (!disposal_request_status_locks_asset($status)) {
                throw new RuntimeException('Active request status must lock its asset: ' . $status);
            }
        }
        foreach (['draft', 'rejected', 'cancelled', 'posted'] as $status) {
            if (disposal_request_status_locks_asset($status)) {
                throw new RuntimeException('Inactive request status must release its asset: ' . $status);
            }
        }
    },
    'request form type follows COA property type and excludes unsupported types' => static function (): void {
        if (!function_exists('disposal_request_form_type_for_item_type')) {
            throw new RuntimeException('Disposal request form-type mapping is not available.');
        }
        if (disposal_request_form_type_for_item_type('equipment') !== 'iirup'
            || disposal_request_form_type_for_item_type('semi_expendable') !== 'iirusp'
            || disposal_request_form_type_for_item_type('supply') !== null) {
            throw new RuntimeException('Returned asset was routed to the wrong unserviceable-property form.');
        }
    },
    'disposal posting requires an approved request with the matching COA form type' => static function (): void {
        if (!function_exists('disposal_request_allows_return')) {
            throw new RuntimeException('Disposal approval-to-item validation is not available.');
        }
        if (!disposal_request_allows_return('approved', 'iirup', 'equipment')
            || !disposal_request_allows_return('approved', 'iirusp', 'semi_expendable')
            || !disposal_request_allows_return('approved', 'wmr', 'equipment')
            || !disposal_request_allows_return('approved', 'wmr', 'semi_expendable')
            || disposal_request_allows_return('pending_approval', 'iirup', 'equipment')
            || disposal_request_allows_return('rejected', 'iirup', 'equipment')
            || disposal_request_allows_return('approved', 'iirusp', 'equipment')
            || disposal_request_allows_return('approved', 'iirup', 'semi_expendable')
            || disposal_request_allows_return('approved', 'wmr', 'supply')) {
            throw new RuntimeException('Disposal posting accepted a missing, inactive, or mismatched form approval.');
        }
    },
    'return pool dispositions cannot pre-mark property for disposal' => static function (): void {
        if (!function_exists('return_pool_disposition_options')) {
            throw new RuntimeException('Neutral Return Pool disposition options are not available.');
        }
        $options = return_pool_disposition_options();
        if (array_key_exists('for_disposal', $options)
            || return_pool_normalize_disposition('for_disposal') !== 'pending_inspection'
            || return_pool_normalize_disposition('ready_for_reissue') !== 'ready_for_reissue') {
            throw new RuntimeException('Return Pool still lets a return itself determine disposal.');
        }
    },
    'Supply office resolver is shared by Return Pool and disposal requests' => static function (): void {
        if (!function_exists('return_resolve_spmu_office_id')) {
            throw new RuntimeException('Supply office resolver is not loaded from a shared helper.');
        }
    },
    'depreciation uses 5% residual and starts next month' => static function () use ($assertNear): void {
        $result = calculate_accumulated_depreciation(100000, '2024-01-15', 5, '2025-12-31');

        $assertNear($result['salvage_value'], 5000);
        $assertNear($result['monthly_depreciation'], 1583.33333333);
        $assertNear($result['accumulated_depreciation'], 36416.67);
        $assertNear($result['carrying_amount'], 63583.33);
        if ($result['depreciated_months'] !== 23) {
            throw new RuntimeException('Expected 23 depreciated months.');
        }
    },
    'depreciation is capped at the residual value' => static function () use ($assertNear): void {
        $result = calculate_accumulated_depreciation(100000, '2024-01-15', 5, '2040-12-31');

        $assertNear($result['accumulated_depreciation'], 95000);
        $assertNear($result['carrying_amount'], 5000);
    },
    'disposal gain or loss uses carrying value at disposal date' => static function () use ($assertNear): void {
        $result = calculate_disposal_gain_loss(100000, '2024-01-15', 5, '2025-12-31', 50000);

        $assertNear($result['carrying_amount'], 63583.33);
        $assertNear($result['proceeds'], 50000.00);
        $assertNear($result['gain_loss'], -13583.33);
    },
    'disposal gain or loss is not computed without required PPE inputs' => static function (): void {
        $noLife = disposal_gain_loss_not_computed_reason('equipment', null, '2024-01-15', true);
        $noDate = disposal_gain_loss_not_computed_reason('equipment', 5, null, true);
        $semi = disposal_gain_loss_not_computed_reason('semi_expendable', null, '2024-01-15', true);
        if ($noLife === null || !str_contains($noLife, 'No useful life')
            || $noDate === null || !str_contains($noDate, 'Acquisition date')
            || $semi === null || !str_contains($semi, 'Semi-expendable')) {
            throw new RuntimeException('Expected an explicit non-computation reason for unresolved PPE and semi-expendable items.');
        }
        if (disposal_gain_loss_not_computed_reason('equipment', 5, '2024-01-15', true) !== null) {
            throw new RuntimeException('Expected computation to be eligible when required PPE inputs exist and proceeds are recorded.');
        }
    },
    'nullable decimal preserves entered zero and nulls only absent values' => static function (): void {
        if (nullable_decimal_value('0.00') !== 0.0 || nullable_decimal_value('') !== null || nullable_decimal_value(null) !== null) {
            throw new RuntimeException('Expected zero to remain numeric and only absent values to become null.');
        }
    },
    'missing useful life computes no depreciation' => static function (): void {
        $result = calculate_accumulated_depreciation(100000, '2024-01-15', null, '2025-12-31');

        if ($result['accumulated_depreciation'] !== 0.0 || $result['monthly_depreciation'] !== 0.0) {
            throw new RuntimeException('Expected no depreciation without a useful life.');
        }
    },
    'useful life resolution prefers classification then account default' => static function (): void {
        if (resolve_effective_useful_life_years(5, 10) !== 5
            || resolve_effective_useful_life_years(null, 10) !== 10
            || resolve_effective_useful_life_years(null, null) !== null) {
            throw new RuntimeException('Useful-life resolution order changed.');
        }
    },
    'other structures default stays within current COA useful-life range' => static function (): void {
        if (account_code_default_useful_life_years('1.06.04.990.00', 'fixed_asset') !== 30) {
            throw new RuntimeException('Other Structures must default to 30 years, the lower bound of the current 30–50 year range.');
        }
    },
    'other transportation default fits every current COA transport subtype range' => static function (): void {
        if (account_code_default_useful_life_years('1.06.06.990.00', 'asset') !== 10) {
            throw new RuntimeException('Other Transportation Equipment must default to 10 years, a value within each current COA transport subtype range.');
        }
    },
    'land improvement life is left asset-specific under current COA guidance' => static function (): void {
        foreach (['1.06.02.010.00', '1.06.02.020.00', '1.06.02.990.00'] as $accountCode) {
            if (account_code_default_useful_life_years($accountCode, 'fixed_asset') !== null) {
                throw new RuntimeException('Land improvement accounts must not invent a fixed useful-life fallback.');
            }
        }
    },
    'ICT equipment account default remains at five years under the COA schedule' => static function (): void {
        if (account_code_default_useful_life_years('1.06.05.030.00', 'asset') !== 5) {
            throw new RuntimeException('Information and Communication Technology Equipment must default to five years.');
        }
    },
    'semi-expendable account codes do not invent a useful-life estimate' => static function (): void {
        if (account_code_default_useful_life_years('5.02.03.210.03', 'semi_expendable') !== null) {
            throw new RuntimeException('Semi-expendable items without a classification estimate must require an item-level life.');
        }
    },
    'item useful-life estimate accepts only positive whole years' => static function (): void {
        if (parse_useful_life_years_input('5') !== 5
            || parse_useful_life_years_input('') !== null
            || parse_useful_life_years_input('0') !== null
            || parse_useful_life_years_input('2.5') !== null
            || parse_useful_life_years_input('256') !== null) {
            throw new RuntimeException('Useful-life estimates must be whole years from 1 through 255.');
        }
        if (resolve_item_useful_life_years(null, '5') !== 5
            || resolve_item_useful_life_years(null, '') !== null
            || resolve_item_useful_life_years(3, '5') !== 3) {
            throw new RuntimeException('An item estimate must fill only a missing classification life, never override a recorded one.');
        }
    },
    'unit cost classification respects threshold boundaries' => static function (): void {
        $cases = [
            [4999.99, 'semi_low_value'],
            [5000.00, 'semi_low_value'],
            [5000.01, 'semi_high_value'],
            [49999.99, 'semi_high_value'],
            [50000.00, 'equipment'],
        ];

        foreach ($cases as [$unitCost, $expected]) {
            $actual = classify_unit_cost((float) $unitCost);
            if ($actual !== $expected) {
                throw new RuntimeException('Expected ' . $expected . ' at unit cost ' . $unitCost . ', got ' . $actual . '.');
            }
        }
    },
    'semi-expendable property is not depreciable' => static function (): void {
        if (is_depreciable_property_type('semi_expendable')
            || !is_depreciable_property_type('equipment')) {
            throw new RuntimeException('Unexpected depreciable property type.');
        }
    },
    'CSRF gate identifies every unsafe request method' => static function (): void {
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) {
            if (!csrf_request_method_requires_token($method)) {
                throw new RuntimeException('Expected CSRF protection for ' . $method . '.');
            }
        }
        foreach (['GET', 'HEAD', 'OPTIONS'] as $method) {
            if (csrf_request_method_requires_token($method)) {
                throw new RuntimeException('Unexpected CSRF requirement for ' . $method . '.');
            }
        }
    },
    'CSRF verifier accepts form/header tokens and rejects missing tokens' => static function (): void {
        $originalSession = $_SESSION ?? null;
        $originalPost = $_POST ?? null;
        $originalCsrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        try {
            $_SESSION = ['csrf_token' => 'test-csrf-token'];
            $_POST = [];
            unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            if (csrf_verify()) {
                throw new RuntimeException('A missing token was accepted.');
            }
            $_POST['_csrf'] = 'test-csrf-token';
            if (!csrf_verify()) {
                throw new RuntimeException('A valid form token was rejected.');
            }
            $_POST = [];
            $_SERVER['HTTP_X_CSRF_TOKEN'] = 'test-csrf-token';
            if (!csrf_verify()) {
                throw new RuntimeException('A valid header token was rejected.');
            }
        } finally {
            $_SESSION = $originalSession ?? [];
            $_POST = $originalPost ?? [];
            if ($originalCsrfHeader === null) {
                unset($_SERVER['HTTP_X_CSRF_TOKEN']);
            } else {
                $_SERVER['HTTP_X_CSRF_TOKEN'] = $originalCsrfHeader;
            }
        }
    },
    'HTTPS detection trusts forwarded proto only when configured' => static function (): void {
        if (spams_request_is_https(['HTTP_X_FORWARDED_PROTO' => 'https'], false)) {
            throw new RuntimeException('Untrusted forwarded proto was accepted.');
        }
        if (!spams_request_is_https(['HTTP_X_FORWARDED_PROTO' => 'https'], true)) {
            throw new RuntimeException('Trusted HTTPS proxy proto was ignored.');
        }
        if (!spams_request_is_https(['HTTPS' => 'on'], false)
            || !spams_request_is_https(['SERVER_PORT' => '443'], false)) {
            throw new RuntimeException('Direct HTTPS request detection failed.');
        }
    },
    'audit trigger migration runner keeps compound trigger bodies intact' => static function (): void {
        $migrationPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '126_audit_logs_append_only.sql';
        $sql = file_get_contents($migrationPath);
        if ($sql === false) {
            throw new RuntimeException('Unable to read audit trigger migration.');
        }
        $statements = preg_split('/;\s*(?=(?:DROP\s+TRIGGER|CREATE\s+TRIGGER|$))/i', trim($sql));
        $statements = is_array($statements)
            ? array_values(array_filter(array_map('trim', $statements), static fn (string $statement): bool => $statement !== ''))
            : $statements;
        if (!is_array($statements) || count($statements) !== 4) {
            throw new RuntimeException('Expected two trigger drops and two trigger creates.');
        }
        foreach (array_slice($statements, 2) as $triggerSql) {
            if (!str_contains($triggerSql, 'BEGIN') || !str_contains($triggerSql, 'SIGNAL SQLSTATE')) {
                throw new RuntimeException('Trigger body was split before its SIGNAL statement.');
            }
        }
    },
    'RPCI computes shortages and overages in quantities and value' => static function () use ($assertNear): void {
        $shortage = inventory_report_variance(10, 7.5, 12.00);
        $overage = inventory_report_variance(10, 12, 12.00);
        $assertNear($shortage['shortage_quantity'], 2.5);
        $assertNear($shortage['shortage_value'], 30.00);
        $assertNear($overage['overage_quantity'], 2.00);
        $assertNear($overage['overage_value'], 24.00);
    },
    'supplies ledger running balances use chronological movements and stored issue cost' => static function () use ($assertNear): void {
        $ledger = inventory_report_running_ledger([
            ['id' => 2, 'movement_date' => '2026-02-01', 'quantity_in' => 0, 'quantity_out' => 2, 'unit_cost' => 10, 'issue_unit_cost' => 10],
            ['id' => 1, 'movement_date' => '2026-01-01', 'quantity_in' => 5, 'quantity_out' => 0, 'unit_cost' => 10],
        ], 10);
        if (count($ledger) !== 2 || $ledger[0]['balance_quantity'] !== 5.0 || $ledger[1]['balance_quantity'] !== 3.0) {
            throw new RuntimeException('Supply ledger movements did not produce the expected chronological balance.');
        }
        $assertNear($ledger[1]['issue_total'], 20.00);
        $assertNear($ledger[1]['balance_total'], 30.00);
    },
    'receiving receipt reversal preserves original and restores pre-receipt balance' => static function () use ($assertNear): void {
        $original = ['id' => 81, 'stock_item_id' => 14, 'movement_type' => 'receipt', 'quantity_in' => 12, 'quantity_out' => 0, 'balance_after' => 19];
        $reversal = receiving_reversal_movement_values($original, '2026-12-05', 22, 7, 'Receiving correction');
        if ($original['quantity_in'] !== 12 || $reversal['reversal_of_movement_id'] !== 81
            || $reversal['movement_type'] !== 'adjustment' || $reversal['reference_type'] !== 'receiving_correction'
            || $reversal['quantity_in'] !== 0.0 || $reversal['quantity_out'] !== 12.0) {
            throw new RuntimeException('Reversal payload changed the original or omitted its linkage.');
        }
        $assertNear($reversal['balance_after'], 7.0);
        $ledger = inventory_report_running_ledger([
            ['id' => 81, 'movement_date' => '2026-01-01', 'quantity_in' => 12, 'quantity_out' => 0, 'unit_cost' => 5],
            ['id' => 82, 'movement_date' => '2026-12-05', 'quantity_in' => 0, 'quantity_out' => 12, 'unit_cost' => 5],
        ], 5);
        if ($ledger[1]['balance_quantity'] !== 0.0) {
            throw new RuntimeException('Receipt and reversal did not net to zero in the ledger.');
        }
    },
    'receiving reversal rejects non-receipts and empty receipts' => static function (): void {
        foreach ([['id' => 1, 'movement_type' => 'issue', 'quantity_in' => 1], ['id' => 2, 'movement_type' => 'receipt', 'quantity_in' => 0]] as $row) {
            try {
                receiving_reversal_movement_values($row, '2026-12-05', 22, 7, 'test');
            } catch (InvalidArgumentException) {
                continue;
            }
            throw new RuntimeException('Invalid stock movement was accepted for reversal.');
        }
    },
    'operational status badges use the shared status color map and visible labels' => static function (): void {
        if (operational_status_badge_class('purchase_order', 'completed') !== 'text-bg-success'
            || operational_status_badge_class('distribution', 'cancelled') !== 'text-bg-danger'
            || operational_status_badge_class('maintenance', 'in_progress') !== 'text-bg-info'
            || operational_status_badge_class('users', 'inactive') !== 'text-bg-secondary'
            || !str_contains(operational_status_badge('distribution', 'posted'), '>Posted</span>')) {
            throw new RuntimeException('Status badges did not use shared colors or retain readable text labels.');
        }
    },
    'field error helper escapes messages and handles empty fields' => static function (): void {
        $rendered = render_field_errors(['name' => ['<script>bad</script>']], 'name');
        if (!str_contains($rendered, '&lt;script&gt;bad&lt;/script&gt;') || render_field_errors([], 'name') !== '') {
            throw new RuntimeException('Field error helper did not safely render or omit errors.');
        }
    },
    'progress width class clamps values to the accessible chart scale' => static function (): void {
        if (progress_width_class(-5) !== 'ua-progress-width-0'
            || progress_width_class(55) !== 'ua-progress-width-55'
            || progress_width_class(150) !== 'ua-progress-width-100') {
            throw new RuntimeException('Progress width class did not clamp the percentage range.');
        }
    },
    'trip ticket navigation is hidden when optional addon is disabled' => static function (): void {
        if (nav_item_visible(['path' => 'modules/trip_tickets/index.php', 'roles' => ['Administrator']], 'Administrator')
            || !nav_item_visible(['path' => 'modules/purchase_orders/index.php', 'roles' => ['Administrator']], 'Administrator')) {
            throw new RuntimeException('Optional transport navigation was not isolated from the core application.');
        }
    },
    'inventory report cutoff includes movements on date and excludes later movements' => static function (): void {
        $movements = inventory_report_movements_through_date([
            ['movement_date' => '2026-03-01'],
            ['movement_date' => '2026-03-02'],
            ['movement_date' => '2026-03-03'],
        ], '2026-03-02');
        if (count($movements) !== 2 || $movements[1]['movement_date'] !== '2026-03-02') {
            throw new RuntimeException('Report cutoff did not include the as-of date and exclude later movements.');
        }
    },
    'RPCI cutoff always follows the selected count session' => static function (): void {
        if (inventory_report_session_cutoff(['id' => 10, 'count_date' => '2025-12-31']) !== '2025-12-31'
            || inventory_report_session_cutoff(['id' => 11, 'count_date' => '2026-12-31']) !== '2026-12-31') {
            throw new RuntimeException('RPCI cutoff did not change with the selected session.');
        }
    },
    'RPCI accountability details are preserved per count session' => static function (): void {
        $details = inventory_report_accountability_details([
            'accountable_officer_name' => '  Juan Dela Cruz  ',
            'accountable_officer_designation' => '  Supply Officer  ',
            'accountability_assumed_date' => '2026-02-03',
        ]);
        if ($details !== [
            'name' => 'Juan Dela Cruz',
            'designation' => 'Supply Officer',
            'assumed_date' => '2026-02-03',
        ]) {
            throw new RuntimeException('RPCI accountability details were not normalized from the selected session.');
        }
    },
    'RPCI and IIRUP signatory settings include all required print roles' => static function (): void {
        $expected = [
            'coa_representative_name',
            'iirup_disposal_witness_name',
            'iirup_inspection_officer_name',
            'inventory_accountable_officer_name',
            'inventory_committee_name',
            'inventory_report_approver_name',
        ];
        $settings = inventory_report_signatory_settings();
        foreach ($expected as $key) {
            if (!array_key_exists($key, $settings)) {
                throw new RuntimeException('A legacy report signatory setting is missing: ' . $key);
            }
        }
    },
    'disposal request signatory titles default to Supply Officer and University President and accept editable overrides' => static function (): void {
        if (!function_exists('inventory_report_signatory_values')) {
            throw new RuntimeException('Signatory role/name normalization is not available.');
        }
        $defaults = inventory_report_signatory_values([]);
        if (($defaults['iirup_requester_title'] ?? '') !== 'Supply Officer'
            || ($defaults['iirup_approver_title'] ?? '') !== 'University President'
            || ($defaults['iirusp_requester_title'] ?? '') !== 'Supply Officer'
            || ($defaults['iirusp_approver_title'] ?? '') !== 'University President'
            || ($defaults['wmr_requester_title'] ?? '') !== 'Supply Officer'
            || ($defaults['wmr_approver_title'] ?? '') !== 'University President') {
            throw new RuntimeException('Request form authority titles do not have the agreed defaults.');
        }
        $custom = inventory_report_signatory_values([
            'iirup_requester_title' => 'Custom Requester Role',
            'iirup_requester_name' => 'Requester Name',
            'iirup_approver_title' => 'Custom Approver Role',
            'iirup_approver_name' => 'Approver Name',
        ]);
        if ($custom['iirup_requester_title'] !== 'Custom Requester Role'
            || $custom['iirup_requester_name'] !== 'Requester Name'
            || $custom['iirup_approver_title'] !== 'Custom Approver Role'
            || $custom['iirup_approver_name'] !== 'Approver Name') {
            throw new RuntimeException('Saved signatory role/title and name overrides were not preserved.');
        }
    },
    'request and approval authorities are editable in report signatory settings' => static function (): void {
        $settings = inventory_report_signatory_settings();
        foreach ([
            'iirup_requester_title', 'iirup_requester_name', 'iirup_approver_title', 'iirup_approver_name',
            'iirusp_requester_title', 'iirusp_requester_name', 'iirusp_approver_title', 'iirusp_approver_name',
            'wmr_certified_by_title', 'wmr_certified_by_name', 'wmr_approved_by_title', 'wmr_approved_by_name',
        ] as $key) {
            if (!array_key_exists($key, $settings)) {
                throw new RuntimeException('Missing editable authority setting: ' . $key);
            }
        }
    },
    'RPCI print rows are grouped by fund cluster without dropping unclassified rows' => static function (): void {
        $groups = inventory_report_rows_by_fund_cluster([
            ['fund_code' => '01', 'fund_source' => 'General Fund', 'item' => 'A'],
            ['fund_code' => '07', 'fund_source' => 'Trust Receipts', 'item' => 'B'],
            ['fund_code' => '01', 'fund_source' => 'General Fund', 'item' => 'C'],
            ['fund_code' => '', 'fund_source' => '', 'item' => 'Legacy'],
        ]);
        if (array_keys($groups) !== ['01', '07', '']
            || array_column($groups['01'], 'item') !== ['A', 'C']
            || array_column($groups['07'], 'item') !== ['B']
            || array_column($groups[''], 'item') !== ['Legacy']) {
            throw new RuntimeException('RPCI rows were not faithfully grouped by fund cluster.');
        }
    },
    'supply count types include annual semiannual and surprise sessions' => static function (): void {
        if (supply_count_type_labels() !== [
            'annual' => 'Annual Count',
            'semiannual' => 'Semiannual Count',
            'surprise' => 'Surprise Check',
        ]) {
            throw new RuntimeException('Supply count period choices do not match supported count session types.');
        }
    },
    'IIRUP supplemental fields preserve recorded inspection appraisal and sale evidence' => static function (): void {
        $fields = inventory_report_iirup_supplemental_fields([
            'inspection_committee' => 'Inspection Panel',
            'inspection_date' => '2026-04-03',
            'inspection_condition' => 'Unserviceable',
            'inspection_findings' => 'Motor failure',
            'appraised_value' => '1250.00',
            'appraiser_name' => 'Appraiser A',
            'appraisal_date' => '2026-04-04',
            'official_receipt_no' => 'OR-42',
            'proceeds_amount' => '1250.00',
            'remarks' => 'Sold as scrap',
        ]);
        $expected = [
            'Disposal Reason (System)' => 'Unserviceable',
            'Inspection Committee/Inspector' => 'Inspection Panel',
            'Inspection Date' => '2026-04-03',
            'Condition' => 'Unserviceable',
            'Inspection Findings' => 'Motor failure',
            'Appraised Value' => '1,250.00',
            'Appraiser' => 'Appraiser A',
            'Appraisal Date' => '2026-04-04',
            'Official Receipt No.' => 'OR-42',
            'Proceeds Amount' => '1,250.00',
        ];
        if ($fields !== $expected) {
            throw new RuntimeException('IIRUP supplemental fields did not match stored values and labels.');
        }

        $emptyFields = inventory_report_iirup_supplemental_fields([]);
        if ($emptyFields['Appraised Value'] !== '' || $emptyFields['Proceeds Amount'] !== '') {
            throw new RuntimeException('Absent appraisal/proceeds values must remain blank, not be reported as zero.');
        }
    },
    'dynamic SQL allowlist fingerprint survives line movement and distinguishes duplicate sites' => static function (): void {
        $first = dynamic_sql_callsite_id('spams/modules/reports/rpci.php', 'prepare', "\n SELECT * FROM stock_items WHERE id = ? \n", 1);
        $sameAfterLineMove = dynamic_sql_callsite_id('spams/modules/reports/rpci.php', 'prepare', 'SELECT * FROM stock_items WHERE id = ?', 1);
        $secondDuplicate = dynamic_sql_callsite_id('spams/modules/reports/rpci.php', 'prepare', 'SELECT * FROM stock_items WHERE id = ?', 2);
        if ($first !== $sameAfterLineMove || $first === $secondDuplicate || preg_match('/:[a-f0-9]{64}$/', $first) !== 1) {
            throw new RuntimeException('Dynamic SQL callsite fingerprint is not semantic and line independent.');
        }
    },
];

foreach ($tests as $name => $test) {
    try {
        $test();
        $passed++;
        echo 'PASS ' . $name . PHP_EOL;
    } catch (Throwable $exception) {
        $failed++;
        echo 'FAIL ' . $name . ': ' . $exception->getMessage() . PHP_EOL;
    }
}

echo $passed . ' passed; ' . $failed . ' failed.' . PHP_EOL;
exit($failed === 0 ? 0 : 1);
