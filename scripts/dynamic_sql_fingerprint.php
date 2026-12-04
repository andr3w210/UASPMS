<?php

function dynamic_sql_callsite_id(string $relativePath, string $method, string $argumentSource, int $occurrence): string
{
    $normalizedArgument = preg_replace('/\s+/', ' ', trim($argumentSource)) ?? trim($argumentSource);
    $identity = str_replace('\\', '/', $relativePath)
        . "\0" . strtolower($method)
        . "\0" . $normalizedArgument
        . "\0" . max(1, $occurrence);

    return str_replace('\\', '/', $relativePath)
        . ':' . strtolower($method)
        . ':' . hash('sha256', $identity);
}
