<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyInfo;

use App\Model\DTO\Family\FamilyDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class FamilyInfoFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<int, string> $typeOptions
	 * @param array<int, string> $partnerOptions
	 * @param array<int, string> $userOptions
	 * @param array<int, string> $statusOptions
	 * @param array<int, string> $documentStatusOptions
	 * @param array<int, string> $workStatusOptions
	 */
	public function create(
		FamilyDetail $family,
		array $typeOptions,
		array $partnerOptions,
		array $userOptions,
		array $statusOptions,
		array $documentStatusOptions,
		array $workStatusOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-info-form', $family->id);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		$form->addSelect('type', 'Rodina / Projekt', $typeOptions)
			->setDefaultValue($family->type->value)
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');
		$form->addSelect('partnerId', 'Partner', $partnerOptions)
			->setDefaultValue($family->partnerId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('acquiredByUserId', 'Rodinu získal', $userOptions)
			->setDefaultValue($family->acquiredByUserId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('userId', 'Spravuje', $userOptions)
			->setDefaultValue($family->userId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($family->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('phone', 'Telefónne číslo')
			->setDefaultValue($family->phone)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('dateStart', 'Začiatok spolupráce')
			->setDefaultValue($family->dateStart?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('dateTo', 'Koniec spolupráce')
			->setDefaultValue($family->dateTo?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addSelect('orderStatus', 'Status objednávky', $documentStatusOptions)
			->setDefaultValue($family->orderStatusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('contractStatus', 'Status zmluvy', $documentStatusOptions)
			->setDefaultValue($family->contractStatusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('workStatusStaff', 'Pracovný status personálu', $workStatusOptions)
			->setDefaultValue($family->workStatusStaffId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('projectDescription', 'Popis projektu')
			->setDefaultValue($family->projectDescription)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');
		$form->addTextArea('projectPositions', 'Pozície na obsadenie')
			->setDefaultValue($family->projectPositions)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');
		$form->addTextArea('projectAvailablePositions', 'Počet voľných pracovných miest')
			->setDefaultValue($family->projectAvailablePositions)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');

		return $form;
	}
}
