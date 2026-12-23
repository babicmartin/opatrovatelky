<?php declare(strict_types=1);

namespace App\Model\DTO\Family;

final readonly class FamilyLastRow
{
	public function __construct(
		public int $id,
		public string $name,
		public string $surname,
		public int $statusId,
		public string $statusLabel,
		public string $statusColor,
	) {
	}
}
