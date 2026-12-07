<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CoverageGateTest extends TestCase
{
    public static function reports(): iterable
    {
        yield 'complete' => ['<coverage><project><metrics statements="10" coveredstatements="10"/></project></coverage>', 0];
        yield 'one missing despite rounding to 100' => ['<coverage><project><metrics statements="100000" coveredstatements="99999"/></project></coverage>', 1];
        yield 'empty source' => ['<coverage><project><metrics statements="0" coveredstatements="0"/></project></coverage>', 1];
        yield 'impossible count' => ['<coverage><project><metrics statements="1" coveredstatements="2"/></project></coverage>', 1];
        yield 'missing metrics' => ['<coverage><project/></coverage>', 1];
        yield 'missing count' => ['<coverage><project><metrics statements="10"/></project></coverage>', 1];
        yield 'invalid count' => ['<coverage><project><metrics statements="10x" coveredstatements="10"/></project></coverage>', 1];
        yield 'overflow count' => ['<coverage><project><metrics statements="9999999999999999999999999" coveredstatements="9999999999999999999999999"/></project></coverage>', 1];
        yield 'negative count' => ['<coverage><project><metrics statements="-1" coveredstatements="-1"/></project></coverage>', 1];
        yield 'duplicate project' => ['<coverage><project><metrics statements="1" coveredstatements="1"/></project><project><metrics statements="1" coveredstatements="0"/></project></coverage>', 1];
        yield 'duplicate metrics' => ['<coverage><project><metrics statements="1" coveredstatements="1"/><metrics statements="1" coveredstatements="0"/></project></coverage>', 1];
        yield 'document type' => ['<!DOCTYPE coverage [<!ENTITY total "10">]><coverage><project><metrics statements="&total;" coveredstatements="10"/></project></coverage>', 1];
        yield 'malformed XML' => ['<coverage>', 1];
        yield 'empty report' => ['', 1];
    }

    #[DataProvider('reports')]
    public function testReportMustProveExactFullCoverage(string $xml, int $expected): void
    {
        $report = tempnam(sys_get_temp_dir(), 'fuel-clover-');
        try {
            file_put_contents($report, $xml);
            $this->assertGateExit($report, $expected);
        } finally {
            unlink($report);
        }
    }

    public function testMissingReportFails(): void
    {
        $this->assertGateExit(__DIR__.'/missing-clover.xml', 1);
    }

    private function assertGateExit(string $report, int $expected): void
    {
        $pipes = [];
        $gate = getenv('FUEL_COVERAGE_GATE') ?: COREPATH.'scripts/check-coverage.php';
        self::assertFileExists($gate);
        $process = proc_open([PHP_BINARY, $gate, $report],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]).stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame($expected, proc_close($process), $output);
    }
}
