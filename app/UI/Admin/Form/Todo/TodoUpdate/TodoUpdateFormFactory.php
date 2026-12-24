<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Todo\TodoUpdate;

use App\Model\DTO\Todo\TodoDetail;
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
	 * @param array<int, string> $familyOptions
	 * @param array<int, string> $babysitterOptions
	 * @param array<int, string> $userOptions
	 * @param array<int, string> $statusOptions
	 */
	public function create(
		TodoDetail $todo,
		array $familyOptions,
		array $babysitterOptions,
		array $userOptions,
		array $statusOptions,
	): Form {
		if (!$this->policy->canEdit($todo->id)) {
			throw new ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('todo-update-form', $todo->id);

		$form->addSelect('familyId', 'Rodina', $familyOptions)
			->setDefaultValue($todo->familyId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('babysitterId', 'Opatrovateľka', $babysitterOptions)
			->setDefaultValue($todo->babysitterId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoFromUser', 'Úlohu zadal', $userOptions)
			->setDefaultValue($todo->fromUserId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoToUser1', 'Úlohu spracováva', $userOptions)
			->setDefaultValue($todo->toUser1Id)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addSelect('todoToUser2', 'Úlohu spracováva', $userOptions)
			->setDefaultValue($todo->toUser2Id)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('todoCreated', 'Dátum vytvorenia')
			->setDefaultValue($todo->dateCreated?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addText('todoDeadline', 'Deadline spracovania')
			->setDefaultValue($todo->deadline?->format('d.m.Y') ?? '')
			->setHtmlAttribute('class', 'form-control updateDate datepicker js-autosave-control')
			->setHtmlAttribute('autocomplete', 'off');
		$form->addSelect('status', 'Status', $statusOptions)
			->setDefaultValue($todo->statusId)
			->setHtmlAttribute('class', 'form-select updateSelect js-autosave-control');
		$form->addText('title', 'Názov úlohy')
			->setDefaultValue($todo->title)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');
		$form->addTextArea('description', 'Popis')
			->setDefaultValue($todo->description)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h200');
		$form->addTextArea('answer', 'Odpoveď')
			->setDefaultValue($todo->answer)
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control h300');

		return $form;
	}
}
