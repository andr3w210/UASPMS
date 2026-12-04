<?php

/**
 * Static check for mysqli query()/prepare() calls whose SQL argument contains
 * variables or is itself assembled dynamically. Direct prepared statements
 * with bound values have a literal SQL argument and are not reported.
 *
 * Reviewed-safe dynamic SQL sites are allowlisted by a semantic callsite ID:
 * relative path, method, normalized argument expression, and occurrence among
 * identical expressions. IDs survive line movement and unrelated edits.
 */
$root = dirname(__DIR__);
require_once __DIR__ . '/dynamic_sql_fingerprint.php';
$allowlist = require __DIR__ . '/dynamic_sql_allowlist.php';
$occurrences = [];

$findPhpFiles = static function (string $directory) use (&$findPhpFiles): array {
    $files = [];
    if (!is_dir($directory)) {
        return $files;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
            $files[] = $file->getPathname();
        }
    }
    return $files;
};

$isTrivia = static function ($token): bool {
    return is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true);
};

$findings = [];
foreach (['spams', 'scripts', 'tools'] as $directory) {
    foreach ($findPhpFiles($root . DIRECTORY_SEPARATOR . $directory) as $filePath) {
        $source = file_get_contents($filePath);
        if ($source === false) {
            continue;
        }
        $tokens = token_get_all($source);
        $tokenCount = count($tokens);
        for ($i = 0; $i < $tokenCount; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STRING
                || !in_array(strtolower($tokens[$i][1]), ['query', 'prepare'], true)) {
                continue;
            }

            $previous = $i - 1;
            while ($previous >= 0 && $isTrivia($tokens[$previous])) {
                $previous--;
            }
            $previousTokenId = $previous >= 0 && is_array($tokens[$previous]) ? $tokens[$previous][0] : null;
            if ($previous < 0 || !in_array($previousTokenId, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON], true)) {
                continue;
            }

            $next = $i + 1;
            while ($next < $tokenCount && $isTrivia($tokens[$next])) {
                $next++;
            }
            if (($tokens[$next] ?? null) !== '(') {
                continue;
            }

            $argument = [];
            $parenDepth = 1;
            $bracketDepth = 0;
            $braceDepth = 0;
            for ($j = $next + 1; $j < $tokenCount; $j++) {
                $token = $tokens[$j];
                if ($token === '(') {
                    $parenDepth++;
                } elseif ($token === ')') {
                    $parenDepth--;
                    if ($parenDepth === 0) {
                        break;
                    }
                } elseif ($token === '[') {
                    $bracketDepth++;
                } elseif ($token === ']') {
                    $bracketDepth--;
                } elseif ($token === '{') {
                    $braceDepth++;
                } elseif ($token === '}') {
                    $braceDepth--;
                } elseif ($token === ',' && $parenDepth === 1 && $bracketDepth === 0 && $braceDepth === 0) {
                    break;
                }
                $argument[] = $token;
            }

            $dynamic = false;
            $argumentSource = '';
            foreach ($argument as $token) {
                $argumentSource .= is_array($token) ? $token[1] : $token;
                if (is_array($token) && $token[0] === T_VARIABLE) {
                    $dynamic = true;
                }
            }
            if (!$dynamic) {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($filePath, strlen($root) + 1));
            $method = strtolower($tokens[$i][1]);
            $line = $tokens[$i][2];
            $normalizedArgument = preg_replace('/\s+/', ' ', trim($argumentSource)) ?? trim($argumentSource);
            $occurrenceKey = $relativePath . "\0" . $method . "\0" . $normalizedArgument;
            $occurrences[$occurrenceKey] = ($occurrences[$occurrenceKey] ?? 0) + 1;
            $allowKey = dynamic_sql_callsite_id($relativePath, $method, $argumentSource, $occurrences[$occurrenceKey]);

            if (isset($allowlist[$allowKey])) {
                continue;
            }
            $preview = preg_replace('/\s+/', ' ', trim($argumentSource)) ?? trim($argumentSource);
            $findings[] = ['path' => $relativePath, 'line' => $line, 'method' => $method, 'id' => $allowKey, 'sql' => $preview];
        }
    }
}

if ($findings) {
    $folderCounts = [];
    foreach ($findings as $finding) {
        $folder = str_replace('\\', '/', dirname($finding['path']));
        $folderCounts[$folder] = ($folderCounts[$folder] ?? 0) + 1;
    }
    ksort($folderCounts);
    fwrite(STDOUT, 'Unreviewed dynamic SQL findings by folder:' . PHP_EOL);
    foreach ($folderCounts as $folder => $count) {
        fwrite(STDOUT, sprintf("%s: %d\n", $folder, $count));
    }
    fwrite(STDOUT, sprintf("Reviewed semantic callsites allowlisted: %d\n", count($allowlist)));
    foreach ($findings as $finding) {
        fwrite(STDOUT, sprintf("%s:%d %s dynamic SQL [%s]: %s\n", $finding['path'], $finding['line'], $finding['method'], $finding['id'], $finding['sql']));
    }
    fwrite(STDOUT, count($findings) . " dynamic SQL call(s) require review or allowlisting.\n");
    exit(1);
}

fwrite(STDOUT, "No unreviewed dynamic SQL arguments found.\n");
