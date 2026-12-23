<?php declare(strict_types=1);

namespace App\Model\Settings;

/**
 * Rozpozná podľa názvu kľúča hodnotu, ktorá sa nesmie zobraziť ani zapísať do logu.
 *
 * Tracy sama skrýva iba kľúč s presným názvom „password“, nie `DB_PASSWORD` ani `MEDIA_COOKIE_SECRET`.
 */
final class SecretKeyDetector
{
	private const string SecretKeyPattern = '~pass|pwd|secret|token|(api|private)_?key~i';

	public static function isSecret(string $key): bool
	{
		return preg_match(self::SecretKeyPattern, $key) === 1;
	}
}
