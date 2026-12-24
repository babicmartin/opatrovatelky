<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Todo\TodoUpdate;

use App\Model\Form\Factory\BaseFormFactory;
use App\Model\Security\Authorization\TodoAccessPolicy;
use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Form;

final readonly class TodoUpdateFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private TodoAccessPolicy $policy,
	) {
	}

	/**
	 * Saved field by field, which also logs who changed what (SEC-038).
	 *
	 * @param array<string, mixed> $todo
	 * @param array<int, string> $familyOptions
	 * @param array<int, string> $babysitterOptions
	 * @param array<int, string> $userOptions
	 * @param array<int, string> $statusOptions
	 */
	public function create(
		array $todo,
		array $familyOptions,
		array $babysitterOptions,
		array $userOptions,
		array $statusOptions,
	): Form {
		if (!$this->policy->canEdit((int) $todo['id'])) {
			throw new ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('todo-update-form', (int) $todo['id']);

		$form->addSelect('familyId', 'Rodina', $familyOptions)
			->setDefaultValue((int) $todo['familyId'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('babysitterId', 'Opatrovateľka', $babysitterOptions)
			->setDefaultValue((int) $todo['babysitterId'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoFromUser', 'Úlohu zadal', $userOptions)
			->setDefaultValue((int) $todo['todoFromUser'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoToUser1', 'Úlohu spracováva', $userOptions)
			->setDefaultValue((int) $todo['todoToUser1'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoToUser2', 'Úlohu spracováva', $userOptions)
			->setDefaultValue((int) $todo['todoToUser2'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('todoCreated', 'Dátum vytvorenia')
			->setDefaultValue($todo['todoCreated'] instanceof \DateTimeImmutable ? $todo['todoCreated']->format('d.m.Y') : '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('todoDeadline', 'Deadline spracovania')
			->setDefaultValue($todo['todoDeadline'] instanceof \DateTimeImmutable ? $todo['todoDeadline']->format('d.m.Y') : '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue((int) $todo['status'])
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('title', 'Názov úlohy')
			->setDefaultValue((string) $todo['title'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addTextArea('description', 'Popis')
			->setDefaultValue((string) $todo['description'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h200');
		$form->addTextArea('answer', 'Odpoveď')
			->setDefaultValue((string) $todo['answer'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h300');

		return $form;
	}
}
