<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Family\FamilyAddress;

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

	/**
	 * @param array<string, mixed> $family
	 */
	public function create(array $family): Form
	{
		if (!$this->user->isAllowed(Resource::FAMILY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('family-address-form', (int) $family['id']);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		foreach ([
			'companyName' => 'Meno spoločnosti',
			'name' => 'Meno',
			'surname' => 'Priezvisko',
			'street' => 'Ulica',
			'streetNumber' => 'Číslo ulice',
			'psc' => 'PSČ',
			'city' => 'Mesto',
			'personSurname' => 'Kontaktná osoba - priezvisko',
			'personName' => 'Kontaktná osoba - meno',
			'personPhone' => 'Kontaktná osoba - telefónne číslo',
			'personEmail' => 'Kontaktná osoba - email',
			'patientPhone' => 'Pacient - telefónne číslo',
		] as $name => $label) {
			$form->addText($name, $label)
				->setDefaultValue((string) $family[$name])
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		}

		foreach ([
			'billing' => ['Fakturačné údaje', 'h100'],
			'employer' => ['Zamestnávateľ', 'h100'],
			'accommodationAddress' => ['Adresa ubytovania', 'h100'],
			'notice' => ['Poznámka', 'h150'],
		] as $name => [$label, $heightClass]) {
			$form->addTextArea($name, $label)
				->setDefaultValue((string) $family[$name])
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control ' . $heightClass);
		}


		return $form;
	}
}
