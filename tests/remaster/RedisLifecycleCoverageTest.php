<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
require_once __DIR__.'/fixtures/lifecycle-service-environment.php';
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class RedisLifecycleCoverageTest extends TestCase
{
    public function testForgeRejectsMissingConfigurationAndUsesDefaultTimeout(): void
    {
        try{\Redis_Db::forge('missing-'.bin2hex(random_bytes(6)));self::fail('Missing configuration accepted');}catch(\RedisException $e){self::assertSame('Invalid instance name given.',$e->getMessage());}
        $configuration=LifecycleServiceEnvironment::redis();unset($configuration['timeout']);$client=new \Redis_Db($configuration);self::assertSame('PONG',$client->ping());
        \Config::load('db',true);$name='redis-lifecycle-'.bin2hex(random_bytes(6));\Config::set('db.redis.'.$name,LifecycleServiceEnvironment::redis());
        $instance=\Redis_Db::instance($name);self::assertSame($instance,\Redis_Db::instance($name));self::assertSame('PONG',$instance->ping());
        try{new \Redis_Db(['hostname'=>'127.0.0.1','port'=>1,'timeout'=>0.1]);self::fail('Unavailable transport accepted');}catch(\RedisException $e){self::assertNotSame('',$e->getMessage());}
    }
    public function testNestedErrorNullArraysUnknownRepliesAndTruncatedTerminator(): void
    {
        self::assertNull((new RedisLifecycleStreamProbe("*-1\r\n"))->parse());
        foreach (["*2\r\n:1\r\n*1\r\n-ERR nested failure\r\n"=>'nested failure',"?unknown\r\n"=>'Unknown response',"$1\r\na"=>'response terminator'] as $frame=>$message){
            try{(new RedisLifecycleStreamProbe($frame))->parse();self::fail('Invalid frame accepted');}catch(\RedisException $e){self::assertStringContainsString($message,$e->getMessage());}
        }
    }
    public function testFailedCommandWriteClosesTransportAndDoesNotReplayQueue(): void
    {
        require __DIR__.'/fixtures/redis-lifecycle-boundary.php';
        $client=new RedisLifecycleStreamProbe('+OK'.CRLF);$GLOBALS['redis_lifecycle_write_failure']=$client->stream();
        try{$client->ping();self::fail('Failed command write accepted');}catch(\RedisException $e){self::assertStringContainsString('write entire command',$e->getMessage());}
        finally{unset($GLOBALS['redis_lifecycle_write_failure']);}
        self::assertFalse(is_resource($client->stream()));
        try{$client->execute();self::fail('Closed client reused');}catch(\RedisException $e){self::assertStringContainsString('connection is closed',$e->getMessage());}
    }
    public function testPatternSubscriptionProcessesRepliesAndLogsProtocolErrors(): void
    {
        $pair=stream_socket_pair(STREAM_PF_UNIX,STREAM_SOCK_STREAM,STREAM_IPPROTO_IP);self::assertIsArray($pair);
        [$stream,$peer]=$pair;
        fwrite($peer,"-ERR subscription fixture\r\n*2\r\n+fixture\r\n:42\r\n");stream_socket_shutdown($peer,STREAM_SHUT_WR);
        $client=RedisLifecycleStreamProbe::fromStream($stream);$responses=[];
        $path=FUEL_TEST_TMP.'redis-subscription-logs/';mkdir($path);\Config::set('log_path',$path);\Config::set('log_threshold',\Fuel::L_ALL);
        $client->psubscribe('fixture.*',function($response)use(&$responses){$responses[]=$response;});
        self::assertSame([['fixture',42]],$responses);
        stream_set_blocking($peer,false);$command=stream_get_contents($peer);self::assertSame("*2\r\n$10\r\nPSUBSCRIBE\r\n$9\r\nfixture.*\r\n",$command);fclose($peer);
        $logs='';foreach(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path,\FilesystemIterator::SKIP_DOTS)) as $file)if($file->isFile())$logs.=file_get_contents($file->getPathname());
        self::assertStringContainsString('subscription fixture',$logs);
    }
    public function testPatternSubscriptionWriteFailureIsReported(): void
    {
        require __DIR__.'/fixtures/redis-lifecycle-boundary.php';$client=new RedisLifecycleStreamProbe('');$GLOBALS['redis_lifecycle_write_failure']=$client->stream();
        try{$client->psubscribe('fixture.*',fn()=>self::fail('No reply expected'));self::fail('Failed subscription write accepted');}catch(\RedisException $e){self::assertStringContainsString('write entire command',$e->getMessage());}
        finally{unset($GLOBALS['redis_lifecycle_write_failure']);}
    }
}
final class RedisLifecycleStreamProbe extends \Redis_Db
{
    public function __construct(string $frame){$this->connection=fopen('php://memory','r+');fwrite($this->connection,$frame);rewind($this->connection);}
    public static function fromStream($stream){$instance=new self('');fclose($instance->connection);$instance->connection=$stream;return $instance;}
    public function stream(){return $this->connection;}
    public function parse(){return $this->readResponse();}
}
