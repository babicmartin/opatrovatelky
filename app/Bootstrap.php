<?php

declare(strict_types=1);

namespace App;

use App\Model\Enum\Settings\Environment;
use App\Model\Settings\EnvironmentFileLoader;
use App\Model\Settings\SecretKeyDetector;
use Nette\Bootstrap\Configurator;
use Tracy\Debugger;


class Bootstrap
{
	/**
	 * Kľúče, ktoré v súboroch .env smú chýbať. Kontajner dostane prázdnu hodnotu namiesto pádu,
	 * napríklad keď sa nasadí kód skôr, než sa na hostingu doplní nový kľúč.
	 */
	private const array OptionalEnvironmentKeys = ['MEDIA_COOKIE_SECRET'];

	public static function boot(): Configurator
	{
		$configurator = new Configurator;
		$appDir = dirname(__DIR__);

		$environment = EnvironmentFileLoader::detectEnvironment(
			$appDir,
			self::getEnvironmentValue(EnvironmentFileLoader::EnvironmentKey),
		);

		self::loadEnvironment($environment);

		$configurator->setDebugMode(self::isDebugMode($environment, PHP_SAPI));

		$configurator->enableTracy($appDir . '/log');
		Debugger::getBlueScreen()->scrubber = SecretKeyDetector::isSecret(...);
		$configurator->setTempDirectory($environment === Environment::TEST ? $appDir . '/temp/test' : $appDir . '/temp');

		$configurator->createRobotLoader()
			->addDirectory(__DIR__)
			->register();

		$configurator->addConfig($appDir . '/config/includes.neon');

		$configurator->addConfig($appDir . '/config/' . $environment->value . '/database.neon');
		$configurator->addConfig($appDir . '/config/' . $environment->value . '/setup.neon');

		$configurator->addDynamicParameters(['env' => $_ENV]);

		return $configurator;
	}

	/**
	 * Vývojový režim ukazuje chyby aj s kódom, preto nestačí samotné `APP_ENV=development`:
	 * keby sa env/.env z localhostu dostal na server, návštevník zvonka ladenie neuvidí.
	 */
	public static function isDebugMode(Environment $environment, string $sapi): bool
	{
		return $environment === Environment::DEVELOPMENT
			&& ($sapi === 'cli' || Configurator::detectDebugMode());
	}

	/**
	 * Načíta súbory z env/ pre dané prostredie do $_ENV.
	 * Ktoré súbory a v akom poradí, určuje EnvironmentFileLoader.
	 *
	 * Do $_SERVER sa hodnoty nezapisujú: Tracy ho v chybovej stránke vypisuje celý.
	 */
	public static function loadEnvironment(Environment $environment): void
	{
		$values = EnvironmentFileLoader::resolve(
			dirname(__DIR__),
			$environment,
			self::OptionalEnvironmentKeys,
			self::getEnvironmentValue(...),
		);
		$values[EnvironmentFileLoader::EnvironmentKey] = $environment->value;

		foreach ($values as $key => $value) {
			$_ENV[$key] = $value;
		}
	}

	private static function getEnvironmentValue(string $key): ?string
	{
		$values = [
			$_ENV[$key] ?? null,
			$_SERVER[$key] ?? null,
			getenv($key),
		];

		foreach ($values as $value) {
			if (is_string($value) && $value !== '') {
				return $value;
			}
		}

		return null;
	}
}
