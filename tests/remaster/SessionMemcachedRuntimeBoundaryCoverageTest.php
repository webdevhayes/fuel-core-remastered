<?php
use PHPUnit\Framework\TestCase;
final class SessionMemcachedRuntimeBoundaryCoverageTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('runtimeModes')]
    public function testUnavailableMemcachedRuntimeFailsBeforeSessionOrConfigurationUse(string $mode): void
    {
        $active=PHPUnit\Runner\CodeCoverage::instance()->isActive();$coverage=FUEL_TEST_TMP.'tmp/memcached-runtime-'.bin2hex(random_bytes(6));
        $command=[PHP_BINARY];
        if($mode==='missing'){
            // A real clean PHP runtime excludes Memcached, while retaining the
            // framework bootstrap's required multibyte support.
            $command=array_merge($command,['-n','-d','extension=mbstring']);
            if($active){$modules=glob(ini_get('extension_dir').'/*xdebug*.'.PHP_SHLIB_SUFFIX);self::assertNotEmpty($modules);$command=array_merge($command,['-d','zend_extension='.$modules[0]]);}
        }
        $command=array_merge($command,['-d','pcov.enabled=0','-d','display_errors=stderr',__DIR__.'/fixtures/session_memcached_runtime_boundary.php',$mode,$coverage,$active?'coverage':'plain']);
        $process=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes);self::assertIsResource($process);
        $output=stream_get_contents($pipes[1]);$errors=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($process),$errors);self::assertSame('',$errors);
        $result=json_decode($output,true,512,JSON_THROW_ON_ERROR);self::assertSame($mode!=='missing',$result['extension_available']);
        self::assertSame('Fuel\\Core\\FuelException',$result['session_exception']);self::assertSame('Fuel\\Core\\FuelException',$result['config_exception']);self::assertSame('init',$result['session_state']);
        $reason=$mode==='missing'?"your PHP installation doesn't have the Memcached extension loaded.":'there is no connection possible. Check your configuration.';
        self::assertSame('Memcached sessions are configured, but '.$reason,$result['session_message']);
        self::assertSame('Memcached config storage is required, but '.$reason,$result['config_message']);
        if($active){try{$raw=unserialize(file_get_contents($coverage),['allowed_classes'=>false]);self::assertIsArray($raw);PHPUnit\Runner\CodeCoverage::instance()->codeCoverage()->append(SebastianBergmann\CodeCoverage\Data\RawCodeCoverageData::fromLineCoverage($raw),self::class.'::'.__FUNCTION__.'#'.$mode);}finally{unlink($coverage);}}
    }
    public static function runtimeModes(): array {return [['missing'],['disconnected']];}
}
