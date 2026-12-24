<?php declare(strict_types=1);

namespace App\Model\Query\Turnus;

/**
 * Filter of the turnus list; null means the filter is not set.
 */
final readonly class TurnusListFilter
{
	/**
	 * @param bool $isSortedByDate a list sorted by a date leaves out the turnuses that already ended
	 */
	public function __construct(
		public bool $isFinished = false,
		public bool $isSortedByDate = false,
		public ?int $statusId = null,
		public ?int $countryId = null,
		public ?int $agencyId = null,
	) {
	}

	public function withoutCountry(): self
	{
		return new self($this->isFinished, $this->isSortedByDate, $this->statusId, null, $this->agencyId);
	}

	public function withoutAgency(): self
	{
		return new self($this->isFinished, $this->isSortedByDate, $this->statusId, $this->countryId, null);
	}
}
