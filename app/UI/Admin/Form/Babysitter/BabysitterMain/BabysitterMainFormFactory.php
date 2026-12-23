<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterMain;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterMainFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $babysitter
	 * @param array<int, string> $typeOptions
	 * @param array<int, string> $agencyOptions
	 * @param array<int, string> $workingStatusOptions
	 * @param array<int, string> $statusOptions
	 * @param array<int, string> $userOptions
	 * @param array<int, string> $blacklistOptions
	 */
	public function create(
		array $babysitter,
		array $typeOptions,
		array $agencyOptions,
		array $workingStatusOptions,
		array $statusOptions,
		array $userOptions,
		array $blacklistOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-main-form', (int) $babysitter['id']);
		$type = $form->addSelect('type', 'Typ pracovnej pozície', $typeOptions)
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');
		if (isset($typeOptions[(int) $babysitter['type']])) {
			$type->setDefaultValue((int) $babysitter['type']);
		} else {
			$type->setPrompt('---'); // an old card without a valid type has to open so that the type can be chosen
		}
		$form->addSelect('agencyId', 'Agentúra', $agencyOptions)
			->setDefaultValue((int) $babysitter['agencyId'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('workingStatus', 'Pracovný status', $workingStatusOptions)
			->setDefaultValue((int) $babysitter['workingStatus'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue((int) $babysitter['status'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('firstContactUserId', 'Prvý kontakt vytvoril', $userOptions)
			->setDefaultValue((int) $babysitter['firstContactUserId'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('blacklist', 'Blacklist', $blacklistOptions)
			->setDefaultValue((int) $babysitter['blacklist'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('notice', 'Poznámka')
			->setDefaultValue((string) $babysitter['notice'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h200');

		return $form;
	}
}
