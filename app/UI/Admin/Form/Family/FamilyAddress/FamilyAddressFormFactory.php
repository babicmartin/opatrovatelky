<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyAddress;

use App\Model\DTO\Family\FamilyDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class FamilyAddressFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	public function create(FamilyDetail $family): Form
	{
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-address-form', $family->id);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		foreach ([
			'companyName' => ['Meno spoločnosti', $family->companyName],
			'name' => ['Meno', $family->name],
			'surname' => ['Priezvisko', $family->surname],
			'street' => ['Ulica', $family->street],
			'streetNumber' => ['Číslo ulice', $family->streetNumber],
			'psc' => ['PSČ', $family->psc],
			'city' => ['Mesto', $family->city],
			'personSurname' => ['Kontaktná osoba - priezvisko', $family->personSurname],
			'personName' => ['Kontaktná osoba - meno', $family->personName],
			'personPhone' => ['Kontaktná osoba - telefónne číslo', $family->personPhone],
			'personEmail' => ['Kontaktná osoba - email', $family->personEmail],
			'patientPhone' => ['Pacient - telefónne číslo', $family->patientPhone],
		] as $name => [$label, $value]) {
			$form->addText($name, $label)
				->setDefaultValue($value)
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		}

		foreach ([
			'billing' => ['Fakturačné údaje', 'h100', $family->billing],
			'employer' => ['Zamestnávateľ', 'h100', $family->employer],
			'accommodationAddress' => ['Adresa ubytovania', 'h100', $family->accommodationAddress],
			'notice' => ['Poznámka', 'h150', $family->notice],
		] as $name => [$label, $heightClass, $value]) {
			$form->addTextArea($name, $label)
				->setDefaultValue($value)
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control ' . $heightClass);
		}

		return $form;
	}
}
