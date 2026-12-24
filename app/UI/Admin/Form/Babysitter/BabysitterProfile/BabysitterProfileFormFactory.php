<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterProfile;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterProfileFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<int, string> $smokerOptions
	 * @param array<int, string> $yesNoOptions
	 * @param array<int, string> $accommodationOptions
	 * @param array<int, string> $diseaseOptions
	 * @param list<int> $diseaseIds
	 */
	public function create(
		BabysitterDetail $babysitter,
		array $smokerOptions,
		array $yesNoOptions,
		array $accommodationOptions,
		array $diseaseOptions,
		array $diseaseIds,
	): Form {
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-profile-form', $babysitter->id);
		$isBabysitter = $babysitter->isBabysitter();
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		$form->addSelect('smoker', 'Fajčiar', $smokerOptions)->setDefaultValue($babysitter->smokerId)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('allergy', 'Alergie', $yesNoOptions)->setDefaultValue($babysitter->allergy)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('dailyCare', 'Denná starostlivosť', $yesNoOptions)->setDefaultValue($babysitter->dailyCare)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('hourlyCare', 'Hodinová starostlivosť', $yesNoOptions)->setDefaultValue($babysitter->hourlyCare)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('accommodationType', 'Ubytovanie', $accommodationOptions)->setDefaultValue($babysitter->accommodationTypeId)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('workShoes', 'Pracovná obuv', $yesNoOptions)->setDefaultValue($babysitter->workShoes)->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');

		foreach ([
			'allergyDetail' => ['Alergie - detail', 'h100', $babysitter->allergyDetail],
			'howLongWork' => [$isBabysitter ? 'Ako dlho pracuje ako opatrovateľka' : 'Prax v obore', 'h100', $babysitter->howLongWork],
			'howLongWorkGerman' => ['Ako dlho pracuje v Nemeckých krajinách', 'h100', $babysitter->howLongWorkGerman],
			'timeScale' => ['Časové rozmedzie', 'h100', $babysitter->timeScale],
			'workPlace' => ['Miesto práce', 'h100', $babysitter->workPlace],
			'jobPositionInterest' => ['Záujem o pracovnú pozíciu', 'h150', $babysitter->jobPositionInterest],
			'workDescription' => [$isBabysitter ? 'Činnosti pri opatrovanej osobe' : 'Popis pracovných pozícii', 'h300', $babysitter->workDescription],
			'generalActivities' => ['Všeobecné činnosti', 'h300', $babysitter->generalActivities],
			'ratingAgency' => ['Hodnotenie agentúry', 'h100', $babysitter->ratingAgency],
		] as $name => [$label, $heightClass, $value]) {
			$form->addTextArea($name, $label)
				->setDefaultValue($value)
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control ' . $heightClass);
		}
		$form->addText('shoeSize', 'Veľkosť pracovnej obuvi')
			->setDefaultValue($babysitter->shoeSize)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('germanTaxId', 'Nemecké daňové číslo')
			->setDefaultValue($babysitter->germanTaxId)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addCheckboxList('diseaseIds', 'Skúsenosti s chorobami', $diseaseOptions)
			->setDefaultValue($diseaseIds)
			->setHtmlAttribute('class', 'js-autosave-control');

		return $form;
	}
}
