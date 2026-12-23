<?php declare(strict_types=1);

namespace App\Model\DTO\Stats;

final readonly class ManagerCount
{
	public function __construct(
		public int $id,
		public string $name,
		public string $secondName,
		public int $count,
	) {
	}
}
