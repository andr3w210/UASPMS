<?php
/**
 * Read-only comparison of persisted RPCPPE depreciation values with the
 * centralized depreciation helper for finalized batches.
 *
 * CSV goes to STDOUT; comparison summary and diagnostics go to STDERR.
 */
require_once __DIR__ . '/../../spams/app/config/init.php';

$db = db();
if (!$db instanceof mysqli) {
    fwrite(STDERR, "Database connection failed.\n");
    exit(1);
}

if (!schema_has_table($db, 'rpcppe_batches') || !schema_has_table($db, 'rpcppe_batch_items')) {
    fwrite(STDERR, "RPCPPE batch tables are missing.\n");
    exit(1);
}

$requiredStoredColumns = ['accumulated_depreciation', 'carrying_amount'];
$missingStoredColumns = array_values(array_filter(
    $requiredStoredColumns,
    static fn (string $column): bool => !schema_has_column($db, 'rpcppe_batch_items', $column)
));
if ($missingStoredColumns !== []) {
    fwrite(STDERR, "Cannot compare stored depreciation: rpcppe_batch_items has no stored column(s): " . implode(', ', $missingStoredColumns) . ". The repository migrations currently store acquisition cost/date only.\n");
    exit(2);
}

$classificationLifeSelect = schema_has_column($db, 'classifications', 'useful_life_years')
    ? 'c.useful_life_years AS classification_useful_life_years'
    : 'NULL AS classification_useful_life_years';
$accountLifeSelect = schema_has_column($db, 'account_codes', 'default_useful_life_years')
    ? 'ac.default_useful_life_years AS account_default_useful_life_years'
    : 'NULL AS account_default_useful_life_years';

$sql = "SELECT
        b.id AS batch_id,
        b.batch_name,
        b.as_of_date,
        i.id AS item_id,
        i.property_number,
        i.item_description,
        i.unit_cost,
        i.acquisition_date,
        i.accumulated_depreciation AS stored_accumulated_depreciation,
        i.carrying_amount AS stored_carrying_amount,
        {$classificationLifeSelect},
        {$accountLifeSelect}
    FROM rpcppe_batches b
    LEFT JOIN rpcppe_batch_items i ON i.batch_id = b.id
    LEFT JOIN classifications c
        ON c.id = (
            SELECT c2.id
            FROM classifications c2
            WHERE c2.account_code_id = i.account_code_id
              AND c2.classification_name = i.classification_name
            ORDER BY c2.is_active DESC, c2.id DESC
            LIMIT 1
        )
    LEFT JOIN account_codes ac ON ac.id = i.account_code_id
    WHERE b.status = 'finalized'
    ORDER BY b.id, i.id";

if (!$db->query('START TRANSACTION READ ONLY')) {
    fwrite(STDERR, "Unable to start a read-only transaction.\n");
    exit(1);
}

$result = $db->query($sql);
if (!$result instanceof mysqli_result) {
    $db->rollback();
    fwrite(STDERR, "Unable to read finalized RPCPPE items: {$db->error}\n");
    exit(1);
}

$csv = fopen('php://stdout', 'wb');
if ($csv === false) {
    $result->free();
    $db->rollback();
    fwrite(STDERR, "Unable to open CSV output.\n");
    exit(1);
}

fputcsv($csv, ['item', 'batch', 'stored', 'recomputed', 'difference']);
$batchCount = 0;
$itemsCompared = 0;
$batchesDiffering = [];
$itemsDiffering = [];
$totalPesoDifference = 0.0;
$lastBatchId = null;

while ($row = $result->fetch_assoc()) {
    $batchId = (int) $row['batch_id'];
    if ($lastBatchId !== $batchId) {
        $batchCount++;
        $lastBatchId = $batchId;
    }

    if ($row['item_id'] === null) {
        continue;
    }

    $usefulLifeYears = resolve_effective_useful_life_years(
        $row['classification_useful_life_years'] ?? null,
        $row['account_default_useful_life_years'] ?? null
    );
    $computed = calculate_accumulated_depreciation(
        $row['unit_cost'] ?? 0,
        $row['acquisition_date'] ?? null,
        $usefulLifeYears,
        $row['as_of_date']
    );
    $itemId = (int) $row['item_id'];
    $itemLabel = trim((string) $row['property_number'] . ' — ' . (string) $row['item_description']);
    $batchLabel = (string) $row['batch_name'] . ' (#' . $batchId . ')';
    $itemHasDifference = false;

    foreach ([
        'accumulated depreciation' => 'accumulated_depreciation',
        'carrying amount' => 'carrying_amount',
    ] as $measure => $key) {
        $stored = round((float) ($row['stored_' . $key] ?? 0), 2);
        $recomputed = round((float) ($computed[$key] ?? 0), 2);
        $difference = round($recomputed - $stored, 2);
        if ($difference !== 0.0) {
            $itemHasDifference = true;
            $batchesDiffering[$batchId] = true;
            $totalPesoDifference += abs($difference);
        }
        fputcsv($csv, [
            $itemLabel . ' — ' . $measure,
            $batchLabel,
            number_format($stored, 2, '.', ''),
            number_format($recomputed, 2, '.', ''),
            number_format($difference, 2, '.', ''),
        ]);
    }

    $itemsCompared++;
    if ($itemHasDifference) {
        $itemsDiffering[$itemId] = true;
    }
}

$result->free();
$db->rollback();
fclose($csv);

fwrite(STDERR, 'Finalized batches compared: ' . $batchCount . PHP_EOL);
fwrite(STDERR, 'Items compared: ' . $itemsCompared . PHP_EOL);
fwrite(STDERR, 'Batches with differences: ' . count($batchesDiffering) . PHP_EOL);
fwrite(STDERR, 'Items with differences: ' . count($itemsDiffering) . PHP_EOL);
fwrite(STDERR, 'Total absolute peso difference across both measures: ' . number_format($totalPesoDifference, 2, '.', '') . PHP_EOL);
