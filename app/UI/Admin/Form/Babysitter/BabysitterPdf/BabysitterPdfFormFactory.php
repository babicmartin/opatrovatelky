<?php declare(strict_types=1);

namespace App\UI\Admin\Form\Babysitter\BabysitterPdf;

use App\Model\Enum\Acl\Resource;
use App\Model\Form\Factory\BaseFormFactory;
use Nette\Application\UI\Form;
use Nette\Security\User;

final readonly class BabysitterPdfFormFactory
{
	public function __construct(
		private BaseFormFactory $baseFormFactory,
		private User $user,
	) {
	}

	/**
	 * @param array<string, mixed> $babysitter
	 * @param array<int, string> $yesNoOptions
	 */
	public function create(array $babysitter, array $yesNoOptions): Form
	{
		if (!$this->user->isAllowed(Resource::BABYSITTER->value)) {
			throw new \Nette\Application\ForbiddenRequestException('Prístup zamietnutý');
		}

		$form = $this->baseFormFactory->createAutosave('babysitter-pdf-form', (int) $babysitter['id']);
		$form->addSelect('profilShowContact', 'Zobraziť kontakt', $yesNoOptions)
			->setDefaultValue((int) $babysitter['profilShowContact'])
			->setHtmlAttribute('class', 'form-select updateSelectReload js-autosave-control');

		return $form;
	}
}
