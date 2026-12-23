<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyShortInfo;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class FamilyShortInfoFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $family
	 * @param array<int, string> $countryOptions
	 */
	public function create(array $family, array $countryOptions): Form
	{
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-short-info-form', (int) $family['id']);
		$form->addText('deProjectNumber', 'Číslo DE projektu')
			->setDefaultValue((string) $family['deProjectNumber'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('state', 'Krajina', $countryOptions)
			->setDefaultValue((int) $family['state'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		return $form;
	}
}
