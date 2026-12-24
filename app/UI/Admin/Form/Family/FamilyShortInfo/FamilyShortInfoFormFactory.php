<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyShortInfo;

use App\Model\DTO\Family\FamilyDetail;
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
	 * @param array<int, string> $countryOptions
	 */
	public function create(FamilyDetail $family, array $countryOptions): Form
	{
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-short-info-form', $family->id);
		$form->addText('deProjectNumber', 'Číslo DE projektu')
			->setDefaultValue($family->deProjectNumber)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('state', 'Krajina', $countryOptions)
			->setDefaultValue($family->countryId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		return $form;
	}
}
