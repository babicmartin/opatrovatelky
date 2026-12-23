<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterAddress;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterAddressFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $babysitter
	 * @param array<int, string> $genderOptions
	 * @param array<int, string> $countryOptions
	 */
	public function create(array $babysitter, array $genderOptions, array $countryOptions): Form
	{
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-address-form', (int) $babysitter['id']);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		foreach ([
			'name' => 'Meno',
			'surname' => 'Priezvisko',
			'city' => 'Mesto',
			'street' => 'Ulica',
			'postalCode' => 'PSČ',
			'phone' => 'Telefón',
			'phone2' => 'Telefón č.2',
			'email' => 'Email',
			'height' => 'Výška',
			'weight' => 'Váha',
			'contactPersonName' => 'Kont. osoba - meno',
			'contactPersonPhone' => 'Kont. osoba - telefón',
		] as $name => $label) {
			$form->addText($name, $label)
				->setDefaultValue((string) $babysitter[$name])
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		}
		$form->addText('birthday', 'Dátum narodenia')
			->setDefaultValue($babysitter['birthday'] instanceof \DateTimeImmutable ? $babysitter['birthday']->format('d.m.Y') : '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addSelect('pohlavie', 'Pohlavie', $genderOptions)
			->setDefaultValue((int) $babysitter['pohlavie'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('country', 'Národnosť', $countryOptions)
			->setDefaultValue((int) $babysitter['country'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		foreach ([
			'about' => ['O sebe', 'h200'],
			'requirements' => ['Požiadavky', 'h200'],
		] as $name => [$label, $heightClass]) {
			$form->addTextArea($name, $label)
				->setDefaultValue((string) $babysitter[$name])
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control ' . $heightClass);
		}

		return $form;
	}
}
