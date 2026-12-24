<?php declare(strict_types=1);

namespace Tests\Unit\Model\Service\ClientNumber;

use App\Model\Service\ClientNumber\ClientNumberGenerator;
use Nette\Database\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

final class ClientNumberGeneratorTest extends TestCase
{
	public function testPrefixIsTheModuleAndTheYear(): void
	{
		self::assertSame('OP' . date('y'), (new ClientNumberGenerator())->createPrefix('OP'));
	}

	/** @return array<string, array{list<string>, string}> */
	public static function usedNumbers(): array
	{
		$first999 = array_map(static fn (int $index): string => 'OP26' . str_pad((string) $index, 3, '0', STR_PAD_LEFT), range(1, 999));

		return [
			'the first one of the year' => [[], 'OP26001'],
			'the next one' => [['OP26001', 'OP26002'], 'OP26003'],
			'a gap is filled' => [['OP26003', 'OP26001'], 'OP26002'],
			'the beginning is filled too' => [['OP26002'], 'OP26001'],
			'other letter case and spaces at the end' => [['op26001', 'OP26002  '], 'OP26003'],
			'a number of another format takes nothing' => [['OP26', 'OP261', 'OP26-001', 'OP260011'], 'OP26001'],
			'more than 999 in a year' => [$first999, 'OP261000'],
		];
	}

	public function testNumberRefusedByTheDatabaseIsReplacedByTheNextFreeOne(): void
	{
		$prefix = 'OP' . date('y');
		$used = [];
		$tried = [];

		(new ClientNumberGenerator())->assign('OP', static function (string $wanted) use (&$used, $prefix): array {
			self::assertSame($prefix, $wanted);

			return $used;
		}, static function (string $number) use (&$used, &$tried): void {
			$tried[] = $number;
			if (count($tried) < 3) {
				$used[] = $number;

				throw new UniqueConstraintViolationException('Duplicate entry');
			}
		});

		self::assertSame([$prefix . '001', $prefix . '002', $prefix . '003'], $tried);
	}

	public function testItGivesUpWhenTheDatabaseKeepsRefusing(): void
	{
		$attempts = 0;

		try {
			(new ClientNumberGenerator())->assign('OP', static fn (): array => [], static function () use (&$attempts): void {
				$attempts++;

				throw new UniqueConstraintViolationException('Duplicate entry');
			});
			self::fail('The error of the database must not be hidden.');
		} catch (UniqueConstraintViolationException) {
			self::assertSame(5, $attempts);
		}
	}

	/** @param list<string> $usedNumbers */
	#[DataProvider('usedNumbers')]
	public function testFirstFreeNumber(array $usedNumbers, string $expected): void
	{
		self::assertSame($expected, (new ClientNumberGenerator())->findFirstFree('OP26', $usedNumbers));
	}
}
