<?php declare(strict_types=1);

namespace App\UI\Admin\Translation;

use App\Model\DTO\Translation\TranslationRow;
use App\Model\Enum\Acl\Resource;
use App\Model\Repository\TranslateRepository;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Form\Translation\TranslationUpdate\TranslationUpdateFormFactory;
use Nette\Application\UI\Form;
use Nette\Application\UI\Multiplier;

final class TranslationPresenter extends AdminPresenter
{
	/** @var list<TranslationRow> */
	private array $translations = [];

	public function __construct(
		private readonly TranslateRepository $translateRepository,
		private readonly TranslationUpdateFormFactory $translationUpdateFormFactory,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::TRANSLATION->value;
	}

	public function actionDefault(): void
	{
		$this->translations = $this->translateRepository->findRows();
		$this->template->translations = $this->translations;
	}

	/**
	 * @return Multiplier<Form>
	 */
	protected function createComponentTranslationForm(): Multiplier
	{
		return new Multiplier(function (string $id): Form {
			$translation = $this->findTranslation((int) $id);

			return $this->translationUpdateFormFactory->create(
				$translation,
			);
		});
	}

	private function findTranslation(int $id): TranslationRow
	{
		foreach ($this->translations === [] ? $this->translateRepository->findRows() : $this->translations as $translation) {
			if ($translation->id === $id) {
				return $translation;
			}
		}

		$this->error('Preklad neexistuje.', 404);
	}
}
