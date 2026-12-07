<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\TestCase;

class FileCoverageCustomHandler extends \File_Handler_File { public function readonly(): bool { return $this->readonly; } }
class DirectoryCoverageContents extends \File_Handler_Directory { public function entries(): array { return $this->content; } }

final class FileAreaLifecycleCoverageTest extends TestCase
{
    private string $directory;
    private \Fuel\Core\File_Area $area;

    protected function setUp(): void
    {
        $this->directory = FUEL_TEST_TMP.'file-area-'.bin2hex(random_bytes(6));
        mkdir($this->directory, 0700);
        $this->area = \File::forge(['basedir' => $this->directory, 'url' => 'https://files.example.test/', 'use_locks' => true]);
    }

    protected function tearDown(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->directory);
    }

    public function testCreateUpdateAppendAndInspectFile(): void
    {
        self::assertTrue($this->area->create('.', 'sample.txt', 'alpha'));
        self::assertTrue(\File::exists('sample.txt', $this->area));
        self::assertSame('alpha', $this->area->read('sample.txt', true));
        self::assertTrue($this->area->update('.', 'sample.txt', 'beta'));
        self::assertTrue(\File::append('.', 'sample.txt', '-tail', $this->area));
        clearstatcache();
        self::assertSame('beta-tail', $this->area->read('sample.txt', true));
        self::assertSame(9, $this->area->get_size('sample.txt'));
        self::assertSame(filemtime($this->directory.'/sample.txt'), $this->area->get_time('sample.txt', 'modified'));
        self::assertSame(filectime($this->directory.'/sample.txt'), $this->area->get_time('sample.txt', 'created'));
        self::assertSame(substr(sprintf('%o', fileperms($this->directory.'/sample.txt')), -4), $this->area->get_permissions('sample.txt'));
        $info = \File::file_info('sample.txt', $this->area);
        self::assertSame('sample.txt', $info['basename']);
        self::assertSame('txt', $info['extension']);
        self::assertSame('text/plain', $info['mimetype']);
        self::assertSame(9, $info['size']);
        self::assertSame('https://files.example.test/sample.txt', $this->area->get_url('sample.txt'));
        self::assertTrue($this->area->delete('sample.txt'));
        self::assertFalse(\File::exists('sample.txt', $this->area));
    }

    public function testCopiesAndMovesFilesAndDirectories(): void
    {
        self::assertTrue($this->area->create_dir('.', 'source', 0700));
        self::assertTrue($this->area->create_dir('source', 'nested', 0700));
        self::assertTrue($this->area->create('source/nested', 'data.txt', 'copied'));
        self::assertTrue($this->area->copy('source/nested/data.txt', 'copy.txt'));
        self::assertTrue($this->area->rename('copy.txt', 'renamed.txt'));
        self::assertSame('copied', $this->area->read('renamed.txt', true));
        self::assertNull($this->area->copy_dir('source', 'duplicate'));
        self::assertSame('copied', $this->area->read('duplicate/nested/data.txt', true));
        self::assertTrue($this->area->rename_dir('duplicate', 'moved'));
        self::assertDirectoryDoesNotExist($this->directory.'/duplicate');
        self::assertTrue($this->area->delete_dir('moved', true, false));
        self::assertDirectoryExists($this->directory.'/moved');
        self::assertSame([], $this->area->read_dir('moved'));
        self::assertTrue($this->area->delete_dir('moved'));
        self::assertDirectoryDoesNotExist($this->directory.'/moved');
    }

    public function testDirectoryDepthFilteringAndNaturalOrder(): void
    {
        $this->area->create_dir('.', 'nested', 0700);
        foreach (['item10.txt', 'item2.txt', '.hidden', 'omit.log'] as $name) {
            $this->area->create('.', $name, $name);
        }
        $this->area->create('nested', 'child.txt', 'child');
        self::assertSame(['nested/' => false, 'item2.txt', 'item10.txt', 'omit.log'], $this->area->read_dir('.', 1));
        $all = $this->area->read_dir('.', 0, []);
        self::assertContains('.hidden', $all);
        self::assertSame(['child.txt'], $all['nested/']);
        self::assertSame(['item2.txt', 'item10.txt'], array_values($this->area->read_dir('.', 1, ['\.txt$'])));
        $typed = $this->area->read_dir('.', 1, ['\.txt$' => 'file', '!^nested$' => 'dir']);
        self::assertSame(['item2.txt', 'item10.txt'], array_values($typed));
    }

    public function testResourceLocksAndReadOutput(): void
    {
        $this->area->create('.', 'locked.txt', 'contents');
        foreach ([true, false, LOCK_SH, LOCK_EX | LOCK_NB] as $lock) {
            $resource = \File::open_file('locked.txt', $lock, $this->area);
            self::assertIsResource($resource);
            \File::close_file($resource, $this->area);
            self::assertFalse(is_resource($resource));
        }
        self::assertFalse(\File::open_file(false, true, $this->area));
        ob_start();
        try {
            self::assertSame(8, $this->area->read('locked.txt'));
            self::assertSame('contents', ob_get_contents());
        } finally {
            ob_end_clean();
        }
    }

    public function testSymlinksAndCompatibilityDirectoryAliasesUseRealPaths(): void
    {
        $this->area->create('.', 'target.txt', 'linked');
        self::assertTrue(\File::symlink('target.txt', 'link.txt', true, $this->area));
        self::assertTrue(\File::exists('link.txt', $this->area));
        self::assertSame('https://files.example.test/target.txt', \File::get_url('target.txt', [], $this->area));
        $this->area->create_dir('.', 'folder');
        self::assertTrue(\File::symlink('folder', 'linked-folder', false, $this->area));
        self::assertTrue(\File::rename('folder', 'renamed-folder', $this->area));
        self::assertDirectoryExists($this->directory.'/renamed-folder');
        self::assertTrue(\File::rename_dir($this->directory.'/target.txt', $this->directory.'/moved.txt', $this->area));
        self::assertSame('linked', $this->area->read('moved.txt', true));
        self::assertFalse(\File::rename('missing', 'other', $this->area));
    }

    public static function invalidFileOperations(): iterable
    {
        yield ['create', ['missing', 'file', 'data'], \InvalidPathException::class];
        yield ['create_dir', ['missing', 'folder'], \InvalidPathException::class];
        yield ['create_dir', ['.', 'existing'], \FileAccessException::class];
        yield ['create_dir', ['.', 'nested/../illegal'], \FileAccessException::class];
        yield ['copy', ['missing', 'copy'], \InvalidPathException::class];
        yield ['copy', ['data.txt', 'data.txt'], \FileAccessException::class];
        yield ['copy_dir', ['missing', 'copy'], \InvalidPathException::class];
        yield ['copy_dir', ['existing', 'data.txt'], \InvalidPathException::class];
        yield ['rename_dir', ['missing', 'copy'], \InvalidPathException::class];
        yield ['rename_dir', ['existing', 'data.txt'], \InvalidPathException::class];
        yield ['symlink', ['missing', 'link'], \InvalidPathException::class];
        yield ['symlink', ['missing', 'link', false], \InvalidPathException::class];
        yield ['symlink', ['data.txt', 'data.txt'], \FileAccessException::class];
        yield ['delete', ['existing'], \InvalidPathException::class];
        yield ['delete_dir', ['missing'], \InvalidPathException::class];
        yield ['update', ['missing', 'file', 'data'], \InvalidPathException::class];
        yield ['append', ['.', 'missing', 'data'], \FileAccessException::class];
    }

    #[DataProvider('invalidFileOperations')]
    public function testInvalidOperationsPreserveTheirExceptionContracts(string $method, array $arguments, string $exception): void
    {
        $this->area->create_dir('.', 'existing');
        $this->area->create('.', 'data.txt', 'preserved');
        foreach ($arguments as $index => &$argument) {
            if ($index === 0 || ($index === 1 && !in_array($method, ['create', 'create_dir', 'update', 'append'], true))) {
                $argument = $this->directory.'/'.$argument;
            }
        }
        unset($argument);
        $this->expectException($exception);
        \File::$method(...$arguments);
    }

    public static function inaccessibleOperations(): iterable
    {
        yield ['update', false, \FileAccessException::class];
        yield ['append', false, \FileAccessException::class];
        yield ['append', true, \InvalidPathException::class];
        yield ['read_dir', true, \FileAccessException::class];
    }

    #[DataProvider('inaccessibleOperations')]
    public function testNativePermissionsPreventWritesAndDirectoryReads(string $operation, bool $directoryBlocked, string $exception): void
    {
        $dir = $this->directory.'/restricted'; mkdir($dir, 0700);
        file_put_contents($dir.'/file', 'preserved'); chmod($dir.'/file', 0400);
        if ($directoryBlocked) { chmod($dir, $operation === 'read_dir' ? 0000 : 0500); }
        try {
            $this->expectException($exception);
            if ($operation === 'read_dir') { \File::read_dir($dir); }
            else { \File::$operation($dir, 'file', 'replacement'); }
        } finally { chmod($dir, 0700); chmod($dir.'/file', 0600); }
    }

    public function testNonrecursiveDeletionRetainsNestedDirectoriesAndRemovesTopLevelFiles(): void
    {
        $this->area->create_dir('.', 'folder');
        $this->area->create_dir('folder', 'nested');
        $this->area->create('folder', 'top.txt', 'top');
        self::assertTrue($this->area->delete_dir('folder', false));
        self::assertDirectoryExists($this->directory.'/folder/nested');
        self::assertFileDoesNotExist($this->directory.'/folder/top.txt');
        $restricted = \File::forge(['basedir' => $this->directory, 'extensions' => ['txt']]);
        self::assertIsArray($restricted->read_dir('.'));
    }

    public static function handlerTypes(): iterable { yield [\File_Handler_File::class]; yield [\File_Handler_Directory::class]; }

    #[DataProvider('handlerTypes')]
    public function testHandlersRejectInvalidAreaArguments(string $class): void
    {
        $this->expectException(\FuelException::class);
        $class::forge($this->directory, [], 'invalid-area');
    }

    public function testInvalidLockFailsWithoutClosingCallerResource(): void
    {
        $this->area->create('.', 'locked.txt', 'contents');
        $resource = fopen($this->directory.'/locked.txt', 'r+');
        try {
            $this->expectException(\FileAccessException::class);
            \File::open_file($resource, 9999, $this->area);
        } finally {
            fclose($resource);
        }
    }

    public static function missingOperations(): iterable
    {
        foreach (['read', 'read_dir', 'get_permissions', 'get_size', 'get_time', 'file_info'] as $method) {
            yield $method => [$method];
        }
    }

    #[DataProvider('missingOperations')]
    public function testMissingPathsThrow(string $method): void
    {
        $this->expectException(\InvalidPathException::class);
        \File::$method($this->directory.'/missing');
    }

    public function testDuplicateFileCannotBeCreated(): void
    {
        $this->area->create('.', 'existing.txt', 'preserved');
        try {
            $this->area->create('.', 'existing.txt', 'replacement');
            self::fail('Duplicate creation must fail.');
        } catch (\FileAccessException $error) {
            self::assertStringContainsString('already exists', $error->getMessage());
        }
        self::assertSame('preserved', $this->area->read('existing.txt', true));
    }

    public function testAreaRejectsTraversalOutsideBase(): void
    {
        $this->expectException(\OutsideAreaException::class);
        $this->area->get_path('../outside.txt');
    }

    public function testAreaWithoutUrlCannotPublishFileUrl(): void
    {
        $area = \File::forge(['basedir' => $this->directory]);
        $this->expectException(\LogicException::class);
        $area->get_url('file.txt');
    }

    public function testUnknownNamedAreaFails(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        \File::instance('missing-area-'.bin2hex(random_bytes(6)));
    }

    public function testFileHandlerMaintainsItsPathAfterRenameAndMove(): void
    {
        $this->area->create('.', 'handler.txt', 'initial');
        $this->area->create_dir('.', 'destination', 0700);
        $handler = \File::get('handler.txt', [], $this->area);
        self::assertInstanceOf(\File_Handler_File::class, $handler);
        self::assertSame('initial', $handler->read(true));
        self::assertTrue($handler->update('updated'));
        self::assertSame('updated', $handler->read(true));
        self::assertSame(7, $handler->get_size());
        self::assertSame($this->area->get_permissions('handler.txt'), $handler->get_permissions());
        self::assertSame($this->area->get_time('handler.txt', 'created'), $handler->get_time('created'));
        self::assertSame('https://files.example.test/handler.txt', $handler->get_url());
        self::assertTrue($handler->copy('destination'));
        self::assertTrue($handler->rename('kept-extension'));
        self::assertTrue($handler->rename('renamed', '.log'));
        self::assertSame($this->directory.'/renamed.log', $handler->get_path());
        self::assertTrue($handler->move('destination'));
        self::assertSame('updated', file_get_contents($this->directory.'/destination/renamed.log'));
        self::assertTrue($handler->rename('extensionless', ''));
        self::assertTrue($handler->delete());
        self::assertFileDoesNotExist($this->directory.'/destination/extensionless');
    }

    public function testDirectoryHandlerMaintainsContentsAcrossMoves(): void
    {
        $this->area->create_dir('.', 'folder', 0700);
        $this->area->create_dir('.', 'destination', 0700);
        $this->area->create('folder', 'child.txt', 'child');
        $handler = \File::get('folder', [], $this->area);
        self::assertInstanceOf(\File_Handler_Directory::class, $handler);
        self::assertSame(['child.txt'], $handler->read());
        self::assertSame($this->area->get_permissions('folder'), $handler->get_permissions());
        self::assertSame($this->area->get_time('folder', 'created'), $handler->get_time('created'));
        self::assertNull($handler->copy('destination'));
        self::assertTrue($handler->rename('renamed'));
        self::assertTrue($handler->move('destination'));
        self::assertSame(['child.txt'], $handler->read());
        self::assertTrue($handler->delete());
        self::assertDirectoryDoesNotExist($this->directory.'/destination/renamed');
    }

    public function testCustomFileHandlersAndPrefetchedDirectoryContents(): void
    {
        $this->area->create_dir('.', 'folder');
        $this->area->create_dir('folder', 'nested');
        $this->area->create('folder', 'data.txt', 'custom');
        $custom = \File::forge(['basedir' => $this->directory, 'file_handlers' => ['txt' => FileCoverageCustomHandler::class]]);
        $handler = $custom->get_handler('folder/data.txt', ['readonly' => true]);
        self::assertInstanceOf(FileCoverageCustomHandler::class, $handler);
        self::assertTrue($handler->readonly());
        self::assertSame('custom', $handler->read(true));
        $directory = DirectoryCoverageContents::forge($this->directory.'/folder', [], $this->area, ['nested/' => false, 'data.txt']);
        self::assertFalse($directory->entries()['nested/']);
        self::assertInstanceOf(\File_Handler_File::class, $directory->entries()[0]);
        $directory = DirectoryCoverageContents::forge($this->directory.'/folder', [], $this->area, ['nested/' => []]);
        self::assertInstanceOf(\File_Handler_Directory::class, $directory->entries()['nested/']);
        $withoutBase = \File::forge(['url' => 'https://files.example.test/']);
        $this->expectException(\LogicException::class);
        $withoutBase->get_url($this->directory.'/folder/data.txt');
    }

    public static function unsupportedDirectoryOperations(): iterable
    {
        foreach (['update', 'get_url', 'get_size'] as $method) { yield [$method]; }
    }

    #[DataProvider('unsupportedDirectoryOperations')]
    public function testDirectoryHandlerRejectsUnsupportedOperations(string $method): void
    {
        $handler = \File::get('.', [], $this->area);
        $this->expectException(\BadMethodCallException::class);
        $handler->$method();
    }

    public function testExtensionRestrictionsApplyToHandlers(): void
    {
        $this->area->create('.', 'blocked.bin', 'data');
        $area = \File::forge(['basedir' => $this->directory, 'extensions' => ['txt']]);
        self::assertSame(['txt'], $area->extensions());
        $this->expectException(\FileAccessException::class);
        $area->get_handler('blocked.bin');
    }

    public function testMissingHandlerPathFails(): void
    {
        $this->expectException(\FileAccessException::class);
        $this->area->get_handler('missing');
    }

    public function testInvalidTimestampTypeFails(): void
    {
        $this->area->create('.', 'sample.txt', 'data');
        $this->expectException(\UnexpectedValueException::class);
        $this->area->get_time('sample.txt', 'invalid');
    }

    public function testRelativePathsDescribeSiblingAndNestedTargets(): void
    {
        self::assertSame('../other/file.txt', \File::relativepath('/base/folder/file.txt', '/base/other/file.txt'));
        self::assertSame('./other.txt', \File::relativepath('/base/file.txt', '/base/other.txt'));
        self::assertSame('./file.txt', \File::relativepath('/base/folder/', '/base/folder/file.txt'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRelativeWindowsPathsNormalizeDriveCase(): void
    {
        // Simulate the platform separator at its external constant boundary;
        // this path calculation performs no host filesystem operations.
        define('Fuel\\Core\\DS', '\\');
        self::assertSame('..\\other\\file.txt', \File::relativepath('C:\\base\\folder\\file.txt', 'c:\\base\\other\\file.txt'));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRelativeWindowsPathsRejectDifferentDrives(): void
    {
        define('Fuel\\Core\\DS', '\\');
        $this->expectException(\InvalidPathException::class);
        \File::relativepath('C:\\base\\file.txt', 'D:\\base\\file.txt');
    }
}
