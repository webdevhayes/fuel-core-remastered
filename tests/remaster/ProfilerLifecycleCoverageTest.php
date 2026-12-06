<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class ProfilerLifecycleCoverageTest extends TestCase
{
    public function testProfilerLogsQueriesConsoleMemoryAndApplicationTotals(): void
    {
        $properties=[];
        foreach (['profiler','query'] as $key) $properties[$key]=(new \ReflectionProperty(\Profiler::class,$key))->getValue();
        $configItems=(new \ReflectionProperty(\Config::class,'items'))->getValue();
        $configCache=(new \ReflectionProperty(\Config::class,'itemcache'))->getValue();
        $profiling=\Fuel::$profiling; $logs=$GLOBALS['pqp_logs']??null; $hadLogs=array_key_exists('pqp_logs',$GLOBALS);
        try {
            \Profiler::reset(); self::assertSame('',\Profiler::output(true));
            self::assertNull(\Profiler::start('disabled','SELECT 1')); \Profiler::stop('disabled');
            \Profiler::mark('disabled'); \Profiler::mark_memory(); \Profiler::console('disabled');
            unset($GLOBALS['pqp_logs']); \Profiler::init();
            $profiler=(new \ReflectionProperty(\Profiler::class,'profiler'))->getValue();
            \Profiler::init(); self::assertSame($profiler,(new \ReflectionProperty(\Profiler::class,'profiler'))->getValue());
            self::assertTrue(\Fuel::$profiling);
            \Profiler::mark('Lifecycle checkpoint'); \Profiler::mark_memory(['value'=>123],'Lifecycle memory');
            \Profiler::console('Lifecycle console');
            $stack=[['file'=>__FILE__,'line'=>__LINE__]];
            self::assertTrue(\Profiler::start('isolated','SELECT "<tag>"',$stack)); \Profiler::stop('query');
            self::assertSame(1,$profiler->queryCount); self::assertCount(1,$profiler->queries);
            self::assertSame('SELECT &quot;&lt;tag&gt;&quot;',$profiler->queries[0]['sql']);
            self::assertSame($stack,$profiler->queries[0]['stacktrace']); self::assertSame('isolated',$profiler->queries[0]['dbname']);
            self::assertGreaterThanOrEqual(0,$profiler->queries[0]['time']);
            $console=\Console::getLogs(); self::assertSame(2,$console['speedCount']); self::assertSame(1,$console['memoryCount']); self::assertSame(1,$console['logCount']);
            self::assertSame('Lifecycle console',end($console['console'])['data']);
            \Config::set('db.isolated',['type'=>'pdo','connection'=>['dsn'=>'sqlite::memory:']]);
            $output=\Profiler::output(true); self::assertSame(1,$output['queryTotals']['count']);
            self::assertSame('isolated',$output['queries'][0]['dbname']);
            self::assertStringContainsString('Lifecycle console',serialize($output));
            \Profiler::delete(); self::assertNull((new \ReflectionProperty(\Profiler::class,'query'))->getValue());
            [$time,$memory]=\Profiler::app_total(); self::assertGreaterThanOrEqual(0,$time); self::assertGreaterThanOrEqual(0,$memory);
            \Profiler::reset(); self::assertSame('',\Profiler::output());
        } finally {
            foreach ($properties as $key=>$value) (new \ReflectionProperty(\Profiler::class,$key))->setValue(null,$value);
            (new \ReflectionProperty(\Config::class,'items'))->setValue(null,$configItems);
            (new \ReflectionProperty(\Config::class,'itemcache'))->setValue(null,$configCache);
            \Fuel::$profiling=$profiling;
            if ($hadLogs) $GLOBALS['pqp_logs']=$logs; else unset($GLOBALS['pqp_logs']);
        }
    }
}
