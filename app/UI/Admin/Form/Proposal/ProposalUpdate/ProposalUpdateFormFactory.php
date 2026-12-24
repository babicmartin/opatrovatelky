<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Proposal\ProposalUpdate;

use App\Model\DTO\Proposal\ProposalDetail;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;

class ProposalUpdateFormFactory
{
	public function __construct(
		private readonly BaseFormFactory $baseFormFactory,
	) {
	}

	/**
	 * @param array<int, string> $statusOptions
	 * @param array<int, string> $babysitterOptions
	 */
	public function create(ProposalDetail $proposal, array $statusOptions, array $babysitterOptions): Form
	{
		$form = $this->baseFormFactory->createAutosave('proposal-update-form', $proposal->id);
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($proposal->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('babysitterId', 'Opatrovateľka', $babysitterOptions)
			->setDefaultValue($proposal->babysitterId)
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');
		$form->addText('dateStartingWork', 'Kedy môže nastúpiť')
			->setDefaultValue($proposal->dateStart?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('dateProposalSended', 'Odoslané klientovi')
			->setDefaultValue($proposal->dateSent?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addTextArea('notice', 'Poznámka')
			->setDefaultValue($proposal->notice)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h150');

		return $form;
	}
}
