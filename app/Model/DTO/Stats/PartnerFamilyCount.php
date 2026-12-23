<?php declare(strict_types=1);

namespace App\Model\DTO\Stats;

final readonly class PartnerFamilyCount
{
	public function __construct(
		public int $id,
		public string $name,
		public int $count,
	) {
	}
}
