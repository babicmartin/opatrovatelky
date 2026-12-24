<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterAddress;

use App\Model\DTO\Babysitter\BabysitterDetail;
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
	 * @param array<int, string> $genderOptions
	 * @param array<int, string> $countryOptions
	 */
	public function create(BabysitterDetail $babysitter, array $genderOptions, array $countryOptions): Form
	{
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-address-form', $babysitter->id);
		$form->getElementPrototype()->setAttribute('style', 'display:contents;');
		foreach ([
			'name' => ['Meno', $babysitter->name],
			'surname' => ['Priezvisko', $babysitter->surname],
			'city' => ['Mesto', $babysitter->city],
			'street' => ['Ulica', $babysitter->street],
			'postalCode' => ['PSČ', $babysitter->postalCode],
			'phone' => ['Telefón', $babysitter->phone],
			'phone2' => ['Telefón č.2', $babysitter->phone2],
			'email' => ['Email', $babysitter->email],
			'height' => ['Výška', $babysitter->height],
			'weight' => ['Váha', $babysitter->weight],
			'contactPersonName' => ['Kont. osoba - meno', $babysitter->contactPersonName],
			'contactPersonPhone' => ['Kont. osoba - telefón', $babysitter->contactPersonPhone],
		] as $name => [$label, $value]) {
			$form->addText($name, $label)
				->setDefaultValue($value)
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		}
		$form->addText('birthday', 'Dátum narodenia')
			->setDefaultValue($babysitter->birthday?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addSelect('pohlavie', 'Pohlavie', $genderOptions)
			->setDefaultValue($babysitter->genderId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('country', 'Národnosť', $countryOptions)
			->setDefaultValue($babysitter->countryId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		foreach ([
			'about' => ['O sebe', 'h200', $babysitter->about],
			'requirements' => ['Požiadavky', 'h200', $babysitter->requirements],
		] as $name => [$label, $heightClass, $value]) {
			$form->addTextArea($name, $label)
				->setDefaultValue($value)
				->setHtmlAttribute('class', 'form-control updateInput js-autosave-control ' . $heightClass);
		}

		return $form;
	}
}
