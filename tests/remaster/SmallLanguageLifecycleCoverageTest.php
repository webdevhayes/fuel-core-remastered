<?php
namespace Fuel\Core\Tests\Remaster;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SmallLanguageLifecycleCoverageTest extends TestCase
{
    public function testOpcodeInvalidationUsesRealRelativeAbsoluteAndModuleSavedFiles():void
    {
        require __DIR__.'/fixtures/small_language_opcode_boundary.php';$cwd=getcwd();chdir(FUEL_TEST_TMP.'tmp');
        try {
            mkdir('relative/lang/en',0700,true);mkdir('module/classes',0700,true);mkdir('module/lang/en',0700,true);
            (new \ReflectionProperty(\Finder::class,'instance'))->setValue(null,\Finder::forge(['relative/']));\Autoloader::add_namespace('\SmallLanguageModule','module/classes/');
            foreach([['relative/lang/en/plain.php','en/plain'],['module/lang/en/module.php','SmallLanguageModule::en/module'],[FUEL_TEST_TMP.'tmp/absolute.php',FUEL_TEST_TMP.'tmp/absolute.php']] as [$path,$identifier]){
                file_put_contents($path,'<?php return [];');$driver=new \Lang_Php($path,['en']);self::assertTrue($driver->save($identifier,['value'=>'saved']));self::assertSame(['value'=>'saved'],require $path);
                self::assertContains(['opcache',$path,true],\Fuel\Core\SmallLanguageOpcodeBoundary::$calls);self::assertContains(['apc',$path],\Fuel\Core\SmallLanguageOpcodeBoundary::$calls);
            }
            self::assertFalse((new \Lang_Php())->save('MissingSmallLanguageModule::en/missing.php',['key'=>'value']));
        }finally{chdir($cwd);}
    }
    public function testYamlExportLoadsItsExternalParserOnFirstUse():void
    {
        self::assertFalse(function_exists('spyc_load'));$path=FUEL_TEST_TMP.'tmp/small-language.yml';$driver=new \Lang_Yml($path,['en']);self::assertTrue($driver->save($path,['path'=>APPPATH.'images/logo.png','nested'=>['number'=>4]]));self::assertTrue(function_exists('spyc_load'));self::assertSame(['path'=>APPPATH.'images/logo.png','nested'=>['number'=>4]],$driver->load(true));
    }
}