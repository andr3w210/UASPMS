<?php

/** Calculate the RPCI count variance using the card balance at the count cutoff. */
function inventory_report_variance(float $cardQuantity, ?float $countedQuantity, float $unitValue): array
{
    if ($countedQuantity === null) {
        return ['shortage_quantity' => null, 'shortage_value' => null, 'overage_quantity' => null, 'overage_value' => null];
    }

    $difference = round($countedQuantity - $cardQuantity, 2);
    $shortage = max(0.0, -$difference);
    $overage = max(0.0, $difference);

    return [
        'shortage_quantity' => $shortage,
        'shortage_value' => round($shortage * $unitValue, 2),
        'overage_quantity' => $overage,
        'overage_value' => round($overage * $unitValue, 2),
    ];
}

/**
 * Build a chronological SLC across the receipt lots for one supply item and fund cluster.
 * Issue values use their recorded lot cost (specific identification); the remaining balance
 * value is pooled and its unit cost is the weighted average of the quantity still on hand.
 */
function inventory_report_running_ledger(array $movements, float $unitCost = 0.0): array
{
    usort($movements, static function (array $left, array $right): int {
        $dateOrder = strcmp((string) ($left['movement_date'] ?? ''), (string) ($right['movement_date'] ?? ''));
        return $dateOrder !== 0 ? $dateOrder : ((int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0));
    });

    $balanceQuantity = 0.0;
    $balanceValue = 0.0;
    $rows = [];
    foreach ($movements as $movement) {
        $in = round((float) ($movement['quantity_in'] ?? 0), 2);
        $out = round((float) ($movement['quantity_out'] ?? 0), 2);
        $movementCost = (float) ($movement['unit_cost'] ?? $unitCost);
        $issueCost = (float) ($movement['issue_unit_cost'] ?? $movementCost);
        $receiptTotal = round($in * $movementCost, 2);
        $issueTotal = round($out * $issueCost, 2);
        $balanceQuantity = round($balanceQuantity + $in - $out, 2);
        $balanceValue = round($balanceValue + $receiptTotal - $issueTotal, 2);
        if (abs($balanceQuantity) < 0.005) {
            $balanceQuantity = 0.0;
            $balanceValue = 0.0;
        }
        $balanceUnitCost = $balanceQuantity > 0
            ? round($balanceValue / $balanceQuantity, 4)
            : 0.0;
        $rows[] = [
            'movement' => $movement,
            'receipt_quantity' => $in,
            'receipt_unit_cost' => $movementCost,
            'receipt_total' => $receiptTotal,
            'issue_quantity' => $out,
            'issue_unit_cost' => $issueCost,
            'issue_total' => $issueTotal,
            'balance_quantity' => $balanceQuantity,
            'balance_unit_cost' => $balanceUnitCost,
            'balance_total' => $balanceValue,
        ];
    }

    return $rows;
}

/** Return movement rows on or before an ISO date, preserving the same date cutoff as the report. */
function inventory_report_movements_through_date(array $movements, string $asOf): array
{
    return array_values(array_filter($movements, static function (array $movement) use ($asOf): bool {
        $date = (string) ($movement['movement_date'] ?? '');
        return $date !== '' && $date <= $asOf;
    }));
}

/** Return the selected count session's only valid RPCI cutoff date. */
function inventory_report_session_cutoff(array $session): string
{
    return (string) ($session['count_date'] ?? '');
}

/** Count session types available for semiannual inventory reporting and spot checks. */
function supply_count_type_labels(): array
{
    return [
        'annual' => 'Annual Count',
        'semiannual' => 'Semiannual Count',
        'surprise' => 'Surprise Check',
    ];
}

/** Setting keys and labels editable by the inventory report signatory form. */
function inventory_report_signatory_settings(): array
{
    return [
        'inventory_accountable_officer_name' => 'Name of Accountable Officer (IIRUP)',
        'inventory_accountable_officer_title' => 'Role/Title of Accountable Officer (IIRUP)',
        'inventory_accountable_officer_designation' => 'Official Designation of Accountable Officer',
        'inventory_accountable_officer_station' => 'Station of Accountable Officer',
        'inventory_committee_name' => 'Inventory Committee Chair and Members',
        'inventory_committee_title' => 'Role/Title of Inventory Committee (IIRUP)',
        'coa_representative_name' => 'COA Representative',
        'coa_representative_title' => 'Role/Title of COA Representative',
        'inventory_report_approver_name' => 'Head of Agency/Entity or Authorized Representative',
        'inventory_report_approver_title' => 'Role/Title of RPCI Approver',
        'iirup_inspection_officer_name' => 'IIRUP Inspection Officer',
        'iirup_inspection_officer_title' => 'Role/Title of IIRUP Inspection Officer',
        'iirup_disposal_witness_name' => 'IIRUP Disposal Witness',
        'iirup_disposal_witness_title' => 'Role/Title of IIRUP Disposal Witness',
        'iirup_requester_title' => 'IIRUP Requested By — Role/Title',
        'iirup_requester_name' => 'IIRUP Requested By — Name',
        'iirup_approver_title' => 'IIRUP Approved By — Role/Title',
        'iirup_approver_name' => 'IIRUP Approved By — Name',
        'iirusp_requester_title' => 'IIRUSP Requested By — Role/Title',
        'iirusp_requester_name' => 'IIRUSP Requested By — Name',
        'iirusp_approver_title' => 'IIRUSP Approved By — Role/Title',
        'iirusp_approver_name' => 'IIRUSP Approved By — Name',
        'iirusp_inspection_officer_title' => 'Role/Title of IIRUSP Inspection Officer',
        'iirusp_inspection_officer_name' => 'IIRUSP Inspection Officer',
        'iirusp_disposal_witness_title' => 'Role/Title of IIRUSP Disposal Witness',
        'iirusp_disposal_witness_name' => 'IIRUSP Disposal Witness',
        'wmr_requester_title' => 'WMR Requested By — Role/Title',
        'wmr_requester_name' => 'WMR Requested By — Name',
        'wmr_approver_title' => 'WMR Approved By — Role/Title',
        'wmr_approver_name' => 'WMR Approved By — Name',
        'wmr_certified_by_title' => 'WMR Certified By — Role/Title',
        'wmr_certified_by_name' => 'WMR Certified By — Name',
        'wmr_approved_by_title' => 'WMR Approved By — Role/Title',
        'wmr_approved_by_name' => 'WMR Approved By — Name',
    ];
}

