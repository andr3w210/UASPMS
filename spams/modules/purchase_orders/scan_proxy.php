<?php
require_once __DIR__ . '/../../app/config/init.php';
require_role('Administrator', 'Supply Officer');

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!csrf_verify()) {
    http_response_code(403);
    echo json_encode(['error' => 'Invalid CSRF token']);
    exit;
}

$file = $_FILES['po_image'] ?? null;
if (!is_array($file)) {
    http_response_code(400);
    echo json_encode(['error' => 'No file uploaded']);
    exit;
}

try {
    $tmpName = validate_uploaded_file($file, 5 * 1024 * 1024, 'PO image');
} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
    exit;
}

$allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
$mediaType = mime_content_type($tmpName);
if (!in_array($mediaType, $allowedTypes, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid file type. Use JPG, PNG, GIF, or WEBP.']);
    exit;
}

$scanRateKey = 'po_scan_tesseract';
$scanRateMax = 10;
$scanRateWindow = 60;
if (rate_limit_check($scanRateKey, $scanRateMax, $scanRateWindow, true)) {
    rate_limit_json_reject($scanRateKey, $scanRateMax, $scanRateWindow, 'PO scan limit reached. Try again later.');
}
rate_limit_record($scanRateKey);

$configuredBinary = defined('TESSERACT_PATH') ? trim((string) TESSERACT_PATH) : '';
if ($configuredBinary === '' && PHP_OS_FAMILY === 'Windows' && is_file('C:\\Program Files\\Tesseract-OCR\\tesseract.exe')) {
    $configuredBinary = 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe';
}
$tesseractBinary = $configuredBinary !== '' ? $configuredBinary : 'tesseract';
if ($configuredBinary !== '' && !is_file($configuredBinary)) {
    http_response_code(503);
    echo json_encode(['error' => 'Tesseract was not found at the configured TESSERACT_PATH. Install it on the application server or correct that setting.']);
    exit;
}
if (!function_exists('proc_open')) {
    http_response_code(503);
    echo json_encode(['error' => 'The PHP process runner is unavailable. Enable proc_open to use local PO OCR.']);
    exit;
}

$outputBase = tempnam(sys_get_temp_dir(), 'spams-po-ocr-');
if ($outputBase === false) {
    http_response_code(500);
    echo json_encode(['error' => 'Unable to prepare a temporary OCR result file.']);
    exit;
}
@unlink($outputBase);
$outputFile = $outputBase . '.txt';
$process = null;
$scanFailure = '';
$failureStatus = 500;
$ocrText = '';

try {
    $command = [$tesseractBinary, $tmpName, $outputBase, '-l', 'eng', '--psm', '6'];
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Unable to start the local OCR process.');
    }
    fclose($pipes[0]);
    stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $processError = trim((string) stream_get_contents($pipes[2]));
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $process = null;

    if ($exitCode !== 0 || !is_file($outputFile)) {
        error_log('[SPAMS] Tesseract PO scan failed: ' . substr($processError, 0, 500));
        $failureStatus = 422;
        throw new RuntimeException('Could not read text from this image. Try a clearer photo with good lighting, or encode the PO manually.');
    }

    $ocrText = trim((string) file_get_contents($outputFile));
    if ($ocrText === '') {
        $failureStatus = 422;
        throw new RuntimeException('No readable text was found. Try a clearer photo or encode the PO manually.');
    }
    if (strlen($ocrText) > 1000000) {
        $ocrText = substr($ocrText, 0, 1000000);
    }
} catch (Throwable $e) {
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    if ($failureStatus === 500) {
        error_log('[SPAMS] Local PO OCR error: ' . $e->getMessage());
        $scanFailure = 'Local OCR could not complete. Check Tesseract installation and PHP process permissions.';
    } else {
        $scanFailure = $e->getMessage();
    }
} finally {
    if (is_file($outputFile)) {
        @unlink($outputFile);
    }
    if (is_file($outputBase)) {
        @unlink($outputBase);
    }
}

if ($scanFailure !== '') {
    http_response_code($failureStatus);
    echo json_encode(['error' => $scanFailure]);
    exit;
}

$lines = preg_split('/\\R/', $ocrText) ?: [];
$extractLabel = static function (array $labels) use ($lines): string {
    $alternation = implode('|', array_map(static fn (string $label): string => preg_quote($label, '/'), $labels));
    foreach ($lines as $line) {
        if (preg_match('/^\\s*(?:' . $alternation . ')\\s*[:#-]\\s*(.+?)\\s*$/iu', trim((string) $line), $matches)) {
            return trim((string) $matches[1]);
        }
    }
    return '';
};

