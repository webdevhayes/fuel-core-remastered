<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class PsrAdaptersTest extends TestCase
{
	private $cache;
	private $configuration;
	private $threshold;

	protected function setUp(): void
	{
		$this->configuration = \Config::get('cache');
		$this->threshold = \Config::get('log_threshold');
		\Config::set('log_threshold', \Fuel::L_ALL);
		$this->cache = new \Psr_Cache('test-'.bin2hex(random_bytes(8)), array('driver' => 'file'));
	}

	protected function tearDown(): void
	{
		if ($this->cache) $this->cache->clear();
		\Config::set('cache', $this->configuration);
		\Config::set('log_threshold', $this->threshold);
	}

	public function testAdapterImplementsInterfaceAndPreservesEverySerializableValue(): void
	{
		\Config::set('cache.array_handler', 'json');
		self::assertInstanceOf(\Psr\SimpleCache\CacheInterface::class, $this->cache);
		$values = array(null, false, true, 0, -4, 2.5, '', '0', array('nested' => array(null, false)), (object) array('value' => 42));
		foreach ($values as $i => $value)
		{
			self::assertTrue($this->cache->set('key'.$i, $value));
			self::assertTrue($this->cache->has('key'.$i));
			is_object($value) ? self::assertEquals($value, $this->cache->get('key'.$i, 'miss')) : self::assertSame($value, $this->cache->get('key'.$i, 'miss'));
		}
		self::assertSame('fallback', $this->cache->get('absent', 'fallback'));
		self::assertFalse($this->cache->has('absent'));
	}

	public function testPsrNonpositiveTtlDeletesWhileLegacyZeroRemainsPersistent(): void
	{
		$this->cache->set('key', 'old');
		self::assertTrue($this->cache->set('key', 'new', 0));
		self::assertFalse($this->cache->has('key'));
		self::assertTrue($this->cache->set('key', 'new', -1));
		self::assertFalse($this->cache->has('key'));
		$legacy = \Cache::forge('psrlegacy', array('driver' => 'file'));
		$legacy->set('still present', 0);
		self::assertSame('still present', $legacy->get());
		$legacy->delete();
	}

	public function testDateIntervalsAndNullTtl(): void
	{
		self::assertTrue($this->cache->set('positive', 'yes', new \DateInterval('PT10S')));
		self::assertSame('yes', $this->cache->get('positive'));
		$negative = new \DateInterval('PT10S'); $negative->invert = 1;
		self::assertTrue($this->cache->set('positive', 'no', $negative));
		self::assertFalse($this->cache->has('positive'));
		\Config::set('cache.expiration', 1);
		self::assertTrue($this->cache->set('null', 'persistent', null));
		self::assertSame('persistent', $this->cache->get('null'));
	}

	public function testClearOnlyRemovesItsNamespace(): void
	{
		$other = new \Psr_Cache('other-'.bin2hex(random_bytes(6)), array('driver' => 'file'));
		$legacy = \Cache::forge('legacyoutside', array('driver' => 'file'));
		try
		{
			$this->cache->set('a.b', 1); $this->cache->set('a', 2);
			$other->set('a.b', 3); $legacy->set(4);
			self::assertTrue($this->cache->clear());
			self::assertFalse($this->cache->has('a.b'));
			self::assertFalse($this->cache->has('a'));
			self::assertSame(3, $other->get('a.b'));
			self::assertSame(4, $legacy->get());
		}
		finally { $other->clear(); $legacy->delete(); }
	}

	public function testBulkMethodsAcceptGeneratorsAndNumericStringKeys(): void
	{
		self::assertTrue($this->cache->setMultiple((static function () { yield 'a' => 1; yield '0' => false; })()));
		self::assertSame(array('a' => 1, '0' => false, 'b' => 'default'), $this->cache->getMultiple((static function () { yield 'a'; yield '0'; yield 'b'; })(), 'default'));
		self::assertTrue($this->cache->deleteMultiple(array('a', '0', 'missing')));
		self::assertFalse($this->cache->has('a'));
		self::assertFalse($this->cache->has('0'));
	}

	public function testBulkWriteValidatesAllKeysBeforeAnyMutation(): void
	{
		try { $this->cache->setMultiple(array('valid' => 1, 'bad/key' => 2)); self::fail('Expected invalid key'); }
		catch (\Psr\SimpleCache\InvalidArgumentException $exception) { self::assertFalse($this->cache->has('valid')); }
	}

	#[DataProvider('invalidKeys')]
	public function testInvalidKeysUsePsrException($key): void
	{
		$this->expectException(\Psr\SimpleCache\InvalidArgumentException::class);
		$this->cache->get($key);
	}

	public static function invalidKeys(): array
	{
		return array_map(static fn($key) => array($key), array('', null, 0, false, array(), new \stdClass(), 'a/b', 'a\\b', 'a:b', 'a@b', 'a{b', 'a}b', 'a(b', 'a)b', "control\0key"));
	}

	#[DataProvider('invalidTtls')]
	public function testInvalidTtlUsesPsrException($ttl): void
	{
		$this->expectException(\Psr\SimpleCache\InvalidArgumentException::class);
		$this->cache->set('key', 1, $ttl);
	}

	public static function invalidTtls(): array { return array(array(false), array('60'), array(1.5), array(array()), array(new \stdClass())); }

	public function testStorageOutageIsNotReportedAsAMiss(): void
	{
		$cache = new \Psr_Cache('outage', array('driver' => 'file', 'file' => array('path' => FUEL_TEST_TMP.'does-not-exist')));
		try { $cache->get('key', 'must not hide failure'); self::fail('Expected backend failure'); }
		catch (\Psr\SimpleCache\CacheException $error) { self::assertInstanceOf(\FuelException::class, $error->getPrevious()); }
	}

	public function testSerializationFailureIsVisibleAndDoesNotReplaceExistingValue(): void
	{
		$this->cache->set('key', 'old');
		try { $this->cache->set('key', static fn() => 'not serializable'); self::fail('Expected serialization failure'); }
		catch (\Psr\SimpleCache\CacheException $exception) { self::assertStringContainsString('Serialization', $exception->getPrevious()->getMessage()); }
		self::assertSame('old', $this->cache->get('key'));
	}

	public function testLegacyMissStillThrows(): void
	{
		$this->expectException(\CacheNotFoundException::class);
		\Cache::forge('missinglegacy', array('driver' => 'file'))->get();
	}

	public function testLoggerPreservesLevelContextAndChannel(): void
	{
		$handler = new \Monolog\Handler\TestHandler();
		$backend = new \Monolog\Logger('original', array($handler));
		$logger = new \Psr_Logger('payments', $backend);
		self::assertInstanceOf(\Psr\Log\LoggerInterface::class, $logger);
		$error = new \RuntimeException('synthetic');
		$logger->warning(new class { public function __toString(): string { return 'charge {id}'; } }, array('id' => 5, 'nested' => array(1), 'exception' => $error));
		$record = $handler->getRecords()[0];
		self::assertSame('payments', $record['channel']);
		self::assertSame(300, $record['level']);
		self::assertSame(5, $record['context']['id']);
		self::assertSame($error, $record['context']['exception']);
		self::assertSame('original', $backend->getName());
	}

	public function testLoggerHonoursThresholdAndRejectsUnknownLevels(): void
	{
		$handler = new \Monolog\Handler\TestHandler();
		$logger = new \Psr_Logger(null, new \Monolog\Logger('test', array($handler)));
		\Config::set('log_threshold', \Fuel::L_ERROR);
		$logger->info('filtered'); $logger->error('logged');
		self::assertCount(1, $handler->getRecords());
		$this->expectException(\Psr\Log\InvalidArgumentException::class);
		$logger->log('invalid-level', 'reject even when filtered');
	}

	public function testCustomPsrBackendDoesNotInitializeTheDefaultFileSink(): void
	{
		$script = 'require '.var_export(__DIR__.'/bootstrap.php', true).';'
			.'Config::set("log_threshold", Fuel::L_ALL); Config::set("log_path", FUEL_TEST_TMP."absent");'
			.'$logger = new Psr_Logger(null, new Psr\\Log\\NullLogger()); $logger->info("synthetic");'
			.'echo class_exists("Fuel\\\\Core\\\\Log", false) ? "unexpected log sink" : "ok";';
		$process = proc_open(array(PHP_BINARY, '-r', $script), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
		self::assertIsResource($process);
		$output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
		fclose($pipes[1]); fclose($pipes[2]);
		self::assertSame(0, proc_close($process), $errors);
		self::assertSame('ok', $output);
	}

	public function testExistingLogFacadeStillAcceptsStructuredAndLegacyContexts(): void
	{
		$handler = new \Monolog\Handler\TestHandler();
		\Log::instance()->pushHandler($handler);
		try
		{
			self::assertTrue(\Log::warning('legacy', 'request'));
			self::assertTrue(\Log::error('structured', array('id' => 7)));
			$records = $handler->getRecords();
			self::assertSame('request - legacy', $records[0]['message']);
			self::assertSame(array('id' => 7), $records[1]['context']);
		}
		finally { \Log::instance()->popHandler(); }
	}
}
