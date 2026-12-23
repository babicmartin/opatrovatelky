<?php declare(strict_types=1);

namespace Tests\Unit;

use App\Bootstrap;
use App\Model\Enum\Settings\Environment;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

/**
 * Debug mode shows source code and values to whoever caused the error, so it must stay on the developer's machine
 * even when env/.env with APP_ENV=development is uploaded to the server.
 */
final class BootstrapDebugModeTest extends TestCase
{
	/** @var array<mixed> */
	private array $server;

	protected function setUp(): void
	{
		parent::setUp();

		$this->server = $_SERVER;
	}

	protected function tearDown(): void
	{
		$_SERVER = $this->server;

		parent::tearDown();
	}

	/**
	 * @param array<string, string> $server
	 */
	#[DataProvider('provideRequests')]
	public function testDebugModeNeedsDevelopmentAndLocalRequest(
		Environment $environment,
		string $sapi,
		array $server,
		bool $expected,
	): void
	{
		unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'], $_SERVER['HTTP_FORWARDED']);
		$_SERVER = $server + $_SERVER;

		self::assertSame($expected, Bootstrap::isDebugMode($environment, $sapi));
	}

	/**
	 * @return iterable<string, array{Environment, string, array<string, string>, bool}>
	 */
	public static function provideRequests(): iterable
	{
		$local = ['REMOTE_ADDR' => '127.0.0.1'];
		$visitor = ['REMOTE_ADDR' => '203.0.113.7'];

		yield 'developer in a browser' => [Environment::DEVELOPMENT, 'apache2handler', $local, true];
		yield 'developer over IPv6' => [Environment::DEVELOPMENT, 'apache2handler', ['REMOTE_ADDR' => '::1'], true];
		yield 'developer in a console' => [Environment::DEVELOPMENT, 'cli', [], true];
		yield 'visitor of a server with the uploaded development file' => [Environment::DEVELOPMENT, 'fpm-fcgi', $visitor, false];
		yield 'visitor behind a proxy on the same server' => [
			Environment::DEVELOPMENT, 'fpm-fcgi', $local + ['HTTP_X_FORWARDED_FOR' => '203.0.113.7'], false,
		];
		yield 'production from localhost' => [Environment::PRODUCTION, 'fpm-fcgi', $local, false];
		yield 'production console' => [Environment::PRODUCTION, 'cli', [], false];
		yield 'tests' => [Environment::TEST, 'cli', $local, false];
	}
}
