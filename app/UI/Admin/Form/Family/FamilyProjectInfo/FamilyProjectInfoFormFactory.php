<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyProjectInfo;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class FamilyProjectInfoFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $family
	 */
	public function create(array $family): Form
	{
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-info-form', (int) $family['id']);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		$form->addTextArea('projectDescription', 'Popis projektu')
			->setDefaultValue((string) $family['projectDescription'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');
		$form->addTextArea('projectPositions', 'Pozície na obsadenie')
			->setDefaultValue((string) $family['projectPositions'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');
		$form->addTextArea('projectAvailablePositions', 'Počet voľných pracovných miest')
			->setDefaultValue((string) $family['projectAvailablePositions'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');

		return $form;
	}
}
