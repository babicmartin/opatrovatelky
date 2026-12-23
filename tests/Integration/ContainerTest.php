<?php declare(strict_types=1);

namespace Tests\Integration;

use App\Model\Enum\Settings\Environment;
use App\Model\Settings\EnvironmentFileLoader;
use App\Model\Utils\String\StringService;
use Nette\Application\Routers\RouteList;
use Tests\Support\PHPUnit\ContainerTestCase;
use Tracy\Debugger;

final class ContainerTest extends ContainerTestCase
{
	public function testContainerBootsInTestEnvironment(): void
	{
		$container = $this->getContainer();

		self::assertSame('test', $_ENV['APP_ENV']);
		self::assertInstanceOf(StringService::class, $container->getByType(StringService::class));
		self::assertInstanceOf(RouteList::class, $container->getByType(RouteList::class));
	}

	public function testTestEnvironmentUsesOnlyTheCommittedTestValues(): void
	{
		$this->getContainer();
		$committed = EnvironmentFileLoader::read(dirname(__DIR__, 2), Environment::TEST);

		self::assertSame($committed['MEDIA_COOKIE_SECRET'], $_ENV['MEDIA_COOKIE_SECRET']);
		// keys that exist only in the machine's env/.env must never reach a test run
		foreach (['DB_USER', 'DB_NAME', 'DB_PASSWORD', 'CRM_AI_USER', 'CRM_AI_PASSWORD'] as $key) {
			self::assertArrayNotHasKey($key, $_ENV, $key . ' leaked from env/.env into the test environment.');
		}
	}

	/**
	 * Tracy prints the whole $_SERVER on its error page and into log/exception-*.html.
	 */
	public function testValuesFromEnvironmentFilesStayOutOfTheServerArray(): void
	{
		$this->getContainer();
		$values = EnvironmentFileLoader::read(dirname(__DIR__, 2), Environment::TEST);

		// a real process variable (TEST_DATABASE_DSN of a separate test database) gets into $_SERVER from PHP itself
		$fromFilesOnly = array_filter(array_keys($values), static fn (string $key): bool => getenv($key) === false);
		self::assertContains('MEDIA_COOKIE_SECRET', $fromFilesOnly);
		foreach ($fromFilesOnly as $key) {
			self::assertArrayNotHasKey($key, $_SERVER);
		}

		$html = Debugger::getBlueScreen()->getDumper()($_ENV, 'env');
		self::assertStringContainsString('MEDIA_COOKIE_SECRET', $html);
		self::assertStringNotContainsString($values['MEDIA_COOKIE_SECRET'], $html);
	}
}
