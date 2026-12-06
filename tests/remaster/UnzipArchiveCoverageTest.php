<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UnzipArchiveCoverageTest extends TestCase
{
    private function archive(array $entries): string
    {
        $path = FUEL_TEST_TMP.'archive-'.bin2hex(random_bytes(5)).'.zip';
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        foreach ($entries as $name => $contents) {
            if (str_ends_with($name, '/')) { $zip->addEmptyDir($name); }
            else { $zip->addFromString($name, $contents); }
        }
        $zip->setArchiveComment('coverage archive');
        self::assertTrue($zip->close());
        return $path;
    }

    private function destination(): string
    {
        $path = FUEL_TEST_TMP.'unzip-'.bin2hex(random_bytes(5));
        mkdir($path, 0700);
        return $path;
    }

    public function testExtractsNestedCompressedEmptyAndExtensionlessFiles(): void
    {
        $archive = $this->archive(['nested/' => '', 'nested/long.txt' => str_repeat('payload', 100), 'empty.txt' => '', 'README' => 'readme', 'blocked.bin' => 'binary', '__MACOSX/meta' => 'ignored']);
        $destination = $this->destination();
        $unzip = new \Unzip();
        $unzip->allow(['txt']);
        $files = $unzip->extract($archive, $destination);
        self::assertCount(3, $files);
        self::assertSame(str_repeat('payload', 100), file_get_contents($destination.'/nested/long.txt'));
        self::assertSame('', file_get_contents($destination.'/empty.txt'));
        self::assertSame('readme', file_get_contents($destination.'/README'));
        self::assertFileDoesNotExist($destination.'/blocked.bin');
        self::assertDirectoryDoesNotExist($destination.'/__MACOSX');
        self::assertSame($files, $unzip->extract($archive, $destination));
        self::assertStringContainsString('already loaded file list', $unzip->debug_string());
        $unzip->set_error('first');
        $unzip->set_error('second');
        self::assertSame('[first][second]', $unzip->error_string('[', ']'));
    }

    public function testCanFlattenAnArchiveIntoItsDestination(): void
    {
        $archive = $this->archive(['one/file.txt' => 'flat']);
        $destination = $this->destination();
        self::assertSame([$destination.'/file.txt'], (new \Unzip())->extract($archive, $destination, false));
        self::assertSame('flat', file_get_contents($destination.'/file.txt'));
        self::assertDirectoryDoesNotExist($destination.'/one');
    }

    public function testLocalFileHeadersRecoverAnArchiveWithItsCentralIndexMissing(): void
    {
        $archive = $this->archive(['first.txt' => 'first payload', 'second.txt' => 'second payload']);
        $bytes = file_get_contents($archive);
        file_put_contents($archive, substr($bytes, 0, strpos($bytes, "PK\x01\x02")));
        $destination = $this->destination();
        $unzip = new \Unzip();
        self::assertCount(2, $unzip->extract($archive, $destination));
        self::assertSame('first payload', file_get_contents($destination.'/first.txt'));
        self::assertSame('second payload', file_get_contents($destination.'/second.txt'));
        self::assertStringContainsString('Trying to load list looking for signatures', $unzip->debug_string());
        $method = new \ReflectionMethod(\Unzip::class, '_get_file_header');
        $handle = fopen($archive, 'rb');
        try { $arguments = [&$handle, 0]; $header = $method->invokeArgs($unzip, $arguments); self::assertSame('first.txt', $header['file_name']); }
        finally { fclose($handle); }
    }

    public function testCorruptArchiveReportsFailureRatherThanWritingFiles(): void
    {
        $archive = FUEL_TEST_TMP.'corrupt-'.bin2hex(random_bytes(5)).'.zip';
        file_put_contents($archive, str_repeat('not a ZIP archive', 8));
        $this->expectException(\FuelException::class);
        (new \Unzip())->extract($archive, $this->destination());
    }

    public function testEmptyArchiveAndInternalRecoveryReportMissingEntries(): void
    {
        $path = FUEL_TEST_TMP.'empty-'.bin2hex(random_bytes(5)).'.zip';
        file_put_contents($path, "PK\x05\x06".str_repeat("\0", 18));
        $unzip = new \Unzip();
        try { $unzip->extract($path, $this->destination()); self::fail('Empty archive must fail.'); }
        catch (\FuelException $error) { self::assertSame('ZIP folder was empty.', $error->getMessage()); }
        $unzip->close();
        $replacement = $this->archive(['folder/' => '', 'file.txt' => 'recovered']);
        copy($replacement, $path);
        $extract = new \ReflectionMethod(\Unzip::class, '_extract_file');
        self::assertSame('recovered', $extract->invoke($unzip, 'file.txt'));
        try { $extract->invoke($unzip, 'folder/'); self::fail('Folder data must not be extracted as a file.'); }
        catch (\FuelException $error) { self::assertStringContainsString('folder name', $error->getMessage()); }
        try { $extract->invoke($unzip, 'missing.txt'); self::fail('Absent entry must fail.'); }
        catch (\FuelException $error) { self::assertStringContainsString('not compressed', $error->getMessage()); }
        $handle = fopen($path, 'rb');
        try {
            $arguments = [&$handle, 'folder/'];
            self::assertTrue((new \ReflectionMethod(\Unzip::class, '_load_file_list_by_eof'))->invokeArgs(new \Unzip(), $arguments));
        } finally { fclose($handle); }
    }

    public function testExistingSymlinkCannotPlaceAnExtractedFileOutsideItsDestination(): void
    {
        $destination = $this->destination(); $outside = $this->destination();
        symlink($outside, $destination.'/linked');
        $archive = $this->archive(['linked/file.txt' => 'must stay inside']);
        $this->expectException(\FuelException::class);
        (new \Unzip())->extract($archive, $destination);
    }

    public function testExtractionCannotCreateFoldersInAnUnwritableDestination(): void
    {
        $archive = $this->archive(['nested/file.txt' => 'data']);
        $destination = $this->destination(); chmod($destination, 0500);
        try { $this->expectException(\FuelException::class); (new \Unzip())->extract($archive, $destination); }
        finally { chmod($destination, 0700); }
    }

    public function testClosingAnArchiveIsIdempotent(): void
    {
        $archive = $this->archive(['file.txt' => 'value']);
        $unzip = new \Unzip();
        $unzip->extract($archive, $this->destination());
        $unzip->close();
        $unzip->close();
        $unzip->set_debug('closed twice');
        self::assertStringContainsString('closed twice', $unzip->debug_string());
    }

    public function testTraversalCannotWriteToASiblingWithTheSamePrefix(): void
    {
        $destination = $this->destination();
        $outside = $destination.'-other';
        mkdir($outside, 0700);
        $archive = $this->archive(['../'.basename($outside).'/escaped.txt' => 'must not escape']);
        try {
            (new \Unzip())->extract($archive, $destination);
            self::fail('Traversal outside the extraction directory must be rejected.');
        } catch (\FuelException $error) {
            self::assertStringContainsString('zip-slip', $error->getMessage());
        }
        self::assertFileDoesNotExist($outside.'/escaped.txt');
    }

    public function testSymlinkCannotCreateDirectoriesOutsideTheDestination(): void
    {
        $destination = $this->destination();
        $outside = $destination.'-other';
        mkdir($outside, 0700);
        symlink($outside, $destination.'/linked');
        $archive = $this->archive(['linked/new/escaped.txt' => 'must not escape']);
        try {
            (new \Unzip())->extract($archive, $destination);
            self::fail('Extraction through an external symlink must be rejected.');
        } catch (\FuelException $error) {
            self::assertStringContainsString('zip-slip', $error->getMessage());
        }
        self::assertDirectoryDoesNotExist($outside.'/new');
    }

    public static function unsupportedModes(): iterable
    {
        foreach ([1, 2, 3, 4, 5, 6, 7, 9, 10, 18, 99] as $mode) { yield [$mode]; }
    }

    #[DataProvider('unsupportedModes')]
    public function testUnsupportedCompressionReportsAnError(int $mode): void
    {
        $this->expectException(\FuelException::class);
        (new \ReflectionMethod(\Unzip::class, '_uncompress'))->invoke(new \Unzip(), 'data', $mode, 4);
    }

    public function testStoredAndDeflatedPayloadsDecodeWithAndWithoutDestination(): void
    {
        $method = new \ReflectionMethod(\Unzip::class, '_uncompress');
        $unzip = new \Unzip();
        foreach ([0 => 'payload', 8 => gzdeflate('payload'), 12 => bzcompress('payload')] as $mode => $payload) {
            self::assertSame('payload', $method->invoke($unzip, $payload, $mode, 7));
            $path = FUEL_TEST_TMP.'decoded-'.bin2hex(random_bytes(5));
            self::assertSame(7, $method->invoke($unzip, $payload, $mode, 7, $path));
            self::assertSame('payload', file_get_contents($path));
        }
    }
}
