<?php declare(strict_types=1);

namespace Tests\Support\PHPUnit;

use Nette\Database\Connection;
use Nette\Database\DriverException;
use Nette\Database\ResultSet;

/**
 * Counts the SELECTs the application sends to the database while a callback runs.
 * Queries that only read the table structure depend on the cache, so they are not counted.
 *
 * Host class must provide getContainer(): Nette\DI\Container (see ContainerTestCase).
 */
trait QueryCounter
{
	/**
	 * @param callable(): mixed $callback
	 */
	protected function countSelects(callable $callback): int
	{
		$connection = $this->getContainer()->getByType(Connection::class);
		$originalHandlers = $connection->onQuery;
		$count = 0;
		$connection->onQuery[] = static function (Connection $connection, ResultSet|DriverException $result) use (&$count): void {
			$sql = (string) $result->getQueryString();
			if (preg_match('~^\s*SELECT\b~i', $sql) === 1 && stripos($sql, 'information_schema') === false) {
				$count++;
			}
		};

		try {
			$callback();
		} finally {
			$connection->onQuery = $originalHandlers;
		}

		return $count;
	}
}
