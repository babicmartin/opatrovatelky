<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterWorkProfile;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterWorkProfileFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $babysitter
	 * @param array<int, string> $workPositionOptions
	 * @param list<int> $qualificationIds
	 * @param list<int> $preferenceIds
	 */
	public function create(
		array $babysitter,
		array $workPositionOptions,
		array $qualificationIds,
		array $preferenceIds,
	): Form {
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-work-profile-form', (int) $babysitter['id']);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		$form->addCheckboxList('qualificationIds', 'Kvalifikácia', $workPositionOptions)
			->setDefaultValue($qualificationIds)
			->setHtmlAttribute('class', 'js-autosave-control');
		$form->addCheckboxList('preferenceIds', 'Má záujem o', $workPositionOptions)
			->setDefaultValue($preferenceIds)
			->setHtmlAttribute('class', 'js-autosave-control');

		return $form;
	}
}
