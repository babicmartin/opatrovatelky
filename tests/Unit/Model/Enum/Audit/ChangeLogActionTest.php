<?php declare(strict_types=1);

namespace Tests\Unit\Model\Enum\Audit;

use App\Model\Enum\Audit\ChangeLogAction;
use Tests\Support\PHPUnit\TestCase;

final class ChangeLogActionTest extends TestCase
{
	public function testRecordedActionWinsOverTheValues(): void
	{
		foreach ([
			'created' => ChangeLogAction::CREATED,
			'uploaded' => ChangeLogAction::CREATED,
			'added' => ChangeLogAction::CREATED,
			'updated' => ChangeLogAction::UPDATED,
			'deleted' => ChangeLogAction::DELETED,
			'removed' => ChangeLogAction::DELETED,
		] as $recorded => $expected) {
			foreach ([[true, true], [true, false], [false, true], [false, false]] as [$hasOldValue, $hasNewValue]) {
				self::assertSame($expected, ChangeLogAction::resolve($recorded, $hasOldValue, $hasNewValue), $recorded);
			}
		}
	}

	public function testActionFollowsFromTheValuesWhenNoneIsRecorded(): void
	{
		foreach ([null, '', 'something else'] as $recorded) {
			self::assertSame(ChangeLogAction::CREATED, ChangeLogAction::resolve($recorded, false, true));
			self::assertSame(ChangeLogAction::DELETED, ChangeLogAction::resolve($recorded, true, false));
			self::assertSame(ChangeLogAction::UPDATED, ChangeLogAction::resolve($recorded, true, true));
			self::assertSame(ChangeLogAction::UPDATED, ChangeLogAction::resolve($recorded, false, false));
		}
	}

	public function testOptionsForTheFilter(): void
	{
		self::assertSame(['created' => 'Vytvorené', 'updated' => 'Upravené', 'deleted' => 'Vymazané'], ChangeLogAction::options());
	}
}
