<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Agency\AgencyUpdate;

use App\Model\DTO\Agency\AgencyDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class AgencyUpdateFormFactory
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
		AgencyDetail $agency,
		array $countryOptions,
		array $statusOptions,
	): Form {
		if (!$this->user->isAllowed(Resource::AGENCY->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('agency-update-form', $agency->id);
		$form->addText('name', 'Názov firmy')
			->setDefaultValue($agency->name)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('street', 'Ulica')
			->setDefaultValue($agency->street)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('streetNumber', 'Číslo ulice')
			->setDefaultValue($agency->streetNumber)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('psc', 'PSČ')
			->setDefaultValue($agency->psc)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('city', 'Mesto')
			->setDefaultValue($agency->city)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('state', 'Krajina', $countryOptions)
			->setDefaultValue($agency->countryId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('dateStart', 'Začiatok spolupráce')
			->setDefaultValue($agency->dateStart?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('personSurname', 'Kontaktná osoba - priezvisko')
			->setDefaultValue($agency->personSurname)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('personName', 'Kontaktná osoba - meno')
			->setDefaultValue($agency->personName)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('ico', 'IČO')
			->setDefaultValue($agency->ico)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('icDph', 'IČ DPH')
			->setDefaultValue($agency->icDph)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('web', 'Web')
			->setDefaultValue($agency->web)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('phone', 'Telefónne číslo')
			->setDefaultValue($agency->phone)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addText('email', 'Email')
			->setDefaultValue($agency->email)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($agency->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addTextArea('notice', 'Poznámka')
			->setDefaultValue($agency->notice)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h300');

		return $form;
	}
}
