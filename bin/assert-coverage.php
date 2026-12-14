#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Fail unless Clover line coverage for src/ is 100%.
 *
 * Usage: php bin/assert-coverage.php [path/to/clover.xml]
 */
$cloverPath = $argv[1] ?? 'build/logs/clover.xml';

if (! is_file($cloverPath)) {
    fwrite(STDERR, "Clover report not found: {$cloverPath}\n");
    exit(1);
}

$xml = @simplexml_load_file($cloverPath);

if ($xml === false) {
    fwrite(STDERR, "Unable to parse Clover report: {$cloverPath}\n");
    exit(1);
}

$metrics = $xml->xpath('/coverage/project/metrics')[0]
    ?? $xml->xpath('//project/metrics')[0]
    ?? null;

if ($metrics === null) {
    fwrite(STDERR, "Clover report is missing project metrics: {$cloverPath}\n");
    exit(1);
}

$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];

if ($statements === 0) {
    fwrite(STDERR, "Clover report has zero statements; refusing to pass.\n");
    exit(1);
}

$percent = round(($covered / $statements) * 100, 2);

if ($covered < $statements) {
    $uncovered = [];

    foreach ($xml->xpath('//file') ?: [] as $file) {
        $path = (string) $file['name'];

        foreach ($file->line as $line) {
            if ((string) $line['type'] !== 'stmt') {
                continue;
            }

            if ((int) $line['count'] > 0) {
                continue;
            }

            $uncovered[] = $path.':'.(string) $line['num'];
        }
    }

    fwrite(STDERR, "Line coverage is {$percent}% ({$covered}/{$statements}); required 100%.\n");

    if ($uncovered !== []) {
        fwrite(STDERR, "Uncovered statements:\n");

        foreach (array_slice($uncovered, 0, 50) as $entry) {
            fwrite(STDERR, "  - {$entry}\n");
        }

        if (count($uncovered) > 50) {
            fwrite(STDERR, '  … and '.(count($uncovered) - 50)." more\n");
        }
    }

    exit(1);
}

fwrite(STDOUT, "Line coverage OK: {$percent}% ({$covered}/{$statements})\n");
exit(0);
