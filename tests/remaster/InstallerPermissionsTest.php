<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once COREPATH.'tasks/install.php';

final class InstallerPermissionsTest extends TestCase
{
	private string $root;
	private $output;
	private $originalOutput;
	private int $originalUmask;

	protected function setUp(): void
	{
		if (PHP_OS_FAMILY === 'Windows') self::markTestSkipped('The mode and traversal regressions exercise POSIX directory permissions.');
		$this->root = FUEL_TEST_TMP.'installer-'.bin2hex(random_bytes(5)).DS;
		mkdir($this->root, 0700);
		$this->output = fopen('php://memory', 'w+');
		$this->originalOutput = \Cli::stdout($this->output);
		$this->originalUmask = umask(0022);
		InstallerPermissionsProbe::$paths = array_map(fn ($name) => $this->root.$name, array('cache', 'logs', 'tmp', 'config'));
	}

	protected function tearDown(): void
	{
		if ( ! isset($this->root)) return;
		umask($this->originalUmask);
		\Cli::stdout($this->originalOutput);
		fclose($this->output);
		// Restore only directories owned by this fixture so shutdown can remove them.
		foreach (array('cache', 'logs', 'tmp', 'config', 'target') as $name)
		{
			$path = $this->root.$name;
			if (is_dir($path) and ! is_link($path)) chmod($path, 0700);
		}
	}

	private function permissions(string $path): int
	{
		clearstatcache(true, $path);
		return fileperms($path) & 07777;
	}

	public function testMissingDirectoriesAreCreatedWithRestrictedPermissionsAndAreUsable(): void
	{
		InstallerPermissionsProbe::run();
		foreach (InstallerPermissionsProbe::$paths as $path)
		{
			self::assertDirectoryExists($path);
			self::assertSame(0750, $this->permissions($path));
			self::assertSame(7, file_put_contents($path.'/fixture', 'content'));
			self::assertSame('content', file_get_contents($path.'/fixture'));
		}
	}

	public function testExistingModesAndNestedFilesRemainUnchangedAcrossRepeatedInstall(): void
	{
		$modes = array(0700, 0750, 02750, 0700);
		foreach (InstallerPermissionsProbe::$paths as $index => $path)
		{
			mkdir($path, 0700); chmod($path, $modes[$index]);
			file_put_contents($path.'/fixture', 'private'); chmod($path.'/fixture', 0600);
		}
		for ($run = 0; $run < 2; $run++)
		{
			InstallerPermissionsProbe::run();
			foreach (InstallerPermissionsProbe::$paths as $index => $path)
			{
				self::assertSame($modes[$index], $this->permissions($path));
				self::assertSame(0600, $this->permissions($path.'/fixture'));
				self::assertSame('private', file_get_contents($path.'/fixture'));
			}
		}
	}

	public function testRestrictiveUmaskIsRespectedWithoutBeingChanged(): void
	{
		umask(0077);
		InstallerPermissionsProbe::run();
		self::assertSame(0077, umask());
		foreach (InstallerPermissionsProbe::$paths as $path) self::assertSame(0700, $this->permissions($path));
	}

	public function testReadOnlyConfigurationIsUsableWithoutBroadeningItsMode(): void
	{
		foreach (InstallerPermissionsProbe::$paths as $path) mkdir($path, 0700);
		$path = $this->root.'config'; file_put_contents($path.'/existing.php', '<?php return array();');
		chmod($path, 0500);
		InstallerPermissionsProbe::run();
		self::assertSame(0500, $this->permissions($path));
		self::assertSame('<?php return array();', file_get_contents($path.'/existing.php'));
	}

	public function testExistingWorldWritableModeIsPreservedForTheDeploymentOwnerToReview(): void
	{
		$path = $this->root.'cache'; mkdir($path, 0700); chmod($path, 0777);
		InstallerPermissionsProbe::$paths = array($path);
		InstallerPermissionsProbe::run();
		self::assertSame(0777, $this->permissions($path));
	}

	#[DataProvider('inadequateModes')]
	public function testInadequateExistingAccessFailsWithoutRepairingPermissions(int $mode): void
	{
		if (function_exists('posix_geteuid') and posix_geteuid() === 0) self::markTestSkipped('Run this real permission regression as an unprivileged user.');
		$path = $this->root.'cache'; mkdir($path, 0700); chmod($path, $mode);
		InstallerPermissionsProbe::$paths = array($path);
		try { InstallerPermissionsProbe::run(); self::fail('An unusable existing directory must not be silently changed.'); }
		catch (\FuelException $error)
		{
			self::assertStringContainsString($path, $error->getMessage());
			self::assertStringContainsString('owner/group', $error->getMessage());
			self::assertStringContainsString('read, write and traverse', $error->getMessage());
			self::assertSame($mode, $this->permissions($path));
		}
	}

	public static function inadequateModes(): array { return array(array(0500), array(0300), array(0600), array(0000)); }

	public function testAFileAtARequiredPathIsNotModified(): void
	{
		$path = $this->root.'cache'; file_put_contents($path, 'not a directory'); chmod($path, 0600);
		InstallerPermissionsProbe::$paths = array($path);
		try { InstallerPermissionsProbe::run(); self::fail('A non-directory path must be rejected.'); }
		catch (\FuelException $error) { self::assertStringContainsString('not a directory', $error->getMessage()); }
		self::assertSame('not a directory', file_get_contents($path));
		self::assertSame(0600, $this->permissions($path));
	}

	public function testMissingParentIsNotCreatedRecursively(): void
	{
		InstallerPermissionsProbe::$paths = array($this->root.'absent-parent/cache');
		try { InstallerPermissionsProbe::run(); self::fail('Missing deployment parent must be reported.'); }
		catch (\FuelException $error) { self::assertStringContainsString('create', $error->getMessage()); }
		self::assertDirectoryDoesNotExist($this->root.'absent-parent');
	}

	public function testExistingDirectorySymlinkKeepsTargetPermissions(): void
	{
		$target = $this->root.'target'; mkdir($target, 0700);
		$path = $this->root.'cache'; symlink($target, $path);
		InstallerPermissionsProbe::$paths = array($path);
		InstallerPermissionsProbe::run();
		self::assertTrue(is_link($path));
		self::assertSame(0700, $this->permissions($target));
	}

	public function testDanglingSymlinkIsRejectedWithoutReplacingIt(): void
	{
		$path = $this->root.'cache'; symlink($this->root.'target', $path);
		InstallerPermissionsProbe::$paths = array($path);
		try { InstallerPermissionsProbe::run(); self::fail('Dangling links must not be replaced.'); }
		catch (\FuelException $error) { self::assertStringContainsString('not a directory', $error->getMessage()); }
		self::assertTrue(is_link($path));
		self::assertDirectoryDoesNotExist($this->root.'target');
	}
}

final class InstallerPermissionsProbe extends \Fuel\Tasks\Install
{
	public static array $paths;
	protected static function required_paths()
	{
		$policy = parent::required_paths();
		$paths = array();
		foreach (static::$paths as $path) $paths[$path] = $policy[APPPATH.basename($path)] ?? true;
		return $paths;
	}
}
