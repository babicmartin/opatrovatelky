<?php declare(strict_types=1);

namespace Tests\Unit\Model\Enum\Audit;

use App\Model\Enum\Audit\ChangeLogEntityType;
use Tests\Support\PHPUnit\TestCase;

final class ChangeLogEntityTypeTest extends TestCase
{
	public function testEveryTableLeadsToOneType(): void
	{
		$tables = array_merge(...array_map(static fn (ChangeLogEntityType $type): array => $type->tables(), ChangeLogEntityType::cases()));

		self::assertSame(array_unique($tables), $tables);
		foreach (ChangeLogEntityType::cases() as $type) {
			foreach ($type->tables() as $table) {
				self::assertSame($type, ChangeLogEntityType::fromTable($table), $table);
			}
		}
		self::assertNull(ChangeLogEntityType::fromTable('sn_unknown'));
	}

	public function testListsOfTheBabysitterBelongToHer(): void
	{
		foreach (['sn_babysitter_disease', 'sn_babysitter_qualification', 'sn_babysitter_position_preference'] as $table) {
			self::assertSame(ChangeLogEntityType::BABYSITTER, ChangeLogEntityType::fromTable($table));
		}
	}

	public function testOwnerOfADocumentFollowsFromItsDirectory(): void
	{
		self::assertSame(ChangeLogEntityType::BABYSITTER, ChangeLogEntityType::fromDocumentDirectory('babysitters'));
		self::assertSame(ChangeLogEntityType::FAMILY, ChangeLogEntityType::fromDocumentDirectory('families-orders'));
		self::assertSame(ChangeLogEntityType::FAMILY, ChangeLogEntityType::fromDocumentDirectory('families-contracts'));
		self::assertSame(ChangeLogEntityType::PARTNER, ChangeLogEntityType::fromDocumentDirectory('partners'));
		self::assertSame(ChangeLogEntityType::AGENCY, ChangeLogEntityType::fromDocumentDirectory('agencies'));
		self::assertSame(ChangeLogEntityType::TURNUS, ChangeLogEntityType::fromDocumentDirectory('turnus'));
		self::assertNull(ChangeLogEntityType::fromDocumentDirectory('users'));
	}
}
