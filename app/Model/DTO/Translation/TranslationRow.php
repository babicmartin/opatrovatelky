<?php declare(strict_types=1);

namespace App\Model\DTO\Translation;

/**
 * Text of the babysitter's profile and its German translation.
 */
final readonly class TranslationRow
{
	public function __construct(
		public int $id,
		public string $slovak,
		public string $german,
	) {
	}
}
