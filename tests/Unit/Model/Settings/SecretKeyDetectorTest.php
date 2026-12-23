<?php declare(strict_types=1);

namespace Tests\Unit\Model\Settings;

use App\Model\Settings\SecretKeyDetector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;
use Tracy\BlueScreen;

final class SecretKeyDetectorTest extends TestCase
{
	#[DataProvider('provideSecretKeys')]
	public function testSecretKeysAreHiddenOnTheTracyErrorPage(string $key): void
	{
		$blueScreen = new BlueScreen;
		$blueScreen->scrubber = SecretKeyDetector::isSecret(...);
		$dump = $blueScreen->getDumper();

		self::assertTrue(SecretKeyDetector::isSecret($key));
		self::assertStringNotContainsString('leaked-value', $dump('leaked-value', $key));
		// the container carries all values in its "env" parameter
		self::assertStringNotContainsString('leaked-value', $dump(['env' => [$key => 'leaked-value']], 'parameters'));
	}

	/**
	 * @return iterable<string, array{string}>
	 */
	public static function provideSecretKeys(): iterable
	{
		foreach (['DB_PASSWORD', 'TEST_DATABASE_PASSWORD', 'CRM_AI_PASSWORD', 'MAIL_PASSWORD', 'MEDIA_COOKIE_SECRET', 'API_KEY', 'accessToken', 'password'] as $key) {
			yield $key => [$key];
		}
	}

	public function testOrdinaryKeysStayReadable(): void
	{
		foreach (['APP_ENV', 'DB_NAME', 'DB_USER', 'REQUEST_URI', 'id', 'monkey'] as $key) {
			self::assertFalse(SecretKeyDetector::isSecret($key), $key);
		}
	}
}
