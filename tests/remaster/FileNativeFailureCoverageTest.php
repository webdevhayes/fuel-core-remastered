<?php
namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class FileNativeFailureCoverageTest extends TestCase
{
    protected function setUp(): void { require __DIR__.'/fixtures/file-native-boundaries.php'; }

    private function intercept(string $operation, callable $handler): void { \Fuel\Core\FileCoverageNativeBoundary::$handlers['Fuel\\Core\\'.$operation] = $handler; }

    public static function mkdirFailures(): iterable { yield ['false']; yield ['exception']; yield ['created-before-exception']; }

    #[DataProvider('mkdirFailures')]
    public function testDirectoryCreationHandlesNativeFailuresAndConcurrentCreation(string $failure): void
    {
        $path = FUEL_TEST_TMP.'directory';
        $this->intercept('mkdir', static function ($path) use ($failure) {
            if ($failure === 'false') { return false; }
            if ($failure === 'created-before-exception') { \mkdir($path); }
            throw new \PHPErrorException('mkdir(): filesystem failure');
        });
        self::assertSame($failure === 'created-before-exception', \File::create_dir(FUEL_TEST_TMP, 'directory'));
        self::assertSame($failure === 'created-before-exception', is_dir($path));
    }

    public static function chmodFailures(): iterable { foreach (['create_dir', 'copy'] as $operation) { foreach (['chmod(): Operation not permitted', 'unexpected native failure'] as $message) { yield [$operation, $message]; } } }

    #[DataProvider('chmodFailures')]
    public function testPermissionFailuresOnlySuppressTheDocumentedChmodError(string $operation, string $message): void
    {
        file_put_contents(FUEL_TEST_TMP.'source', 'original');
        $this->intercept('chmod', static function () use ($message) { throw new \PHPErrorException($message); });
        if (!str_starts_with($message, 'chmod():')) { $this->expectException(\PHPErrorException::class); }
        $result = $operation === 'copy' ? \File::copy(FUEL_TEST_TMP.'source', FUEL_TEST_TMP.'copy') : \File::create_dir(FUEL_TEST_TMP, 'directory');
        self::assertSame($operation !== 'copy', $result);
    }

    public static function renameFailures(): iterable { yield ['plain']; yield ['moved']; yield ['copied']; yield ['copied-chmod']; yield ['copied-other']; }

    #[DataProvider('renameFailures')]
    public function testRenameRecoversOnlyFromOwnershipErrorsAfterTheMove(string $failure): void
    {
        $source = FUEL_TEST_TMP.'source'; $target = FUEL_TEST_TMP.'target';
        file_put_contents($source, 'preserved');
        $this->intercept('rename', static function ($from, $to) use ($failure) {
            if ($failure === 'moved') { \rename($from, $to); }
            elseif (str_starts_with($failure, 'copied')) { \copy($from, $to); }
            throw new \PHPErrorException($failure === 'plain' ? 'unrelated filesystem error' : 'Operation not permitted');
        });
        if (in_array($failure, ['copied-chmod', 'copied-other'], true)) {
            $this->intercept('chmod', static function () use ($failure) { throw new \PHPErrorException($failure === 'copied-chmod' ? 'chmod(): Operation not permitted' : 'unrelated chmod error'); });
        }
        if (in_array($failure, ['plain', 'copied-other'], true)) { $this->expectException(\PHPErrorException::class); }
        self::assertTrue(\File::rename($source, $target));
        self::assertFileDoesNotExist($source); self::assertSame('preserved', file_get_contents($target));
    }

    public static function copyFailures(): iterable { yield ['copy']; yield ['copy_dir']; yield ['rename_dir']; }

    #[DataProvider('copyFailures')]
    public function testDirectoryOperationsReportPartialFailure(string $operation): void
    {
        mkdir(FUEL_TEST_TMP.'source'); file_put_contents(FUEL_TEST_TMP.'source/item', 'preserved');
        if ($operation === 'rename_dir') { $this->intercept('rename', static fn () => false); }
        else { $this->intercept('copy', static fn () => false); }
        if ($operation === 'copy') { self::assertFalse(\File::copy(FUEL_TEST_TMP.'source/item', FUEL_TEST_TMP.'target')); }
        else { $this->expectException(\FileAccessException::class); \File::$operation(FUEL_TEST_TMP.'source', FUEL_TEST_TMP.'target'); }
    }

    public function testDirectoryDeletionReportsARejectedNativeUnlink(): void
    {
        mkdir(FUEL_TEST_TMP.'directory'); file_put_contents(FUEL_TEST_TMP.'directory/item', 'preserved');
        $this->intercept('unlink', static fn () => false);
        $this->expectException(\FileAccessException::class);
        \File::delete_dir(FUEL_TEST_TMP.'directory');
    }

    public function testNonblockingLockTimeoutReportsTheNativeFailure(): void
    {
        $resource = fopen(FUEL_TEST_TMP.'locked', 'w+');
        $this->intercept('flock', static fn () => false);
        $clock = microtime(true);
        $this->intercept('microtime', static function () use (&$clock) { $clock += 6; return $clock; });
        $area = \File::forge(['basedir' => FUEL_TEST_TMP, 'use_locks' => true]);
        try { $this->expectException(\FileAccessException::class); \File::open_file($resource, LOCK_EX | LOCK_NB, $area); }
        finally { fclose($resource); }
    }

    public static function configurationChmodFailures(): iterable { yield ['chmod(): Operation not permitted']; yield ['unrelated filesystem failure']; }

    #[DataProvider('configurationChmodFailures')]
    public function testConfigurationSavePreservesChmodExceptionPolicy(string $message): void
    {
        $this->intercept('chmod', static function () use ($message) { throw new \PHPErrorException($message); });
        if (!str_starts_with($message, 'chmod():')) { $this->expectException(\PHPErrorException::class); }
        self::assertTrue((new \Config_Json(FUEL_TEST_TMP.'settings.json'))->save(['value' => 'saved']));
    }

    public static function unzipChmodFailures(): iterable { foreach (['nested/file.txt', 'file.txt'] as $entry) { foreach (['chmod(): not permitted', 'unexpected permission failure'] as $error) { yield [$entry, $error]; } } }

    #[DataProvider('unzipChmodFailures')]
    public function testUnzipPermissionFailuresPreserveTheDocumentedPolicy(string $entry, string $error): void
    {
        $path = FUEL_TEST_TMP.'permissions.zip'; $zip = new \ZipArchive(); $zip->open($path, \ZipArchive::CREATE); $zip->addFromString($entry, 'data'); $zip->close();
        mkdir(FUEL_TEST_TMP.'destination');
        $this->intercept('chmod', static function () use ($error) { throw new \PHPErrorException($error); });
        if (!str_starts_with($error, 'chmod():')) { $this->expectException(\PHPErrorException::class); }
        self::assertCount(1, (new \Unzip())->extract($path, FUEL_TEST_TMP.'destination'));
    }

    public function testUnzipReportsANativeOpenFailure(): void
    {
        $this->intercept('fopen', static fn () => false);
        $this->expectException(\FuelException::class);
        $this->expectExceptionMessage('Failed to load file');
        (new \Unzip())->extract(FUEL_TEST_TMP.'unavailable.zip', FUEL_TEST_TMP);
    }

    public function testFileSessionReportsANativeWriteOpenFailure(): void
    {
        $config = require COREPATH.'config/session.php';
        $config['driver'] = 'file'; $config['enable_cookie'] = false;
        $config['file']['path'] = FUEL_TEST_TMP;
        $session = new \Session_File($config); $session->start(); $session->set('data', 'must persist');
        $this->intercept('fopen', static fn () => false);
        try { $this->expectException(\FuelException::class); $session->close(); }
        finally { $session->close(false); }
    }
}
