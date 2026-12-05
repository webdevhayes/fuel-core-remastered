<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;

require_once __DIR__.'/AgentTestCase.php';

final class AgentRefreshTest extends AgentTestCase
{
	public function testDefaultConfigurationUsesHttpsAndDisablesRequestDownloads(): void
	{
		$config = require COREPATH.'config/agent.php';
		self::assertStringStartsWith('https://', $config['browscap']['url']);
		self::assertFalse($config['browscap']['allow_request_downloads']);
	}

	public function testLanguageAccessDoesNotLoadBrowserCapabilities(): void
	{
		$_SERVER['HTTP_ACCEPT_LANGUAGE'] = 'en-GB,en;q=0.8';
		self::assertSame(array('en-gb', 'en'), AgentProbe::languages());
		self::assertSame(0, AgentProbe::$lookups);
		self::assertSame(0, AgentProbe::$downloads);
	}

	public function testColdLookupKeepsFallbackPropertiesAndNeverParsesOrDownloads(): void
	{
		self::assertSame('unknown', AgentProbe::browser());
		self::assertSame('unknown', AgentProbe::platform());
		self::assertSame(0, AgentProbe::version());
		self::assertFalse(AgentProbe::is_robot());
		self::assertFalse(AgentProbe::is_mobiledevice());
		self::assertNull(AgentProbe::property());
		self::assertSame(1, AgentProbe::$lookups);
		self::assertSame(0, AgentProbe::$downloads);
	}

	public function testExplicitLocalRefreshPreservesThePropertyApi(): void
	{
		self::assertTrue(AgentProbe::refresh_browscap());
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame('TestOS', AgentProbe::platform());
		self::assertSame(1.5, AgentProbe::version());
		self::assertSame(1, AgentProbe::property('MajorVer'));
		self::assertSame(5, AgentProbe::property('MinorVer'));
		self::assertTrue(AgentProbe::is_mobiledevice());
		self::assertFalse(AgentProbe::is_robot());
		self::assertSame(1, AgentProbe::$downloads);
		self::assertSame(1, AgentProbe::$lookups);
		self::assertSame(1, $this->snapshot()['format']);
	}

	public function testStaleSnapshotRemainsAvailableWithoutRequestRefresh(): void
	{
		AgentProbe::refresh_browscap();
		$this->makeStale();
		$this->configure(array('browscap' => array('file' => '/missing/browscap.ini')));
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame(1, AgentProbe::$downloads);
	}

	public function testLegacyCompiledCacheIsStillReadable(): void
	{
		AgentProbe::refresh_browscap();
		\Cache::forge($this->identifier.'.browscap', 'file')->set($this->snapshot()['browsers'], null);
		\Cache::forge($this->identifier.'.browscap_snapshot', 'file')->delete();
		AgentProbe::_init();
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame(1, AgentProbe::$downloads);
	}

	public function testSuccessfulRefreshDoesNotRetainPropertiesWhenTheAgentNoLongerMatches(): void
	{
		AgentProbe::refresh_browscap();
		self::assertSame('Remaster Browser', AgentProbe::browser());
		$file = FUEL_TEST_TMP.'no-match.ini';
		file_put_contents($file, "[DefaultProperties]\nBrowser=Default\n[OtherBrowser]\nParent=DefaultProperties\n");
		// Do not call _init(): an ordinary successful refresh must invalidate
		// both detection and the previous agent's properties in this process.
		\Config::set('agent.browscap.file', $file);
		AgentProbe::refresh_browscap();
		self::assertSame('unknown', AgentProbe::browser());
		self::assertSame('unknown', AgentProbe::platform());
		self::assertSame(0, AgentProbe::version());
		self::assertFalse(AgentProbe::is_mobiledevice());
	}

	public function testSuccessfulRefreshDoesNotMergeMissingFieldsFromThePreviousSnapshot(): void
	{
		AgentProbe::refresh_browscap();
		self::assertSame(1.5, AgentProbe::version());
		$file = FUEL_TEST_TMP.'partial-match.ini';
		file_put_contents($file, "[DefaultProperties]\nBrowser=Default\n[RemasterBrowser/1.*]\nParent=DefaultProperties\nMajorVer=2\n");
		\Config::set('agent.browscap.file', $file);
		AgentProbe::refresh_browscap();
		self::assertSame(2, AgentProbe::property('MajorVer'));
		self::assertSame(0, AgentProbe::version());
		self::assertSame('unknown', AgentProbe::platform());
	}

