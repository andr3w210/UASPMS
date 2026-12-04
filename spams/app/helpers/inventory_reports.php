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

/** Build chronological supplies ledger balances; each stock item is a receipt lot. */
function inventory_report_running_ledger(array $movements, float $unitCost): array
{
    usort($movements, static function (array $left, array $right): int {
        $dateOrder = strcmp((string) ($left['movement_date'] ?? ''), (string) ($right['movement_date'] ?? ''));
        return $dateOrder !== 0 ? $dateOrder : ((int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0));
    });

    $balance = 0.0;
    $rows = [];
    foreach ($movements as $movement) {
        $in = round((float) ($movement['quantity_in'] ?? 0), 2);
        $out = round((float) ($movement['quantity_out'] ?? 0), 2);
        $movementCost = (float) ($movement['unit_cost'] ?? $unitCost);
        $issueCost = (float) ($movement['issue_unit_cost'] ?? $movementCost);
        $balance = round($balance + $in - $out, 2);
        $rows[] = [
            'movement' => $movement,
            'receipt_quantity' => $in,
            'receipt_unit_cost' => $movementCost,
            'receipt_total' => round($in * $movementCost, 2),
            'issue_quantity' => $out,
            'issue_unit_cost' => $issueCost,
            'issue_total' => round($out * $issueCost, 2),
            'balance_quantity' => $balance,
            'balance_unit_cost' => $unitCost,
            'balance_total' => round($balance * $unitCost, 2),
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

/** Setting keys and labels editable by the inventory report signatory form. */
function inventory_report_signatory_settings(): array
{
    return [
        'inventory_accountable_officer_name' => 'Accountable Officer',
        'inventory_committee_name' => 'Inventory Committee',
        'coa_representative_name' => 'COA Representative',
    ];
}
