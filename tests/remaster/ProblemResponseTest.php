<?php

namespace Fuel\Core\Tests\Remaster;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProblemResponseTest extends TestCase
{
	private $config;
	private bool $cli;
	private array $server;

	protected function setUp(): void
	{
		$this->config = \Config::get('errors.problem_details');
		$this->cli = \Fuel::$is_cli;
		$this->server = $_SERVER;
		\Fuel::$is_cli = false;
		\Config::set('errors.problem_details', array('enabled' => true, 'allow_wildcards' => false));
	}

	protected function tearDown(): void
	{
		\Config::set('errors.problem_details', $this->config);
		\Fuel::$is_cli = $this->cli;
		$_SERVER = $this->server;
	}

	public static function acceptHeaders(): array
	{
		return array(
			array('application/problem+json', true), array('application/json', true),
			array('APPLICATION/PROBLEM+JSON', true), array('application/json; charset=utf-8', true),
			array('text/html', false), array('*/*', false), array('application/*', false), array('', false),
			array('application/json;q=0', false), array('application/problem+json;q=0,*/*;q=1', false),
			array('application/problem+json;q=0,application/json;q=1', false),
			array('text/html;q=1,application/json;q=0.8', false),
			array('text/html;q=0.8,application/json;q=1', true),
			array('application/problem+json;q=0.9,application/*;q=1', true),
			array('application/problem+json;q=garbage', false), array('application/problem+json;q=2', false),
			array('application/problem+json;q=0,application/problem+json;q=1', false),
		);
	}

	#[DataProvider('acceptHeaders')]
	public function testNegotiationRequiresExplicitJsonAndHonorsQuality(string $accept, bool $expected): void
	{
		self::assertSame($expected, \Http_Problem::should_render($accept));
	}

	public function testWildcardModeAndDisabledModeAreExplicit(): void
	{
		\Config::set('errors.problem_details.allow_wildcards', true);
		self::assertTrue(\Http_Problem::should_render('*/*'));
		self::assertTrue(\Http_Problem::should_render(''));
		self::assertFalse(\Http_Problem::should_render('application/problem+json;q=0,*/*'));
		\Config::set('errors.problem_details.enabled', false);
		self::assertFalse(\Http_Problem::should_render('application/problem+json'));
		\Config::set('errors.problem_details.enabled', true);
		\Fuel::$is_cli = true;
		self::assertFalse(\Http_Problem::should_render('application/problem+json'));
	}

	public function testBuiltInExceptionsAreRedactedEvenInDevelopment(): void
	{
		$_SERVER['HTTP_ACCEPT'] = 'application/problem+json';
		foreach (array(400 => \HttpBadRequestException::class, 403 => \HttpNoAccessException::class, 404 => \HttpNotFoundException::class, 500 => \HttpServerErrorException::class) as $status => $class)
		{
			$response = (new $class('secret SQL path token'))->response();
			self::assertSame($status, $response->status);
			self::assertSame(array('type' => 'about:blank', 'title' => \Response::$statuses[$status], 'status' => $status), json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR));
			self::assertSame('application/problem+json', $response->get_header('Content-Type'));
			self::assertSame('Accept', $response->get_header('Vary'));
			self::assertStringNotContainsString('secret', $response->body());
		}
	}

	public function testExplicitProblemMembersAndExtensionsRemainAvailable(): void
	{
		$response = \Http_Problem::response(422, array('type' => 'https://example.test/problems/validation', 'title' => 'Invalid request', 'detail' => 'Choose an available option.', 'instance' => '/errors/opaque-id', 'errors' => array(array('pointer' => '/choice'))));
		$body = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
		self::assertSame(422, $body['status']);
		self::assertSame('Invalid request', $body['title']);
		self::assertSame(array(array('pointer' => '/choice')), $body['errors']);
		self::assertSame('no-store', $response->get_header('Cache-Control'));
	}

	public function testMismatchedProblemStatusIsRejected(): void
	{
		$this->expectException(\InvalidArgumentException::class);
		\Http_Problem::response(404, array('status' => 200));
	}

	public function testExistingHtmlResponseIsPreservedWhenNotNegotiated(): void
	{
		$_SERVER['HTTP_ACCEPT'] = 'text/html';
		$response = (new \HttpNotFoundException('Public message'))->response();
		self::assertSame(404, $response->status);
		self::assertInstanceOf(\View::class, $response->body());
		self::assertNull($response->get_header('Content-Type'));
	}
}
