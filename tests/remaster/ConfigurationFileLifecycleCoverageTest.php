<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EmptyConfigurationCoverageFormat extends \Config_Json
{
    protected function export_format($contents) { return ''; }
}

final class ConfigurationFileLifecycleCoverageTest extends TestCase
{
    public static function formats(): iterable
    {
        yield ['Json', 'json']; yield ['Yml', 'yml']; yield ['Ini', 'ini'];
    }

    #[DataProvider('formats')]
    public function testFormatsSaveAndLoadRealFiles(string $format, string $extension): void
    {
        $dir = FUEL_TEST_TMP.'config-files-'.bin2hex(random_bytes(5));
        $path = $dir.'/nested/settings.'.$extension;
        $class = '\\Config_'.$format;
        $config = new $class($path);
        $value = ['name' => 'coverage', 'nested' => ['enabled' => true, 'value' => 17]];
        try {
            self::assertSame($path, $config->group());
            self::assertTrue($config->save($value));
            $loaded = $config->load();
            self::assertEquals($value, $loaded);
            self::assertEquals($value, $config->load(true, false));
            self::assertNotEmpty(file_get_contents($path));
        } finally { if (is_file($path)) { unlink($path); } if (is_dir($dir.'/nested')) { rmdir($dir.'/nested'); } if (is_dir($dir)) { rmdir($dir); } }
    }

    public function testJsonPathVariablesAndNestedNonStringValuesRoundTrip(): void
    {
        $path = FUEL_TEST_TMP.'config-path-'.bin2hex(random_bytes(5)).'.json';
        $config = new \Config_Json($path);
        $data = ['path' => APPPATH.'file', 'nested' => ['path' => COREPATH.'classes', 'number' => 5, 'flag' => false]];
        try { self::assertTrue($config->save($data)); self::assertSame($data, $config->load()); self::assertStringContainsString('%APPPATH%', file_get_contents($path)); }
        finally { if (is_file($path)) { unlink($path); } }
    }

    public function testMissingFilesAndUnknownNamespacesAreReported(): void
    {
        self::assertFalse((new \Config_Json('MissingCoverageNamespace::settings'))->save(['value' => 1]));
        self::assertFalse((new EmptyConfigurationCoverageFormat('unused'))->save([]));
        $this->expectException(\ConfigException::class);
        (new \Config_Json('missing-configuration-'.bin2hex(random_bytes(8))))->load();
    }

    public static function namespacePrefixes(): iterable { yield ['']; yield ['\\']; }

    #[DataProvider('namespacePrefixes')]
    public function testNamespacedConfigurationUsesItsRealRegisteredPath(string $prefix): void
    {
        $root = FUEL_TEST_TMP.'config-module-'.bin2hex(random_bytes(5)).'/';
        mkdir($root.'classes', 0777, true);
        $namespaces = new \ReflectionProperty(\Autoloader::class, 'namespaces');
        $previous = $namespaces->getValue();
        \Autoloader::add_namespace($prefix.'CoverageConfigurationModule', $root.'classes/');
        try {
            $config = new \Config_Json('CoverageConfigurationModule::settings');
            self::assertTrue($config->save(['value' => 'module']));
            self::assertFileExists($root.'config/settings.json');
            self::assertSame(['value' => 'module'], json_decode(file_get_contents($root.'config/settings.json'), true));
        } finally {
            $namespaces->setValue(null, $previous);
            if (is_file($root.'config/settings.json')) { unlink($root.'config/settings.json'); }
            if (is_dir($root.'config')) { rmdir($root.'config'); } rmdir($root.'classes'); rmdir($root);
        }
    }
}
