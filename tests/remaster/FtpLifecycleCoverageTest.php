<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;
use Fuel\Core\FtpLifecycleBoundary as Boundary;

require_once __DIR__.'/fixtures/network_capability_lifecycle_assertions.php';

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FtpLifecycleCoverageTest extends TestCase
{
    use NetworkCapabilityLifecycleAssertions;
    protected function setUp(): void { require __DIR__.'/fixtures/ftp_lifecycle_boundary.php'; }
    private function ftp(bool $debug=false,bool $ssl=false): \Fuel\Core\Ftp
    {
        return \Ftp::forge(['hostname'=>'ftp://example.test','username'=>'user','password'=>'secret','port'=>'2121','timeout'=>'15','debug'=>$debug,'ssl_mode'=>$ssl]);
    }
    private function calls(string $name): array { return array_values(array_map(static fn($call)=>$call[1],array_filter(Boundary::$calls,static fn($call)=>$call[0]===$name))); }
    public function testConnectionConfigurationAndPassiveLogin(): void
    {
        $ftp=$this->ftp();
        self::assertSame([['example.test',2121,15]],$this->calls('ftp_connect'));
        self::assertSame([['user','secret']],$this->calls('ftp_login'));
        self::assertSame([[true]],$this->calls('ftp_pasv'));
        self::assertTrue(\Ftp::$initialized);
        $ftp->close();
        self::assertCount(1,$this->calls('ftp_close'));
        $ssl=$this->ftp(false,true);
        self::assertSame([['example.test',2121,15]],$this->calls('ftp_ssl_connect'));
        self::assertInstanceOf(\Fuel\Core\Ftp::class,$ssl);
        $plain=\Ftp::forge(['passive'=>false]);
        self::assertInstanceOf(\Fuel\Core\Ftp::class,$plain);
        self::assertCount(2,$this->calls('ftp_pasv'));
    }
    public function testNamedConfigurationAndMissingGroup(): void
    {
        \Config::load('ftp',true);
        \Config::set('ftp.lifecycle',['hostname'=>'named.example.test']);
        $ftp=\Ftp::forge('lifecycle');
        self::assertSame([['named.example.test',21,90]],$this->calls('ftp_connect'));
        $this->expectException(\UnexpectedValueException::class);
        \Ftp::forge('missing-lifecycle-group');
    }
    public function testFileLifecycleSendsModesPermissionsAndActualBytes(): void
    {
        $ftp=$this->ftp();
        $source=FUEL_TEST_TMP.'tmp/ftp-source.txt'; file_put_contents($source,'uploaded content');
        self::assertTrue($ftp->mkdir('/data',0750));
        self::assertTrue($ftp->change_dir('/data'));
        self::assertTrue($ftp->upload($source,'/data/file.txt','auto',0640));
        self::assertSame('uploaded content',Boundary::$files['/data/file.txt']);
        self::assertSame([['/data/file.txt',$source,FTP_ASCII]],$this->calls('ftp_put'));
        self::assertSame([[0750,'/data'],[0640,'/data/file.txt']],$this->calls('ftp_chmod'));
        $destination=FUEL_TEST_TMP.'tmp/ftp-destination.txt';
        self::assertTrue($ftp->download('/data/file.txt',$destination,'ascii'));
        self::assertSame('uploaded content',file_get_contents($destination));
        self::assertTrue($ftp->rename('/data/file.txt','/data/renamed.txt'));
        self::assertTrue($ftp->move('/data/renamed.txt','/data/moved.txt'));
        self::assertArrayNotHasKey('/data/file.txt',Boundary::$files);
        self::assertSame('uploaded content',Boundary::$files['/data/moved.txt']);
        Boundary::$lists['/data']=['/data/moved.txt'];
        self::assertSame(['/data/moved.txt'],$ftp->list_files('/data'));
        self::assertTrue($ftp->delete_file('/data/moved.txt'));
        self::assertArrayNotHasKey('/data/moved.txt',Boundary::$files);
    }
    public function testAutomaticDownloadChoosesAsciiForTextExtension(): void
    {
        $ftp=$this->ftp();
        Boundary::$files['/remote/file.txt']='text';
        $destination=FUEL_TEST_TMP.'tmp/ftp-auto.txt';
        self::assertTrue($ftp->download('/remote/file.txt',$destination));
        self::assertSame([[$destination,'/remote/file.txt',FTP_ASCII]],$this->calls('ftp_get'));
    }
    public function testBinaryUploadAndDownloadUseBinaryTransfer(): void
    {
        $ftp=$this->ftp();
        $source=FUEL_TEST_TMP.'tmp/ftp-source.png'; file_put_contents($source,"\0binary");
        self::assertTrue($ftp->upload($source,'/binary.png'));
        self::assertSame(FTP_BINARY,$this->calls('ftp_put')[0][2]);
        self::assertTrue($ftp->download('/binary.png',FUEL_TEST_TMP.'tmp/ftp-copy.png'));
        self::assertSame(FTP_BINARY,$this->calls('ftp_get')[0][2]);
    }
    #[DataProvider('disconnectedOperations')]
    public function testDisconnectedOperationsReturnFalse(string $method,array $arguments): void
    {
        $ftp=\Ftp::forge([],false);
        self::assertFalse($ftp->$method(...$arguments));
        self::assertSame([],Boundary::$calls);
    }
    public static function disconnectedOperations(): array
    {
        return [['change_dir',['/path']],['mkdir',['/path']],['upload',['source','target']],['download',['source','target']],['rename',['source','target']],['delete_file',['target']],['delete_dir',['target']],['chmod',['target',0600]],['list_files',[]],['mirror',['source','target']],['close',[]]];
    }
    #[DataProvider('connectionFailures')]
    public function testConnectionAndLoginFailuresRespectDebugging(string $failure,bool $debug): void
    {
        Boundary::$fail=[$failure];
        if($debug) { $this->expectException(\Fuel\Core\FtpConnectionException::class); }
        $ftp=\Ftp::forge(['debug'=>$debug],false);
        try {
            $result=$ftp->connect();
            if($failure==='ftp_connect') { self::assertFalse($result); }
            else { self::assertSame($ftp,$result); }
        } finally { (new \ReflectionProperty($ftp,'_debug'))->setValue($ftp,false); }
    }
    public static function connectionFailures(): array { return [['ftp_connect',false],['ftp_connect',true],['ftp_login',false],['ftp_login',true]]; }
    #[DataProvider('operationFailures')]
    public function testFailedServerOperationsReturnFalseOrThrow(string $method,array $arguments,string $function,bool $debug): void
    {
        $ftp=$this->ftp($debug);
        $source=FUEL_TEST_TMP.'tmp/ftp-failure.txt'; file_put_contents($source,'source');
        $arguments=array_map(static fn($value)=>$value==='SOURCE'?$source:$value,$arguments);
        Boundary::$fail=[$function];
        if($debug) { $this->expectException(\Fuel\Core\FtpFileAccessException::class); }
        self::assertFalse($ftp->$method(...$arguments));
    }
    public static function operationFailures(): array
    {
        $cases=[];
        foreach([['change_dir',['/missing'],'ftp_chdir'],['mkdir',['/missing'],'ftp_mkdir'],['upload',['SOURCE','/remote'],'ftp_put'],['download',['/remote','/local'],'ftp_get'],['rename',['/old','/new'],'ftp_rename'],['move',['/old','/new'],'ftp_rename'],['delete_file',['/remote'],'ftp_delete'],['delete_dir',['/remote'],'ftp_rmdir'],['chmod',['/remote',0600],'ftp_chmod']] as $case) { foreach([false,true] as $debug) { $cases[]=array_merge($case,[$debug]); } } return $cases;
    }
    public function testUploadRequiresLocalSourceAndDebugRequiresValidConnection(): void
    {
        $ftp=$this->ftp();
        try { $ftp->upload(FUEL_TEST_TMP.'tmp/missing-source','/remote'); self::fail('Missing source must fail.'); }
        catch(\Fuel\Core\FtpFileAccessException $error) { self::assertSame('No source file',$error->getMessage()); }
        self::assertFalse($ftp->change_dir(''));
        $invalid=\Ftp::forge(['debug'=>true],false);
        try { $invalid->list_files(); self::fail('Invalid connection must fail.'); }
        catch(\InvalidArgumentException $error) { self::assertSame('Invalid connection',$error->getMessage()); }
        finally { (new \ReflectionProperty($invalid,'_debug'))->setValue($invalid,false); }
    }
    public function testRecursiveDeletionSkipsDotDirectories(): void
    {
        $ftp=$this->ftp();
        foreach(['/tree/sub','/tree/.','/tree/..'] as $directory) { Boundary::$directories[$directory]=true; }
        Boundary::$lists['/tree/']=['/tree/file','/tree/sub','/tree/.','/tree/..'];
        self::assertTrue($ftp->delete_dir('/tree'));
        self::assertSame([['/tree/sub/'],['/tree/']],$this->calls('ftp_rmdir'));
    }
    public function testMirrorCreatesRemoteDirectoriesAndUploadsVisibleFiles(): void
    {
        $ftp=$this->ftp();
        $root=FUEL_TEST_TMP.'tmp/ftp-mirror/'; mkdir($root.'nested',0700,true);
        file_put_contents($root.'visible.txt','root'); file_put_contents($root.'.hidden','hidden'); file_put_contents($root.'nested/image.png','nested');
        self::assertTrue($ftp->mirror($root,'/mirror/'));
        self::assertSame('root',Boundary::$files['/mirror/visible.txt']);
        self::assertSame('nested',Boundary::$files['/mirror/nested/image.png']);
        self::assertArrayNotHasKey('/mirror/.hidden',Boundary::$files);
        self::assertFalse($ftp->mirror($root.'missing/','/missing/'));
        Boundary::$fail=['ftp_mkdir'];
        self::assertFalse($ftp->mirror($root,'/cannot-create/'));
    }
    public function testMissingOptionalFtpFunctionsAreReportedInRealChildRuntime(): void
    {
        $this->assertNetworkCapabilityRuntime('ftp-missing','ftp_ssl_connect,ftp_chmod',[
            'ssl_available'=>false,'chmod_available'=>false,
            'ssl_exception'=>'RuntimeException','ssl_message'=>'ftp_ssl_connect() function is missing.',
            'chmod_result'=>false,'chmod_exception'=>'Fuel\Core\FtpFileAccessException','chmod_message'=>'CHMOD function does not exist',
        ]);
    }}
