<?php declare(strict_types=1);

namespace Tests\Unit\Model\Query;

use App\Model\Query\PageRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PHPUnit\TestCase;

final class PageRequestTest extends TestCase
{
	/** @return iterable<string, array{int, int, int, int}> page, items per page, total count, expected offset */
	public static function offsets(): iterable
	{
		yield 'first page' => [1, 50, 120, 0];
		yield 'middle page' => [2, 50, 120, 50];
		yield 'last page' => [3, 50, 120, 100];
		yield 'past the end' => [9, 50, 120, 100];
		yield 'last page is full' => [3, 50, 100, 50];
		yield 'empty list' => [4, 50, 0, 0];
		yield 'zero page' => [0, 50, 120, 0];
		yield 'negative page' => [-3, 50, 120, 0];
		yield 'zero items per page' => [2, 0, 3, 1];
	}

	#[DataProvider('offsets')]
	public function testPagePastTheEndResolvesToTheLastOne(int $page, int $itemsPerPage, int $totalCount, int $expected): void
	{
		self::assertSame($expected, (new PageRequest($page, $itemsPerPage))->getOffset($totalCount));
	}
}
