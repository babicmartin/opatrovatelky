<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterEducation;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterEducationFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $babysitter
	 * @param array<int, string> $educationOptions
	 * @param array<int, string> $drivingOptions
	 * @param array<int, string> $yesNoOptions
	 * @param array<int, string> $languageOptions
	 */
	public function create(
		array $babysitter,
		array $educationOptions,
		array $drivingOptions,
		array $yesNoOptions,
		array $languageOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-education-form', (int) $babysitter['id']);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		$form->addSelect('education', 'Vzdelanie', $educationOptions)
			->setDefaultValue((int) $babysitter['education'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('drivingLicence', 'Vodičský preukaz', $drivingOptions)
			->setDefaultValue((int) $babysitter['drivingLicence'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('readyDrive', 'Pripravený riadiť', $yesNoOptions)
			->setDefaultValue((int) $babysitter['readyDrive'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('languageSkills', 'Jazykové znalosti', $languageOptions)
			->setDefaultValue((int) $babysitter['languageSkills'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('languageSkillsOther', 'Iné jazyky')
			->setDefaultValue((string) $babysitter['languageSkillsOther'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');
		$form->addSelect('course', 'Kurzy', $yesNoOptions)
			->setDefaultValue((int) $babysitter['course'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('courseDetail', 'Kurzy - detail')
			->setDefaultValue((string) $babysitter['courseDetail'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h200');

		return $form;
	}
}
