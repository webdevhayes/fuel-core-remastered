<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\TestCase;

abstract class AgentTestCase extends TestCase
{
	private array $server;
	private array $agentConfig;
	protected string $identifier;

	protected function setUp(): void
	{
		\Config::load('agent', true);
		$this->server = $_SERVER;
		$this->agentConfig = \Config::get('agent');
		$config = require COREPATH.'config/agent.php';
		$this->identifier = 'remaster.agent.'.bin2hex(random_bytes(6));
		$config['cache']['driver'] = 'file';
		$config['cache']['identifier'] = $this->identifier;
		$config['cache']['expiry'] = 7200;
		$config['browscap']['method'] = 'local';
		$config['browscap']['file'] = __DIR__.'/fixtures/browscap.ini';
		\Config::set('agent', $config);
		$_SERVER['HTTP_USER_AGENT'] = 'RemasterBrowser/1.5';
		AgentProbe::_init();
		AgentProbe::$downloads = 0;
		AgentProbe::$lookups = 0;
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->server;
		\Config::set('agent', $this->agentConfig);
		\Agent::_init();
	}

	protected function configure(array $changes): void
	{
		\Config::set('agent', array_replace_recursive(\Config::get('agent'), $changes));
		AgentProbe::_init();
	}

	protected function snapshot(): array
	{
		return \Cache::forge($this->identifier.'.browscap_snapshot', 'file')->get(false);
	}

	protected function makeStale(): void
	{
		$snapshot = $this->snapshot();
		$snapshot['created_at'] = time() - 86400;
		\Cache::forge($this->identifier.'.browscap_snapshot', 'file')->set($snapshot, null);
		AgentProbe::_init();
	}
}

class AgentProbe extends \Fuel\Core\Agent
{
	public static int $downloads = 0;
	public static int $lookups = 0;

	protected static function download_browscap()
	{
		++static::$downloads;
		return parent::download_browscap();
	}

	protected static function get_from_browscap()
	{
		++static::$lookups;
		return parent::get_from_browscap();
	}
}
