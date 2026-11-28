<?php declare(strict_types=1);

namespace App\Model\Settings;

use App\Model\Enum\Settings\Environment;
use Closure;
use Dotenv\Dotenv;
use RuntimeException;

/**
 * Číta súbory .env podľa prostredia.
 *
 * Priorita od najvyššej:
 *   1. skutočná premenná prostredia (proces, server, CI),
 *   2. súbor stroja mimo Gitu: `env/.env`, v testoch `config/.env.test.local`,
 *   3. spoločné hodnoty v Gite: `config/.env.<prostredie>`.
 *
 * Súbor stroja leží mimo `config/`, aby ho nahratie priečinka `config/` na server neprepísalo.
 * Starý `config/.env` sa už nečíta.
 *
 * Testy nikdy nečítajú `env/.env`, takže sa nedostanú k skutočným heslám.
 */
final class EnvironmentFileLoader
{
	/** Súbor stroja s heslami, relatívne ku koreňu projektu. */
	public const string MachineFile = 'env/.env';

	/**
	 * Súbory od najnižšej priority po najvyššiu, cesty relatívne ku koreňu projektu.
	 *
	 * @return list<array{path: string, required: bool}>
	 */
	public static function getFiles(Environment $environment): array
	{
		if ($environment === Environment::TEST) {
			return [
				['path' => 'config/.env.test', 'required' => true],
				['path' => 'config/.env.test.local', 'required' => false],
			];
		}

		return [
			['path' => 'config/.env.' . $environment->value, 'required' => false],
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
			$path = rtrim($rootDir, '/\\') . '/' . $file['path'];

			if (!is_file($path)) {
				if ($file['required']) {
					throw new RuntimeException(sprintf(
						'Chýba súbor %s pre prostredie "%s". Vzor je v config/.env.example.',
						$file['path'],
						$environment->value,
					));
				}

				continue;
			}

			foreach (Dotenv::parse((string) file_get_contents($path)) as $key => $value) {
				$values[$key] = $value ?? '';
			}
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
}
