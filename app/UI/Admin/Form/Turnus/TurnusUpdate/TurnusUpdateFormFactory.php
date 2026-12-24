<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Turnus\TurnusUpdate;

use App\Model\DTO\Turnus\TurnusDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use DateTimeImmutable;
use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class TurnusUpdateFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<int, string> $statusOptions
	 * @param array<int, string> $familyOptions
	 * @param array<int, string> $babysitterOptions
	 * @param array<int, string> $userOptions
	 * @param array<int, string> $agencyOptions
	 * @param array<int, string> $partnerOptions
	 * @param array<int, string> $workingStatusOptions
	 * @param array<int, string> $workPositionOptions
	 * @param array<int, string> $invoiceStatusOptions
	 * @param array<int, string> $paymentPeriodOptions
	 * @param array<int, string> $complaintStatusOptions
	 */
	public function create(
		TurnusDetail $turnus,
		array $statusOptions,
		array $familyOptions,
		array $babysitterOptions,
		array $userOptions,
		array $agencyOptions,
		array $partnerOptions,
		array $workingStatusOptions,
		array $workPositionOptions,
		array $invoiceStatusOptions,
		array $paymentPeriodOptions,
		array $complaintStatusOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::TURNUS->value)) {
			throw new ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('turnus-update-form', $turnus->id);
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($turnus->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('familyId', 'Rodina', $familyOptions)
			->setDefaultValue($turnus->familyId)
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');
		$form->addSelect('babysitterId', 'Opatrovateľka', $babysitterOptions)
			->setDefaultValue($turnus->babysitterId)
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');
		$this->addDate($form, 'dateFrom', 'Nástup', $turnus->dateFrom);
		$this->addDate($form, 'dateTo', 'Ukončenie', $turnus->dateTo);
		$form->addSelect('userId', 'Spracováva', $userOptions)
			->setDefaultValue($turnus->userId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('agencyId', 'Agentúra', $agencyOptions)
			->setDefaultValue($turnus->agencyId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('partnerId', 'Partner', $partnerOptions)
			->setDefaultValue($turnus->partnerId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('workingStatus', 'Status zamestnanca', $workingStatusOptions)
			->setDefaultValue($turnus->workingStatusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		if ($turnus->isForWorker()) {
			$form->addSelect('workPositionId', 'Pracovná pozícia', $workPositionOptions)
				->setDefaultValue($turnus->workPositionId)
				->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		} else {
			$form->addHidden('workPositionId', (string) $turnus->workPositionId);
		}
		$this->addText($form, 'preinvoiceNumber', 'Číslo PFA', $turnus->preinvoiceNumber);
		$this->addText($form, 'invoiceNumber', 'Číslo FA', $turnus->invoiceNumber);
		$form->addSelect('invoiceStatus', 'Status FA', $invoiceStatusOptions)
			->setDefaultValue($turnus->invoiceStatusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$this->addText($form, 'fee', 'Honorár DLV', $turnus->fee);
		$this->addText($form, 'feeAg', 'Honorár AG', $turnus->feeAg);
		$this->addText($form, 'feeBk', 'Honorár BK', $turnus->feeBk);
		$this->addText($form, 'travelCostsArrival', 'Suma - príchod', $turnus->travelCostsArrival);
		$this->addText($form, 'travelCostsDeparture', 'Suma - odchod', $turnus->travelCostsDeparture);
		$this->addText($form, 'travelExpenses', 'Cestovné', $turnus->travelExpenses);
		$this->addText($form, 'bonus', 'Bonus', $turnus->bonus);
		$this->addText($form, 'holiday', 'Sviatky', $turnus->holiday);
		$this->addText($form, 'sva', 'SVA', $turnus->sva);
		$this->addText($form, 'commissionComplet', 'Provízia - komplet', $turnus->commissionComplet);
		$this->addText($form, 'commissionPartners', 'Partneri', $turnus->commissionPartners);
		$form->addSelect('paymentPeriodPartner', 'Platba', $paymentPeriodOptions)
			->setDefaultValue($turnus->paymentPeriodPartnerId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$this->addText($form, 'commission4ms', '4MS', $turnus->commission4ms);
		$form->addSelect('paymentPeriod', 'Platba', $paymentPeriodOptions)
			->setDefaultValue($turnus->paymentPeriodId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$this->addText($form, 'remainingPayment', 'Zostávajúca platba', $turnus->remainingPayment);
		$form->addTextArea('notice', 'Poznámka')
			->setDefaultValue($turnus->notice)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h150');
		$form->addTextArea('complaint', 'Reklamácia')
			->setDefaultValue($turnus->complaint)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h150');
		$form->addSelect('complaintStatus', 'Status Reklamácie', $complaintStatusOptions)
			->setDefaultValue($turnus->complaintStatusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		return $form;
	}

	/**
	 * Saved field by field, which also logs who changed what (SEC-038).
	 *
	 * @param array<int, string> $statusA1Options
	 */
	public function createStatusA1(TurnusDetail $turnus, array $statusA1Options): Form
	{
		if (!$this->user->isAllowed(Resource::TURNUS->value)) {
			throw new ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('turnus-status-a1-form', $turnus->id);
		$form->addSelect('statusA1', 'Status A1', $statusA1Options)
			->setDefaultValue($turnus->statusA1Id)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		return $form;
	}

	private function addText(Form $form, string $name, string $label, string $value): void
	{
		$form->addText($name, $label)
			->setDefaultValue($value)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
	}

	private function addDate(Form $form, string $name, string $label, ?DateTimeImmutable $value): void
	{
		$form->addText($name, $label)
			->setDefaultValue($value?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
	}
}