$poNumber = '';
foreach ($lines as $line) {
    if (preg_match('/\\b(?:purchase\\s+order|p\\.?\\s*o\\.?)\\s*(?:number|no\\.?|#)\\s*[:#-]?\\s*([A-Z0-9][A-Z0-9\\/-]*)/i', (string) $line, $matches)) {
        $poNumber = trim((string) $matches[1]);
        break;
    }
}

$poDate = '';
$dateText = $extractLabel(['PO Date', 'P.O. Date', 'Date']);
if (preg_match('/\\b(20\\d{2}-\\d{2}-\\d{2})\\b/', $dateText, $dateMatch)) {
    $date = DateTime::createFromFormat('!Y-m-d', $dateMatch[1]);
    if ($date && $date->format('Y-m-d') === $dateMatch[1]) {
        $poDate = $dateMatch[1];
    }
}

$totalAmount = '';
$totalText = $extractLabel(['Grand Total', 'Total Amount', 'Total']);
if (preg_match('/(?:PHP|₱)?\\s*([0-9][0-9,]*(?:\\.\\d{1,2})?)/u', $totalText, $totalMatch)) {
    $totalAmount = str_replace(',', '', $totalMatch[1]);
}

$items = [];
$unitPattern = 'pcs?|pieces?|units?|sets?|lots?|boxes?|reams?|pairs?|rolls?|bottles?|packs?|dozens?|meters?|metres?|liters?|litres?|kilograms?|grams?|gallons?|sacks?|bags?|kits?|copies?';
foreach ($lines as $line) {
    $line = trim((string) $line);
    if (!preg_match('/^(\\d+(?:\\.\\d+)?)\\s+(' . $unitPattern . ')\\.?\\s+(.+)$/iu', $line, $matches)) {
        continue;
    }

    $quantity = (float) $matches[1];
    $unit = trim((string) $matches[2], '.');
    $tail = trim((string) $matches[3]);
    $moneyMatches = [];
    preg_match_all('/(?:PHP|₱)?\\s*\\d[\\d,]*(?:\\.\\d{1,2})?/u', $tail, $moneyMatches, PREG_OFFSET_CAPTURE);
    $moneyTokens = $moneyMatches[0] ?? [];
    $unitCost = '';
    $lineTotal = '';
    $description = $tail;

    if ($moneyTokens) {
        $lastToken = $moneyTokens[count($moneyTokens) - 1];
        $lineTotal = str_replace(',', '', preg_replace('/^(?:PHP|₱)\\s*/u', '', trim((string) $lastToken[0])) ?? trim((string) $lastToken[0]));
        $descriptionEnd = (int) $lastToken[1];
        if (count($moneyTokens) > 1) {
            $unitToken = $moneyTokens[count($moneyTokens) - 2];
            $unitCost = str_replace(',', '', preg_replace('/^(?:PHP|₱)\\s*/u', '', trim((string) $unitToken[0])) ?? trim((string) $unitToken[0]));
            $descriptionEnd = (int) $unitToken[1];
        } elseif ($quantity > 0) {
            $unitCost = number_format((float) $lineTotal / $quantity, 2, '.', '');
        }
        $description = trim(substr($tail, 0, $descriptionEnd), " \\t,;:-");
    }

    if ($description === '') {
        continue;
    }
    $items[] = [
        'item_description' => mb_substr($description, 0, 255),
        'quantity' => rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.'),
        'unit' => $unit,
        'unit_cost' => $unitCost,
        'line_total' => $lineTotal,
    ];
    if (count($items) >= 500) {
        break;
    }
}

$db = db();
foreach ($items as &$item) {
    $rawUnitCost = trim((string) ($item['unit_cost'] ?? ''));
    $unitCost = is_numeric($rawUnitCost) ? (float) $rawUnitCost : null;
    if ($unitCost === null) {
        $item['item_type_guess'] = 'supply';
        continue;
    }
    $classification = classify_unit_cost($unitCost, $db instanceof mysqli ? $db : null);
    $item['item_type_guess'] = $classification === 'equipment' ? 'equipment' : 'semi_expendable';
}
unset($item);

echo json_encode([
    'po_number' => $poNumber,
    'po_date' => $poDate,
    'supplier_name' => $extractLabel(['Supplier', 'Supplier Name', 'Vendor']),
    'supplier_address' => $extractLabel(['Supplier Address', 'Address']),
    'place_of_delivery' => $extractLabel(['Place of Delivery', 'Delivery Place']),
    'delivery_term_days' => preg_match('/(?:delivery|term)[^\\r\\n]{0,50}?(\\d{1,3})\\s*days?/i', $ocrText, $termMatch) ? $termMatch[1] : '',
    'mode_of_procurement' => $extractLabel(['Mode of Procurement', 'Mode of Procurements']),
    'fund' => $extractLabel(['Fund', 'Fund Cluster']),
    'document_total_amount' => $totalAmount,
    'items' => $items,
    'ocr_text' => $ocrText,
]);
