<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

final class NativeSessionHandlerCoverageTest extends TestCase
{
    public static function handlers(): iterable
    {
        foreach (['legacy', 'typed84', 'typed86'] as $handler) { yield [$handler]; }
    }

    #[DataProvider('handlers')]
    public function testNativeHandlersSynchronizeRealSessionData(string $handler): void
    {
        $coverage = FUEL_TEST_TMP.'native-session-'.bin2hex(random_bytes(6));
        $active = CodeCoverage::instance()->isActive();
        $process = proc_open([PHP_BINARY, '-d', 'pcov.enabled=0', '-d', 'display_errors=stderr',
            '-d', 'disable_functions=session_set_save_handler', __DIR__.'/fixtures/native-session-coverage.php',
            $handler, $coverage, $active ? 'coverage' : 'plain'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('', $errors);
        self::assertSame(['open' => true, 'read' => '', 'write' => true, 'close' => true,
            'data' => ['keep' => 'after'], 'valid_sid' => true, 'gc' => true, 'destroy' => true],
            json_decode($output, true, 512, JSON_THROW_ON_ERROR));
        if ($active) {
            try {
                $raw = unserialize(file_get_contents($coverage), ['allowed_classes' => false]);
                self::assertIsArray($raw);
                CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw), self::class.'::'.$handler);
            } finally { unlink($coverage); }
        }
    }
}
