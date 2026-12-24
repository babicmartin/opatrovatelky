<?php declare(strict_types=1);

namespace Tests\Support\PHPUnit;

use Nette\Database\Connection;
use Nette\Database\DriverException;
use Nette\Database\ResultSet;

/**
 * Plays two people creating a record at the same moment: the other one saves the number
 * right after the application has read the used ones.
 *
 * Host class must provide getContainer(): Nette\DI\Container (see ContainerTestCase).
 */
trait ClientNumberRaceTrait
{
	/**
	 * @param callable(): mixed $takeNumber writes through another connection than the application
	 * @param callable(): mixed $create
	 */
	protected function runWithNumberTaken(callable $takeNumber, callable $create): void
	{
		$connection = $this->getContainer()->getByType(Connection::class);
		$originalHandlers = $connection->onQuery;
		$taken = false;
		$connection->onQuery[] = static function (Connection $connection, ResultSet|DriverException $result) use ($takeNumber, &$taken): void {
			if (!$taken && str_contains((string) $result->getQueryString(), ' LIKE ')) {
				$taken = true;
				$takeNumber();
			}
		};

		try {
			$create();
		} finally {
			$connection->onQuery = $originalHandlers;
		}

		self::assertTrue($taken, 'The used numbers were not read.');
	}
}
