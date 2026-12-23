<?php declare(strict_types=1);

namespace Tests\Unit\Model\Query;

use App\Model\Query\SqlConditions;
use Tests\Support\PHPUnit\TestCase;

final class SqlConditionsTest extends TestCase
{
	public function testNoConditionMatchesEverything(): void
	{
		$literal = (new SqlConditions())->toLiteral();

		self::assertSame('1 = 1', (string) $literal);
		self::assertSame([], $literal->getParameters());
	}

	public function testConditionsAreJoinedByAndWithParametersInTheSameOrder(): void
	{
		$literal = (new SqlConditions())
			->add('f.deleted = 0')
			->add('f.date BETWEEN ? AND ?', '2026-01-01', '2026-12-31')
			->equalIfSet('f.status', 3)
			->startsWithIfSet('f.surname', 'Ko')
			->toLiteral();

		self::assertSame('f.deleted = 0 AND f.date BETWEEN ? AND ? AND f.status = ? AND f.surname LIKE ?', (string) $literal);
		self::assertSame(['2026-01-01', '2026-12-31', 3, 'Ko%'], $literal->getParameters());
	}

	public function testFilterThatIsNotSetAddsNothing(): void
	{
		$literal = (new SqlConditions())
			->equalIfSet('f.status', null)
			->equalIfSet('f.city', '')
			->startsWithIfSet('f.surname', null)
			->startsWithIfSet('f.surname', '')
			->toLiteral();

		self::assertSame('1 = 1', (string) $literal);
	}

	public function testZeroIsAValue(): void
	{
		$literal = (new SqlConditions())->equalIfSet('f.partner_id', 0)->toLiteral();

		self::assertSame('f.partner_id = ?', (string) $literal);
		self::assertSame([0], $literal->getParameters());
	}

	public function testValueNeverBecomesPartOfTheSql(): void
	{
		$value = "x' OR 1=1 -- ";
		$literal = (new SqlConditions())->equalIfSet('f.city', $value)->toLiteral();

		self::assertSame('f.city = ?', (string) $literal);
		self::assertSame([$value], $literal->getParameters());
	}
}