/** Default editable authority titles used by request forms when no setting exists. */
function inventory_report_signatory_defaults(): array
{
    return [
        'inventory_accountable_officer_title' => 'Accountable Officer',
        'inventory_accountable_officer_name' => '',
        'inventory_accountable_officer_designation' => '',
        'inventory_accountable_officer_station' => '',
        'inventory_committee_title' => 'Inventory Committee Chair and Members',
        'inventory_committee_name' => '',
        'coa_representative_title' => 'COA Representative',
        'coa_representative_name' => '',
        'inventory_report_approver_title' => 'Head of Agency/Entity or Authorized Representative',
        'inventory_report_approver_name' => '',
        'iirup_inspection_officer_title' => 'Inspection Committee/Inspector',
        'iirup_inspection_officer_name' => '',
        'iirup_disposal_witness_title' => 'Witness to Disposal',
        'iirup_disposal_witness_name' => '',
        'iirup_requester_title' => 'Supply Officer',
        'iirup_requester_name' => '',
        'iirup_approver_title' => 'University President',
        'iirup_approver_name' => '',
        'iirusp_requester_title' => 'Supply Officer',
        'iirusp_requester_name' => '',
        'iirusp_approver_title' => 'University President',
        'iirusp_approver_name' => '',
        'iirusp_inspection_officer_title' => 'Inspection Committee/Inspector',
        'iirusp_inspection_officer_name' => '',
        'iirusp_disposal_witness_title' => 'Witness to Disposal',
        'iirusp_disposal_witness_name' => '',
        'wmr_requester_title' => 'Supply Officer',
        'wmr_requester_name' => '',
        'wmr_approver_title' => 'University President',
        'wmr_approver_name' => '',
        'wmr_certified_by_title' => 'Certified By',
        'wmr_certified_by_name' => '',
        'wmr_approved_by_title' => 'University President',
        'wmr_approved_by_name' => '',
    ];
}

/** Normalize saved role/title and name fields with defaults for unset keys. */
function inventory_report_signatory_values(array $stored): array
{
    $values = inventory_report_signatory_defaults();
    foreach ($values as $key => $default) {
        if (array_key_exists($key, $stored)) {
            $values[$key] = trim((string) $stored[$key]);
        }
    }

    return $values;
}

/** Read accountable-officer details from the selected count session for its RPCI. */
function inventory_report_accountability_details(array $session): array
{
    return [
        'name' => trim((string) ($session['accountable_officer_name'] ?? '')),
        'designation' => trim((string) ($session['accountable_officer_designation'] ?? '')),
        'assumed_date' => trim((string) ($session['accountability_assumed_date'] ?? '')),
    ];
}

/** Group RPCI rows into separate fund-cluster report sections, preserving unassigned rows. */
function inventory_report_rows_by_fund_cluster(array $rows): array
{
    $groups = [];
    foreach ($rows as $row) {
        $fundNumber = fund_number_from_source($row['fund_code'] ?? '', $row['fund_source'] ?? '');
        $groups[$fundNumber][] = $row;
    }

    return $groups;
}

/** Return stored IIRUP inspection, appraisal, sale, and remarks fields for print/export. */
function inventory_report_iirup_supplemental_fields(array $row): array
{
    $amount = static fn ($value): string => is_numeric($value) ? number_format((float) $value, 2, '.', ',') : '';

    return [
        'Disposal Reason (System)' => disposal_reason_label($row['reason'] ?? ''),
        'Inspection Committee/Inspector' => (string) ($row['inspection_committee'] ?? ''),
        'Inspection Date' => normalize_date_string($row['inspection_date'] ?? null),
        'Condition' => (string) ($row['inspection_condition'] ?? ''),
        'Inspection Findings' => (string) ($row['inspection_findings'] ?? ''),
        'Appraised Value' => $amount($row['appraised_value'] ?? null),
        'Appraiser' => (string) ($row['appraiser_name'] ?? ''),
        'Appraisal Date' => normalize_date_string($row['appraisal_date'] ?? null),
        'Official Receipt No.' => (string) ($row['official_receipt_no'] ?? ''),
        'Proceeds Amount' => $amount($row['proceeds_amount'] ?? null),
    ];
}
