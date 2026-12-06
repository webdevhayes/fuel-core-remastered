<?php
use PHPUnit\Framework\TestCase;
#[\PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses]
#[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
final class ConfigFacadeLifecycleCoverageTest extends TestCase
{
    public function testExistingDriverObjectsAndRepeatedUngroupedLoadsKeepTheirContracts(): void
    {
        $path=FUEL_TEST_TMP.'facade-driver.php';file_put_contents($path,'<?php return ["value"=>"from file"];');
        $driver=new Config_Php($path);self::assertSame(['value'=>'from file'],Config::load($driver,'coverage.driver'));
        self::assertSame('from file',Config::get('coverage.driver.value'));
        self::assertSame(['value'=>'from file'],Config::load($path));self::assertFalse(Config::load($path));
    }
    public function testRelativeSaveWritesTheSelectedRealFileAndMissingGroupsReturnFalse(): void
    {
        $root=FUEL_TEST_TMP.'facade-save/';mkdir($root.'config',0700,true);$path=$root.'config/coverage_facade.php';file_put_contents($path,'<?php return ["old"=>true];');Finder::instance()->add_path($root,-1);
        self::assertFalse(Config::save('coverage_missing_group.php','no_such_group'));
        self::assertTrue(Config::save('coverage_facade.php',['updated'=>true]));self::assertSame(['updated'=>true],require $path);
        $this->expectException(FuelException::class);Config::save('coverage_facade.unsupported',['updated'=>true]);
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidLoads')]
    public function testInvalidLoadArgumentsFailExplicitly($argument,string $message): void
    {
        $this->expectException(FuelException::class);$this->expectExceptionMessage($message);Config::load($argument);
    }
    public static function invalidLoads(): array {return [[null,'No valid config file'],[new stdClass(),'Invalid config file'],['coverage.unsupported','Invalid config type']];}
    public function testBulkMutationAndRootReplacementInvalidateTheCachedPaths(): void
    {
        Config::set('coverage_facade',['nested'=>['value'=>'old'],'keep'=>'value']);self::assertSame('old',Config::get('coverage_facade.nested.value'));
        Config::set(['coverage_facade.nested.value'=>'new','coverage_facade.keep'=>'updated'],null);
        self::assertSame('new',Config::get('coverage_facade.nested.value'));self::assertSame('updated',Config::get('coverage_facade.keep'));
        $all=Config::$items;$all['coverage_facade']=['replacement'=>true];Config::set(null,$all);
        self::assertSame(['replacement'=>true],Config::get('coverage_facade'));self::assertSame('missing',Config::get('coverage_facade.nested.value','missing'));
    }
    public function testConfiguredFileAreasAreInitializedAndEnforceTheirRealBaseDirectory(): void
    {
        Config::set('file.areas.coverage_facade',['basedir'=>FUEL_TEST_TMP,'url'=>'/fixture/']);File::_init();
        self::assertInstanceOf(File_Area::class,File::instance('coverage_facade'));
        self::assertSame(FUEL_TEST_TMP.'logs',File::instance('coverage_facade')->get_path('logs'));
        $this->expectException(OutsideAreaException::class);File::instance('coverage_facade')->get_handler('../');
    }
}
