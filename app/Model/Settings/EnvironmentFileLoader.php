<?php declare(strict_types=1);

namespace App\Model\Settings;

use App\Model\Enum\Settings\Environment;
use Closure;
use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use RuntimeException;

/**
 * Určí prostredie a prečíta jeho súbory .env z priečinka `env/`.
 *
 * Priorita od najvyššej:
 *   1. skutočná premenná prostredia (proces, server, CI),
 *   2. súbor stroja mimo Gitu: `env/.env`, v testoch `env/.env.test.local`,
 *   3. iba v testoch: `env/.env.test` v Gite.
 *
 * Súbory .env v priečinku `config/` sa nečítajú, takže jeho nahratie na server heslá nezmení.
 *
 * Testy nikdy nečítajú `env/.env`, takže sa nedostanú k skutočným heslám.
 */
final class EnvironmentFileLoader
{
	/** Súbor stroja s heslami, relatívne ku koreňu projektu. */
	public const string MachineFile = 'env/.env';

	public const string EnvironmentKey = 'APP_ENV';

	/**
	 * Prostredie podľa premennej procesu, inak podľa `APP_ENV` v súbore stroja.
	 *
	 * Chýbajúca alebo neznáma hodnota znamená produkciu, aby preklep na serveri nezapol vývojový režim.
	 * Testovacie prostredie smie zapnúť iba proces: jeho hodnoty sú verejné v Gite.
	 *
	 * @param ?string $processValue neprázdna hodnota `APP_ENV` zo skutočného prostredia alebo null
	 */
	public static function detectEnvironment(string $rootDir, ?string $processValue): Environment
	{
		if ($processValue !== null) {
			return Environment::tryFrom($processValue) ?? Environment::PRODUCTION;
		}

		$fileValue = self::parseFile($rootDir, self::MachineFile)[self::EnvironmentKey] ?? '';

		return $fileValue === Environment::DEVELOPMENT->value
			? Environment::DEVELOPMENT
			: Environment::PRODUCTION;
	}

	/**
	 * Súbory od najnižšej priority po najvyššiu, cesty relatívne ku koreňu projektu.
	 *
	 * @return list<array{path: string, required: bool}>
	 */
	public static function getFiles(Environment $environment): array
	{
		if ($environment === Environment::TEST) {
			return [
				['path' => 'env/.env.test', 'required' => true],
				['path' => 'env/.env.test.local', 'required' => false],
			];
		}

		return [
			['path' => self::MachineFile, 'required' => true],
		];
	}

	/**
	 * Hodnoty zo súborov bez ohľadu na premenné prostredia.
	 *
	 * @return array<string, string>
	 */
	public static function read(string $rootDir, Environment $environment): array
	{
		$values = [];

		foreach (self::getFiles($environment) as $file) {
			$fileValues = self::parseFile($rootDir, $file['path']);

			if ($fileValues === null && $file['required']) {
				throw new RuntimeException(sprintf(
					'Chýba súbor %s pre prostredie "%s". Vzor je v env/.env.example.',
					$file['path'],
					$environment->value,
				));
			}

			$values = array_replace($values, $fileValues ?? []);
		}

		return $values;
	}

	/**
	 * Výsledné hodnoty: súbory, doplnené o voliteľné kľúče a prepísané skutočným prostredím.
	 *
	 * @param list<string> $optionalKeys kľúče, ktoré smú chýbať; dostanú prázdnu hodnotu
	 * @param Closure(string): ?string $processValue neprázdna hodnota zo skutočného prostredia alebo null
	 * @return array<string, string>
	 */
	public static function resolve(
		string $rootDir,
		Environment $environment,
		array $optionalKeys,
		Closure $processValue,
	): array
	{
		$values = self::read($rootDir, $environment) + array_fill_keys($optionalKeys, '');

		foreach ($values as $key => $value) {
			$values[$key] = $processValue($key) ?? $value;
		}

		return $values;
	}

	/**
	 * @return ?array<string, string> null, keď súbor neexistuje
	 */
	private static function parseFile(string $rootDir, string $path): ?array
	{
		$file = rtrim($rootDir, '/\\') . '/' . $path;

		if (!is_file($file)) {
			return null;
		}

		try {
			$values = Dotenv::parse((string) file_get_contents($file));
		} catch (InvalidFileException) {
			// Pôvodná výnimka obsahuje časť riadku, teda aj heslo. Do logu ani na obrazovku nesmie.
			throw new RuntimeException(sprintf(
				'Súbor %s má chybný zápis. Hodnotu s medzerou alebo znakom # dajte do úvodzoviek.',
				$path,
			));
		}

		return array_map(static fn (?string $value): string => $value ?? '', $values);
	}
}
