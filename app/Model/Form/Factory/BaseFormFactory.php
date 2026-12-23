<?php declare(strict_types = 1);

namespace App\Model\Form\Factory;

use Nette\Application\UI\Form;

class BaseFormFactory
{
	public function create(): Form
	{
		$form = new Form();
		$form->addProtection();
		$form->getElementPrototype()->setAttribute('novalidate', 'novalidate');

		return $form;
	}

	/**
	 * Form of one record whose controls are saved one by one by www/js/autosaveForm.js; that also logs each change.
	 * It has no submit button, and a whole form sent by hand writes nothing (SEC-009).
	 *
	 * @param string $cssClass class that autosaveForm.js translates to the autosave context
	 */
	public function createAutosave(string $cssClass, int $recordId): Form
	{
		$form = $this->create();
		$form->getElementPrototype()->setAttribute('class', $cssClass . ' js-autosave-form');
		$form->addHidden('id', (string) $recordId);
		$form->onSubmit[] = static function (Form $form): void {
			$form->getPresenter()->redirect('this');
		};

		return $form;
	}

	public function createDefaultForm(): Form
	{
		$form = new Form();
		$form->addProtection();

		return $form;
	}
}