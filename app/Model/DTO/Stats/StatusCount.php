<?php declare(strict_types=1);

namespace App\Model\DTO\Stats;

final readonly class StatusCount
{
	public function __construct(
		public int $id,
		public string $title,
		public string $color,
		public int $count,
	) {
	}
}
