<?php
namespace Fuel\Core\Tests\Remaster;
trait NetworkCapabilityLifecycleAssertions
{
    private function assertNetworkCapabilityRuntime(string $scenario,string $disabled,array $expected): void
    {
        $coverage=FUEL_TEST_TMP.'tmp/network-child-coverage-'.bin2hex(random_bytes(6));
        $active=\PHPUnit\Runner\CodeCoverage::instance()->isActive();
        $process=proc_open([PHP_BINARY,'-d','pcov.enabled=0','-d','display_errors=stderr','-d','disable_functions='.$disabled,
            __DIR__.'/network_capability_lifecycle_coverage.php',COREPATH,$coverage,$scenario,$active?'coverage':'plain'],
            [1=>['pipe','w'],2=>['pipe','w']],$pipes);
        self::assertIsResource($process);
        $output=stream_get_contents($pipes[1]); $errors=stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        self::assertSame(0,proc_close($process),$errors);
        self::assertSame('',$errors,'Optional transport capability failures must not emit warnings or deprecations.');
        self::assertSame($expected,json_decode($output,true,512,JSON_THROW_ON_ERROR));
        if($active) {
            try {
                $raw=unserialize(file_get_contents($coverage),['allowed_classes'=>false]);
                self::assertIsArray($raw);
                \PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(
                    \SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__.'#'.$scenario);
            } finally { unlink($coverage); }
        }
    }
}
