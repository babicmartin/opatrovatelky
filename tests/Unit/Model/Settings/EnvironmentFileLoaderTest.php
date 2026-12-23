<?php declare(strict_types=1);

namespace Tests\Unit\Model\Settings;

use App\Model\Enum\Settings\Environment;
use App\Model\Settings\EnvironmentFileLoader;
use Dotenv\Dotenv;
use Nette\Utils\FileSystem;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\PHPUnit\TestCase;

final class EnvironmentFileLoaderTest extends TestCase
{
	private string $dir;

	protected function setUp(): void
	{
		parent::setUp();

		$this->dir = sys_get_temp_dir() . '/crm-env-loader-' . bin2hex(random_bytes(6));
		FileSystem::createDir($this->dir);
	}

	protected function tearDown(): void
	{
		FileSystem::delete($this->dir);

		parent::tearDown();
	}

	#[DataProvider('provideMachineFileEnvironments')]
	public function testMachineFileChoosesTheEnvironment(string $content, Environment $expected): void
	{
		$this->write('env/.env', $content);

		self::assertSame($expected, EnvironmentFileLoader::detectEnvironment($this->dir, null));
	}

	/**
	 * Anything but an exact "development" must end in production, which never shows errors to visitors.
	 *
	 * @return iterable<string, array{string, Environment}>
	 */
	public static function provideMachineFileEnvironments(): iterable
	{
		yield 'development' => ["APP_ENV=development\n", Environment::DEVELOPMENT];
		yield 'production' => ["APP_ENV=production\n", Environment::PRODUCTION];
		yield 'missing key' => ["DB_NAME=mine\n", Environment::PRODUCTION];
		yield 'empty value' => ["APP_ENV=\n", Environment::PRODUCTION];
		yield 'typo' => ["APP_ENV=Developement\n", Environment::PRODUCTION];
		yield 'test may be switched on only by the process' => ["APP_ENV=test\n", Environment::PRODUCTION];
	}

	public function testProcessEnvironmentWinsOverTheMachineFile(): void
	{
		$this->write('env/.env', "APP_ENV=development\n");

		self::assertSame(Environment::PRODUCTION, EnvironmentFileLoader::detectEnvironment($this->dir, 'production'));
		self::assertSame(Environment::TEST, EnvironmentFileLoader::detectEnvironment($this->dir, 'test'));
		self::assertSame(Environment::PRODUCTION, EnvironmentFileLoader::detectEnvironment($this->dir, 'nonsense'));
	}

	public function testMissingMachineFileMeansProduction(): void
	{
		self::assertSame(Environment::PRODUCTION, EnvironmentFileLoader::detectEnvironment($this->dir, null));
	}

	public function testTestEnvironmentNeverReadsTheMachineFile(): void
	{
		$this->write('env/.env', "DB_PASSWORD=real-secret\nMEDIA_COOKIE_SECRET=real\n");
		$this->write('env/.env.test', "MEDIA_COOKIE_SECRET=committed\nTEST_DATABASE_USER=root\n");

		self::assertSame(
			['MEDIA_COOKIE_SECRET' => 'committed', 'TEST_DATABASE_USER' => 'root'],
			EnvironmentFileLoader::read($this->dir, Environment::TEST),
		);
	}

	public function testLocalTestFileOverridesTheCommittedOne(): void
	{
		$this->write('env/.env.test', "TEST_DATABASE_USER=root\nTEST_DATABASE_PASSWORD=\n");
		$this->write('env/.env.test.local', "TEST_DATABASE_USER=ci\n");

		self::assertSame(
			['TEST_DATABASE_USER' => 'ci', 'TEST_DATABASE_PASSWORD' => ''],
			EnvironmentFileLoader::read($this->dir, Environment::TEST),
		);
	}

	public function testMachineFileIsTheOnlySourceOutsideTests(): void
	{
		$this->write('env/.env', "DB_NAME=mine\nDB_PASSWORD=\"p=1;x #y\"\n");
		$this->write('env/.env.test', "DB_NAME=test\n");
		$this->write('env/.env.production', "DB_NAME=backup-copy\n");

		foreach ([Environment::DEVELOPMENT, Environment::PRODUCTION] as $environment) {
			self::assertSame(
				['DB_NAME' => 'mine', 'DB_PASSWORD' => 'p=1;x #y'],
				EnvironmentFileLoader::read($this->dir, $environment),
			);
		}
	}

