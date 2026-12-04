<?php

require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'spams' . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'helpers' . DIRECTORY_SEPARATOR . 'common.php';

$passed = 0;
$failed = 0;

$assertNear = static function (float $actual, float $expected, float $tolerance = 0.01): void {
    if (abs($actual - $expected) > $tolerance) {
        throw new RuntimeException('Expected ' . $expected . ', got ' . $actual);
    }
};

$tests = [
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
