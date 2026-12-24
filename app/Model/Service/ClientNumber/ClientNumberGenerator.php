<?php declare(strict_types=1);

namespace App\Model\Service\ClientNumber;

use Nette\Database\UniqueConstraintViolationException;

/**
 * Number of a babysitter or a family: letters of the module, the year and the order within the year (OP26001).
 *
 * The unique index of the table is what keeps two records created at the same moment from sharing a number.
 */
final readonly class ClientNumberGenerator
{
	private const int INDEX_LENGTH = 3;
	private const int MAX_ATTEMPTS = 5;

	/**
	 * Saves the first free number of this year. When somebody else takes it before it is saved,
	 * the used numbers are read again and the next free one is tried.
	 *
	 * @param callable(string $prefix): array<string> $findUsedNumbers deleted records included
	 * @param callable(string $number): mixed $save
	 */
	public function assign(string $module, callable $findUsedNumbers, callable $save): void
	{
		$prefix = $this->createPrefix($module);
		for ($attempt = 1; ; $attempt++) {
			try {
				$save($this->findFirstFree($prefix, $findUsedNumbers($prefix)));

				return;
			} catch (UniqueConstraintViolationException $e) {
				if ($attempt === self::MAX_ATTEMPTS) {
					throw $e;
				}
			}
		}
	}

	/**
	 * @return string what all numbers of this year begin with
	 */
	public function createPrefix(string $module): string
	{
		return $module . date('y');
	}

	/**
	 * The first free number, so a gap after a changed number is filled.
	 *
	 * @param array<string> $usedNumbers numbers that begin with the prefix, deleted records included
	 */
	public function findFirstFree(string $prefix, array $usedNumbers): string
	{
		// The database compares the column the same way, without the case and the spaces at the end.
		$used = array_flip(array_map(static fn (string $number): string => mb_strtoupper(rtrim($number, ' ')), $usedNumbers));

		$index = 1;
		do {
			$number = $prefix . str_pad((string) $index++, self::INDEX_LENGTH, '0', STR_PAD_LEFT);
		} while (isset($used[$number]));

		return $number;
	}
}
