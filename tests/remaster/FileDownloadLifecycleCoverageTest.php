<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use PHPUnit\Runner\CodeCoverage;
use SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData;

final class FileDownloadLifecycleCoverageTest extends TestCase
{
    public static function scenarios(): iterable { foreach (['attachment', 'inline', 'delete', 'missing'] as $scenario) { yield [$scenario]; } }

    #[DataProvider('scenarios')]
    public function testDownloadStreamsRealBytesAndAppliesDeletionPolicy(string $scenario): void
    {
        $path = FUEL_TEST_TMP.'download-'.bin2hex(random_bytes(6));
        $report = $path.'-report';
        $data = str_repeat('download bytes', 400);
        file_put_contents($path, $data);
        $active = CodeCoverage::instance()->isActive();
        $process = proc_open([PHP_BINARY, '-d', 'pcov.enabled=0', __DIR__.'/fixtures/file-download-lifecycle.php', COREPATH, $path, $report, $scenario, $active ? 'coverage' : 'plain'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $error);
        self::assertSame('', $error);
        $result = json_decode(file_get_contents($report.'.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($scenario === 'missing') { self::assertStringContainsString('could not be opened for download', $result['error']); }
        else { self::assertArrayNotHasKey('error', $result); self::assertSame($data, $output); }
        self::assertSame(!in_array($scenario, ['delete', 'missing'], true), $result['exists']);
        if ($active) {
            $raw = unserialize(file_get_contents($report.'.coverage'), ['allowed_classes' => false]);
            self::assertIsArray($raw);
            CodeCoverage::instance()->codeCoverage()->append(RawCodeCoverageData::fromLineCoverage($raw), self::class.'::'.__FUNCTION__.'-'.$scenario);
            unlink($report.'.coverage');
        }
        if (is_file($path)) { unlink($path); } unlink($report.'.json');
    }
}
