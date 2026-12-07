<?php
/** Require exact, non-empty line coverage from a PHPUnit Clover report. */

function checkCoverage(string $path): int
{
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, "Coverage report is missing or unreadable: {$path}\n");
        return 1;
    }

    $xml = file_get_contents($path);
    if ($xml === false || trim($xml) === '' || stripos($xml, '<!DOCTYPE') !== false) {
        fwrite(STDERR, "Coverage report is empty or contains a forbidden document type.\n");
        return 1;
    }

    $previous = libxml_use_internal_errors(true);
    try {
        $report = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        if ($report === false || $report->getName() !== 'coverage'
            || count($report->project) !== 1 || count($report->project->metrics) !== 1) {
            fwrite(STDERR, "Coverage report must contain one project and its aggregate metrics.\n");
            return 1;
        }
        $metrics = $report->project->metrics;
        $counts = [];
        foreach (['statements', 'coveredstatements'] as $attribute) {
            $value = (string) $metrics[$attribute];
            if (!preg_match('/^(0|[1-9][0-9]*)$/D', $value)
                || filter_var($value, FILTER_VALIDATE_INT) === false) {
                fwrite(STDERR, "Invalid coverage count: {$attribute}\n");
                return 1;
            }
            $counts[$attribute] = (int) $value;
        }
        $total = $counts['statements'];
        $covered = $counts['coveredstatements'];
        if ($total === 0 || $covered > $total) {
            fwrite(STDERR, "Coverage metrics must describe a non-empty source with valid counts.\n");
            return 1;
        }
        printf("Line coverage: %d/%d (%.6f%%); required: exactly 100%%\n", $covered, $total, 100 * $covered / $total);
        return $covered === $total ? 0 : 1;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }
}

exit(checkCoverage($argv[1] ?? 'coverage/clover.xml'));
