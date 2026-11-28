<?php declare(strict_types=1);

namespace Tests\Unit\Model\Utils\Time;

use App\Model\Utils\Time\TimeService;
use DateInterval;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

final class TimeServiceTest extends TestCase
{
	/**
	 * @return iterable<string, array{mixed, ?string}>
	 */
	public static function values(): iterable
	{
		yield 'time input' => ['08:30', '08:30'];
		yield 'hour without a leading zero' => ['8:05', '08:05'];
		yield 'MySQL TIME text' => ['23:59:59', '23:59'];
		yield 'midnight' => ['00:00', '00:00'];
		yield 'TIME column read by Nette Database' => [new DateInterval('PT13H45M0S'), '13:45'];
		yield 'date-time' => [new DateTimeImmutable('2026-11-28 07:10:00'), '07:10'];
		yield 'empty' => ['', null];
		yield 'null' => [null, null];
		yield 'hour 24' => ['24:00', null];
		yield 'minute 60' => ['10:60', null];
		yield 'text' => ['8 OR 1=1', null];
		yield 'interval longer than a day' => [new DateInterval('PT25H0M0S'), null];
		yield 'negative interval' => [self::negativeInterval(), null];
		yield 'number' => [830, null];
	}

	#[DataProvider('values')]
	public function testTryCreateTimeOfDay(mixed $value, ?string $expected): void
	{
		self::assertSame($expected, (new TimeService())->tryCreateTimeOfDay($value)?->format());
	}

	public function testMinutesUntilAndShortFormat(): void
	{
		$service = new TimeService();
		$from = $service->tryCreateTimeOfDay('08:00');
		$to = $service->tryCreateTimeOfDay('09:45');
		self::assertNotNull($from);
		self::assertNotNull($to);

		self::assertSame(105, $from->minutesUntil($to));
		self::assertSame(-105, $to->minutesUntil($from));
		self::assertSame('8:00', $from->formatShort());
	}

	private static function negativeInterval(): DateInterval
	{
		$interval = new DateInterval('PT1H0M0S');
		$interval->invert = 1;

		return $interval;
	}
}
