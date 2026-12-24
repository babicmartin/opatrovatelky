<?php declare(strict_types=1);

namespace Tests\Unit\Model\Enum\Audit;

use App\Model\Enum\Audit\ChangeLogContext;
use App\Model\Enum\Audit\ChangeLogSection;
use Tests\Support\PHPUnit\TestCase;

final class ChangeLogSectionTest extends TestCase
{
	public function testEveryKnownContextBelongsToASection(): void
	{
		foreach (ChangeLogContext::cases() as $context) {
			self::assertNotNull(ChangeLogSection::fromContext($context->value), $context->value);
		}
	}

	public function testContextIsMatchedByItsPrefixOrAsAWhole(): void
	{
		foreach ([
			'babysitter.address' => ChangeLogSection::BABYSITTER,
			'babysitter.new' => ChangeLogSection::BABYSITTER,
			'documents.babysitter' => ChangeLogSection::BABYSITTER,
			'documents.turnus' => ChangeLogSection::TURNUS,
			'missingRegistry.row' => ChangeLogSection::MISSING_REGISTRY,
			'country.image' => ChangeLogSection::SETTINGS,
			'translation.update' => ChangeLogSection::SETTINGS,
			'documents.babysitter.x' => null,
			'babysitter' => null,
			'babysitters.address' => null,
			'' => null,
		] as $context => $expected) {
			self::assertSame($expected, ChangeLogSection::fromContext($context), $context);
		}
	}
}
