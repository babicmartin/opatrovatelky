<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterHhs;

use App\Model\DTO\Babysitter\BabysitterDetail;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;

final readonly class BabysitterHhsFormFactory
{
	public function __construct(private BaseFormFactory $baseFormFactory)
	{
	}

	public function create(BabysitterDetail $babysitter): Form
	{
		$form = $this->baseFormFactory->create();
		$form->getElementPrototype()->setAttribute('class', 'js-autosave-form')->setAttribute('data-autosave-context', 'babysitter.hhs');
		$form->addHidden('id', (string) $babysitter->id);
		$form->addText('hhs_start_date', 'Nástup od')->setHtmlType('date')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsStartDate?->format('Y-m-d'));
		$form->addSelect('hhs_night_work', 'Práca v noci', [1 => 'Áno', 0 => 'Nie'])->setPrompt('—')
			->setHtmlAttribute('class', 'form-select js-autosave-control')->setDefaultValue($babysitter->hhsNightWork);
		$form->addTextArea('hhs_additional_notes', 'Dodatočné poznámky')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsAdditionalNotes);
		$form->addText('hhs_monthly_costs', 'Mesačné náklady')->setHtmlAttribute('inputmode', 'decimal')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsMonthlyCosts);
		$form->addText('hhs_travel_costs', 'Cestovné náklady')->setHtmlAttribute('inputmode', 'decimal')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsTravelCosts);
		$form->addText('hhs_holiday_supplement', 'Príplatky počas sviatkov')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsHolidaySupplement);
		$form->addText('hhs_created_by_name', 'Vytvoril')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsCreatedByName);
		$form->addText('hhs_contact_phone', 'Telefónny kontakt')->setHtmlType('tel')
			->setHtmlAttribute('class', 'form-control js-autosave-control')->setDefaultValue($babysitter->hhsContactPhone);
		return $form;
	}
}
