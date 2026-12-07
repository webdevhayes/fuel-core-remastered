<?php
use PHPUnit\Framework\TestCase;
class CoverageUnavailablePsrPool extends Psr_Cache
{
    protected function cache($key){throw new Psr_Cache_Exception('Application disabled this backend');}
}
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class LogPsrBoundaryCoverageTest extends TestCase
{
    public function testMissingLogDirectoryDisablesLoggingAndExplainsTheConfiguredPath(): void
    {
        class_exists('Log');$missing=FUEL_TEST_TMP.'missing-log-directory/';Config::set('log_path',$missing);Config::set('log_threshold',Fuel::L_ALL);
        try{Log::initialize();self::fail('A missing log directory must fail explicitly');}
        catch(FuelException $error){self::assertStringContainsString($missing,$error->getMessage());self::assertSame(Fuel::L_NONE,Config::get('log_threshold'));}
    }
    public function testLegacyAndStructuredLoggingThresholdsProfilesAndFileNames(): void
    {
        Config::set('log_threshold',Fuel::L_ALL);$logger=Log::instance();$handler=new Monolog\Handler\TestHandler();$logger->pushHandler($handler);
        Config::set('log_file','coverage/log.txt');Log::initialize();self::assertStringEndsWith('/coverage/pre-log-post.txt',Log::logfile('pre-','-post'));
        import('phpquickprofiler/console','vendor');Config::set('profiling',true);
        self::assertTrue(Log::info('info'));self::assertTrue(Log::debug('debug','context'));self::assertTrue(Log::log(300,'structured',['id'=>1]));
        self::assertTrue(Log::write(1,'legacy error'));self::assertTrue(Log::write('unmapped','notice fallback'));
        self::assertSame([200,100,300,400,250],array_map(static fn($record)=>$record['level'],$handler->getRecords()));
        Config::set('log_threshold',[400]);self::assertFalse(Log::log(200,'filtered'));self::assertFalse(Log::write(300,'filtered'));
        $this->expectException(FuelException::class);Log::write(999,'invalid level');
    }
    public function testLogInitializationReportsAnUnopenableFileAndDisablesLogging(): void
    {
        class_exists('Log');Config::set('log_file','.');Config::set('log_threshold',Fuel::L_ALL);
        set_error_handler(static function($level,$message,$file,$line){throw new PhpErrorException($message,0,$level,$file,$line);});
        try{Log::initialize();self::fail('Opening a directory as a log file must fail');}
        catch(FuelException $error){self::assertStringContainsString('Unable to access the log file',$error->getMessage());self::assertSame(Fuel::L_NONE,Config::get('log_threshold'));}
        finally{restore_error_handler();}
    }
    public function testPsrLoggerRejectsInvalidChannelsMessagesAndNamedNonMonologBackends(): void
    {
        foreach([['',new Psr\Log\NullLogger()],['named',new Psr\Log\NullLogger()]] as [$channel,$backend]){
            try{new Psr_Logger($channel,$backend);self::fail('Unsupported channel must fail');}
            catch(Psr\Log\InvalidArgumentException $error){self::assertStringContainsString($channel===''?'non-empty':'Monolog',$error->getMessage());}
        }
        $logger=new Psr_Logger(null,new Psr\Log\NullLogger());$this->expectException(TypeError::class);$logger->log('info',new stdClass());
    }
    public function testPsrCacheRejectsCorruptEnvelopesOverflowAndNonIterableOperations(): void
    {
        $namespace='coverage-corrupt';$key='key';$pool=new Psr_Cache($namespace,['driver'=>'file']);
        $physical='psr16v1.'.hash('sha256',$namespace).'.'.hash('sha256',$key);Cache::forge($physical,['driver'=>'file'])->set(['other'=>'invalid']);
        try{$pool->get($key);self::fail('Corrupt envelopes must not be mistaken for misses');}
        catch(Psr\SimpleCache\CacheException $error){self::assertInstanceOf(UnexpectedValueException::class,$error->getPrevious());}
        $pool->clear();
        foreach(['namespace','values','keys','ttl'] as $invalid){
            try{match($invalid){'namespace'=>new Psr_Cache(''),'values'=>$pool->setMultiple(false),'keys'=>$pool->getMultiple(false),'ttl'=>$pool->set('key','value',PHP_INT_MAX)};self::fail('Invalid cache input must fail');}
            catch(Psr\SimpleCache\InvalidArgumentException $error){self::assertNotSame('',$error->getMessage());}
        }
        $unavailable=new CoverageUnavailablePsrPool();$this->expectException(Psr_Cache_Exception::class);$this->expectExceptionMessage('Application disabled this backend');$unavailable->get('key');
    }
}
