<?php declare(strict_types=1);

namespace App\Model\DTO\Document;

use DateTimeImmutable;

/**
 * What the row form of a document writes.
 */
final readonly class DocumentInput
{
	/**
	 * @param int|null $statusId null = the module offers no status, the column is left alone
	 */
	public function __construct(
		public string $notice,
		public ?DateTimeImmutable $validFrom,
		public ?DateTimeImmutable $validTo,
		public ?int $statusId,
	) {
	}
}
