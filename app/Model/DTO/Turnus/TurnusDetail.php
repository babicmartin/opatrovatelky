<?php declare(strict_types=1);

namespace App\Model\DTO\Turnus;

use App\Model\Enum\Babysitter\PersonType;
use DateTimeImmutable;

final readonly class TurnusDetail
{
	/**
	 * @param PersonType|null $workerType null = nobody is chosen yet, or an old card without a valid type
	 */
	public function __construct(
		public int $id,
		public int $statusId,
		public int $familyId,
		public int $babysitterId,
		public ?PersonType $workerType,
		public int $agencyId,
		public int $partnerId,
		public int $userId,
		public string $createdByName,
		public ?DateTimeImmutable $dateCreated,
		public ?DateTimeImmutable $dateFrom,
		public ?DateTimeImmutable $dateTo,
		public int $workingStatusId,
		public int $workPositionId,
		public int $statusA1Id,
		public string $preinvoiceNumber,
		public string $invoiceNumber,
		public int $invoiceStatusId,
		public string $fee,
		public string $feeAg,
		public string $feeBk,
		public string $travelCostsArrival,
		public string $travelCostsDeparture,
		public string $travelExpenses,
		public string $bonus,
		public string $holiday,
		public string $sva,
		public string $commissionComplet,
		public string $commissionPartners,
		public int $paymentPeriodPartnerId,
		public string $commission4ms,
		public int $paymentPeriodId,
		public string $remainingPayment,
		public string $notice,
		public string $complaint,
		public int $complaintStatusId,
	) {
	}

	/**
	 * Only a worker has a work position.
	 */
	public function isForWorker(): bool
	{
		return $this->workerType === PersonType::WORKER;
	}
}