	public function testDisabledManualParsingStillAllowsPreviouslyPreparedData(): void
	{
		AgentProbe::refresh_browscap();
		$this->configure(array('browscap' => array('enabled' => false, 'allow_request_downloads' => true)));
		self::assertSame('Remaster Browser', AgentProbe::browser());
		$this->expectException(\FuelException::class);
		AgentProbe::refresh_browscap();
	}

	public function testRequestRefreshRequiresAnExplicitOptIn(): void
	{
		$this->configure(array('browscap' => array('allow_request_downloads' => true)));
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame(1, AgentProbe::$downloads);
		self::assertSame('TestOS', AgentProbe::platform());
		self::assertSame(1, AgentProbe::$lookups);
	}

	public function testFailedOptedInRefreshRetainsTheOldSnapshot(): void
	{
		AgentProbe::refresh_browscap();
		$this->makeStale();
		$before = $this->snapshot();
		$this->configure(array('browscap' => array('allow_request_downloads' => true, 'file' => '/missing/browscap.ini')));
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame($before, $this->snapshot());
		self::assertSame(2, AgentProbe::$downloads);
	}

	public function testMalformedForwardParentDoesNotBreakAnOptedInLookup(): void
	{
		AgentProbe::refresh_browscap();
		$this->makeStale();
		$before = $this->snapshot();
		$file = FUEL_TEST_TMP.'invalid-forward-parent.ini';
		file_put_contents($file, "[DefaultProperties]\nBrowser=Default\n[A]\nParent=B\n[B]\nParent[]=A\n");
		$this->configure(array('browscap' => array('allow_request_downloads' => true, 'file' => $file)));
		self::assertSame('Remaster Browser', AgentProbe::browser());
		self::assertSame($before, $this->snapshot());
	}

	#[DataProvider('invalidDatabases')]
	public function testInvalidCandidateNeverReplacesTheLastGoodSnapshot($data): void
	{
		AgentProbe::refresh_browscap();
		$before = $this->snapshot();
		$file = FUEL_TEST_TMP.'invalid-'.bin2hex(random_bytes(6)).'.ini';
		file_put_contents($file, $data);
		$this->configure(array('browscap' => array('file' => $file)));
		try
		{
			AgentProbe::refresh_browscap();
			self::fail('An invalid database must not be published.');
		}
		catch (\FuelException $error)
		{
			self::assertSame($before, $this->snapshot());
			self::assertSame('Remaster Browser', AgentProbe::browser());
		}
	}

	public static function invalidDatabases(): array
	{
		return array(
			'empty' => array(''),
			'HTML' => array('<html>upstream error</html>'),
			'missing default section' => array("[Browser]\nBrowser=Test\n"),
			'incomplete default section' => array("[DefaultProperties]\nFoo=bar\n[Browser]\nParent=DefaultProperties\n"),
			'array property' => array("[DefaultProperties]\nBrowser=Default\n[Browser]\nParent=DefaultProperties\nPlatform[]=bad\n"),
			'forward array parent' => array("[DefaultProperties]\nBrowser=Default\n[A]\nParent=B\n[B]\nParent[]=A\n"),
			'unknown parent' => array("[DefaultProperties]\nBrowser=Default\n[Browser]\nParent=Missing\n"),
			'cyclic parent' => array("[DefaultProperties]\nBrowser=Default\n[Browser]\nParent=Browser\n"),
		);
	}

	public function testLocalFileSizeIsBoundedBeforeParsing(): void
	{
		$this->configure(array('browscap' => array('max_bytes' => 10)));
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('max_bytes');
		AgentProbe::refresh_browscap();
	}

	public function testDatabaseSectionCountIsBounded(): void
	{
		$this->configure(array('browscap' => array('max_entries' => 2)));
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('max_entries');
		AgentProbe::refresh_browscap();
	}

	#[DataProvider('unsafeUrls')]
	public function testRemoteRefreshRejectsUnsafeSourcesBeforeAnyConnection($url): void
	{
		$this->configure(array('browscap' => array('method' => 'curl', 'url' => $url)));
		$this->expectException(\FuelException::class);
		$this->expectExceptionMessage('HTTPS');
		AgentProbe::refresh_browscap();
	}

	public static function unsafeUrls(): array
	{
		return array(
			array('http://example.test/browscap.ini'),
			array('file:///etc/passwd'),
			array('ftp://example.test/browscap.ini'),
			array('https://user:password@example.test/browscap.ini'),
			array('https://example.test/browscap.ini#fragment'),
		);
	}
}