	/**
	 * Uploading the config folder to the server must not change the server's own values.
	 */
	public function testFilesInsideTheConfigFolderAreIgnored(): void
	{
		$this->write('config/.env', "APP_ENV=development\nDB_NAME=uploaded-from-a-laptop\n");
		$this->write('config/.env.production', "DB_USER=uploaded-from-a-laptop\n");
		$this->write('env/.env', "DB_NAME=server\n");

		self::assertSame(Environment::PRODUCTION, EnvironmentFileLoader::detectEnvironment($this->dir, null));
		self::assertSame(['DB_NAME' => 'server'], EnvironmentFileLoader::read($this->dir, Environment::PRODUCTION));
	}

	public function testMissingMachineFileIsReportedByName(): void
	{
		$this->write('config/.env', "DB_NAME=old-place\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('env/.env pre prostredie "production"');
		EnvironmentFileLoader::read($this->dir, Environment::PRODUCTION);
	}

	public function testMissingTestFileIsReportedByName(): void
	{
		$this->write('env/.env', "DB_NAME=mine\n");

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('env/.env.test pre prostredie "test"');
		EnvironmentFileLoader::read($this->dir, Environment::TEST);
	}

	/**
	 * Dotenv quotes the broken line in its message, which would put the password on the screen and in the log.
	 */
	public function testSyntaxErrorDoesNotRevealTheValue(): void
	{
		$this->write('env/.env', "DB_PASSWORD=hunter2 with space\n");

		try {
			EnvironmentFileLoader::detectEnvironment($this->dir, null);
			self::fail('A broken file must be reported.');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('env/.env', $e->getMessage());
			self::assertStringNotContainsString('hunter2', print_r($e, true));
			self::assertNull($e->getPrevious());
		}
	}

	public function testProcessEnvironmentWinsAndOptionalKeysDefaultToEmpty(): void
	{
		$this->write('env/.env', "DB_NAME=from-file\nDB_USER=file-user\n");
		$process = ['DB_NAME' => 'from-process', 'UNRELATED' => 'ignored'];

		self::assertSame(
			['DB_NAME' => 'from-process', 'DB_USER' => 'file-user', 'MEDIA_COOKIE_SECRET' => ''],
			EnvironmentFileLoader::resolve(
				$this->dir,
				Environment::PRODUCTION,
				['MEDIA_COOKIE_SECRET', 'DB_USER'],
				static fn (string $key): ?string => $process[$key] ?? null,
			),
		);
	}

	public function testCommittedTestFileIsSafeToShare(): void
	{
		$values = EnvironmentFileLoader::read(dirname(__DIR__, 4), Environment::TEST);

		foreach (['TEST_DATABASE_DSN', 'TEST_DATABASE_USER', 'TEST_DATABASE_PASSWORD', 'MEDIA_COOKIE_SECRET'] as $key) {
			self::assertArrayHasKey($key, $values);
		}
		self::assertMatchesRegularExpression('~dbname=\w+_test\b~', $values['TEST_DATABASE_DSN']);
		self::assertMatchesRegularExpression('~^[A-Za-z0-9]+$~', $values['MEDIA_COOKIE_SECRET']);
		self::assertStringStartsWith('test', $values['MEDIA_COOKIE_SECRET']);
	}

	public function testCommittedTemplateNamesTheKeysAndHoldsNoValues(): void
	{
		$values = Dotenv::parse(FileSystem::read(dirname(__DIR__, 4) . '/env/.env.example'));

		foreach (['APP_ENV', 'DB_USER', 'DB_NAME', 'DB_PASSWORD', 'MEDIA_COOKIE_SECRET'] as $key) {
			self::assertArrayHasKey($key, $values);
		}
		foreach ($values as $key => $value) {
			self::assertSame('', (string) $value, $key . ' has a value in the committed template.');
		}
	}

	private function write(string $path, string $content): void
	{
		FileSystem::write($this->dir . '/' . $path, $content);
	}
}
