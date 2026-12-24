<?php declare(strict_types=1);

namespace Tests\Unit\Model\Query;

use App\Model\Query\SqlConditions;
use DateTimeImmutable;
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
			->containsIfSet(['f.surname', 'f.name'], null)
			->containsIfSet(['f.surname', 'f.name'], '')
			->betweenDaysIfSet('f.created', null, null)
			->toLiteral();

		self::assertSame('1 = 1', (string) $literal);
	}

	public function testTextIsSearchedInAnyOfTheColumns(): void
	{
		$literal = (new SqlConditions())
			->add('f.deleted = 0')
			->containsIfSet(['f.surname', 'f.name'], 'Ko')
			->containsIfSet(['f.city'], '0')
			->toLiteral();

		self::assertSame('f.deleted = 0 AND (f.surname LIKE ? OR f.name LIKE ?) AND (f.city LIKE ?)', (string) $literal);
		self::assertSame(['%Ko%', '%Ko%', '%0%'], $literal->getParameters());
	}

	public function testBothDaysOfAPeriodAreIncluded(): void
	{
		$from = new DateTimeImmutable('2026-06-01 13:00:00');
		$to = new DateTimeImmutable('2026-06-02 13:00:00');
		$literal = (new SqlConditions())->betweenDaysIfSet('l.created_at', $from, $to)->toLiteral();

		self::assertSame('l.created_at >= ? AND l.created_at <= ?', (string) $literal);
		self::assertSame(['2026-06-01 00:00:00', '2026-06-02 23:59:59'], $literal->getParameters());
		self::assertSame('l.created_at >= ?', (string) (new SqlConditions())->betweenDaysIfSet('l.created_at', $from, null)->toLiteral());
		self::assertSame('l.created_at <= ?', (string) (new SqlConditions())->betweenDaysIfSet('l.created_at', null, $to)->toLiteral());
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
