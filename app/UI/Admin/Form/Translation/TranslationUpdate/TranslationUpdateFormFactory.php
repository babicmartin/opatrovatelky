<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Translation\TranslationUpdate;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\ForbiddenRequestException;
use Nette\Application\UI\Form;
use Nette\Security\User;

final class TranslationUpdateFormFactory
{
	public function __construct(
		private readonly BaseFormFactory $baseFormFactory,
		private readonly User $user,
	) {
	}

	/**
	 * @param array{id:int,slovak:string,german:string} $translation
	 */
	public function create(array $translation): Form
	{
		$this->assertAllowed();

		$form = $this->baseFormFactory->createAutosave('translation-update-form', (int) $translation['id']);
		$form->addText('german', $translation['slovak'])
			->setDefaultValue($translation['german'])
			->setHtmlAttribute('class', 'form-control updateInput js-autosave-control');

		return $form;
	}

	private function assertAllowed(): void
	{
		if (!$this->user->isAllowed(Resource::TRANSLATION->value)) {
			throw new ForbiddenRequestException('Prístup zamietnutý.');
		}
	}
}
