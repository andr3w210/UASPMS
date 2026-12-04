<?php

/** Static scan of first-party PHP and JS request forms for a CSRF token. */
$root = dirname(__DIR__);
$findings = [];

$files = [];
$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . DIRECTORY_SEPARATOR . 'spams', FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if ($file->isFile() && in_array(strtolower($file->getExtension()), ['php', 'js'], true)
        && !str_contains(str_replace('\\', '/', $file->getPathname()), '/vendor/')) {
        $files[] = $file->getPathname();
    }
}

$hasToken = static function (string $source): bool {
    return (bool) preg_match('/(?:_csrf|X-CSRF-Token)/i', $source);
};

$extractCall = static function (string $source, int $openParen): string {
    $depth = 0;
    $quote = '';
    $escaped = false;
    $length = strlen($source);
    for ($i = $openParen; $i < $length; $i++) {
        $char = $source[$i];
        if ($quote !== '') {
            if ($escaped) {
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === $quote) {
                $quote = '';
            }
            continue;
        }
        if ($char === '"' || $char === "'") {
            $quote = $char;
        } elseif ($char === '(') {
            $depth++;
        } elseif ($char === ')' && --$depth === 0) {
            return substr($source, $openParen, $i - $openParen + 1);
        }
    }
    return substr($source, $openParen);
};

foreach ($files as $filePath) {
    $source = file_get_contents($filePath);
    if ($source === false) {
        continue;
    }
    $relativePath = str_replace('\\', '/', substr($filePath, strlen($root) + 1));

    if (preg_match_all('/<form\b[^>]*\bmethod\s*=\s*(["\']?)(post|put|patch|delete)\1[^>]*>(.*?)<\/form\s*>/is', $source, $forms, PREG_OFFSET_CAPTURE)) {
        foreach ($forms[0] as $index => $formMatch) {
            if (!$hasToken($formMatch[0])) {
                $line = substr_count(substr($source, 0, $formMatch[1]), "\n") + 1;
                $findings[] = sprintf('%s:%d form method=%s is missing _csrf or X-CSRF-Token', $relativePath, $line, strtoupper($forms[2][$index][0]));
            }
        }
    }

    if (preg_match_all('/\bfetch\s*\(/i', $source, $fetchCalls, PREG_OFFSET_CAPTURE)) {
        foreach ($fetchCalls[0] as $match) {
            $openParen = strpos($source, '(', $match[1]);
            if ($openParen === false) {
                continue;
            }
            $call = $extractCall($source, $openParen);
            if (preg_match('/\bmethod\s*:\s*["\'](POST|PUT|PATCH|DELETE)["\']/i', $call, $methodMatch)) {
                $isJsonBody = (bool) preg_match('/\bbody\s*:\s*(?:JSON\.stringify|json_encode)\s*\(/i', $call);
                $hasHeaderToken = (bool) preg_match('/X-CSRF-Token/i', $call);
                if (!$hasToken($call) || ($isJsonBody && !$hasHeaderToken)) {
                $line = substr_count(substr($source, 0, $match[1]), "\n") + 1;
                    $detail = $isJsonBody && !$hasHeaderToken
                        ? 'JSON fetch must send X-CSRF-Token because JSON fields are not in $_POST'
                        : 'fetch request is missing _csrf or X-CSRF-Token';
                    $findings[] = sprintf('%s:%d method=%s %s', $relativePath, $line, strtoupper($methodMatch[1]), $detail);
                }
            }
        }
    }

    if (preg_match_all('/\b([A-Za-z_$][A-Za-z0-9_$]*)\.open\s*\(\s*["\'](POST|PUT|PATCH|DELETE)["\']/i', $source, $xhrCalls, PREG_OFFSET_CAPTURE)) {
        foreach ($xhrCalls[0] as $index => $match) {
            $sendAt = stripos($source, $xhrCalls[1][$index][0] . '.send', $match[1]);
            $requestBlock = $sendAt === false ? substr($source, $match[1], 1600) : substr($source, $match[1], $sendAt - $match[1]);
            $isJsonBody = (bool) preg_match('/send\s*\(\s*(?:JSON\.stringify|json_encode)\s*\(/i', $source, $jsonMatch, PREG_OFFSET_CAPTURE)
                && $jsonMatch[0][1] >= $match[1]
                && $jsonMatch[0][1] <= ($sendAt === false ? $match[1] + 1600 : $sendAt);
            $hasHeaderToken = (bool) preg_match('/setRequestHeader\s*\(\s*["\']X-CSRF-Token/i', $requestBlock);
            if (!$hasToken($requestBlock) || ($isJsonBody && !$hasHeaderToken)) {
                $line = substr_count(substr($source, 0, $match[1]), "\n") + 1;
                $detail = $isJsonBody && !$hasHeaderToken
                    ? 'JSON XMLHttpRequest must send X-CSRF-Token because JSON fields are not in $_POST'
                    : 'XMLHttpRequest is missing _csrf or X-CSRF-Token';
                $findings[] = sprintf('%s:%d method=%s %s', $relativePath, $line, strtoupper($xhrCalls[2][$index][0]), $detail);
            }
        }
    }
}

if ($findings) {
    foreach (array_unique($findings) as $finding) {
        fwrite(STDOUT, $finding . PHP_EOL);
    }
    fwrite(STDOUT, count(array_unique($findings)) . ' CSRF coverage issue(s) found.' . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, "No missing CSRF tokens found in scanned form, fetch, or XMLHttpRequest requests.\n");
