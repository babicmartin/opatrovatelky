<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Partner\PartnerUpdate;

use App\Model\DTO\Partner\PartnerDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class PartnerUpdateFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<int, string> $countryOptions
	 * @param array<int, string> $statusOptions
	 */
	public function create(
		PartnerDetail $partner,
		array $countryOptions,
		array $statusOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::PARTNER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('partner-update-form', $partner->id);
		$form->addText('name', 'Názov firmy')
			->setDefaultValue($partner->name)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('street', 'Ulica')
			->setDefaultValue($partner->street)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('streetNumber', 'Číslo ulice')
			->setDefaultValue($partner->streetNumber)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('psc', 'PSČ')
			->setDefaultValue($partner->psc)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('city', 'Mesto')
			->setDefaultValue($partner->city)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('state', 'Krajina', $countryOptions)
			->setDefaultValue($partner->countryId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('dateStart', 'Začiatok spolupráce')
			->setDefaultValue($partner->dateStart?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('personSurname', 'Kontaktná osoba - priezvisko')
			->setDefaultValue($partner->personSurname)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('personName', 'Kontaktná osoba - meno')
			->setDefaultValue($partner->personName)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('ico', 'IČO')
			->setDefaultValue($partner->ico)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('icDph', 'IČ DPH')
			->setDefaultValue($partner->icDph)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('web', 'Web')
			->setDefaultValue($partner->web)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('phone', 'Telefónne číslo')
			->setDefaultValue($partner->phone)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('email', 'Email')
			->setDefaultValue($partner->email)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($partner->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('notice', 'Poznámka')
			->setDefaultValue($partner->notice)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h100');

		return $form;
	}
}
