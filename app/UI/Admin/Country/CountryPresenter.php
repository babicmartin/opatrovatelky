<?php declare(strict_types=1);

namespace App\UI\Admin\Country;

use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Enum\Acl\Resource;
use App\Model\Repository\CountryRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Service\Image\ImageReplacement;
use App\Model\Service\Image\ImageReplacementService;
use App\Model\Service\Image\InvalidImageException;
use App\Model\Table\CountryTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Form\Country\CountryUpdate\CountryUpdateFormFactory;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;
use Nette\Utils\ArrayHash;

final class CountryPresenter extends AdminPresenter
{
	/** @var array{id:int,name:string,german:string,image:string,active:int}|null */
	private ?array $country = null;

	public function __construct(
		private readonly CountryRepository $countryRepository,
		private readonly CountryUpdateFormFactory $countryUpdateFormFactory,
		private readonly StorageDirProvider $storageDirProvider,
		private readonly ImageReplacementService $imageReplacementService,
		private readonly ChangeAuditLogger $changeAuditLogger,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::COUNTRY->value;
	}

	public function actionDefault(): void
	{
		$this->template->countries = $this->countryRepository->findActiveRows();
	}

	public function actionUpdate(int $id): void
	{
		$country = $this->countryRepository->findRowById($id);
		if ($country === null) {
			$this->error('Krajina neexistuje.', 404);
		}

		$this->country = $country;
		$this->template->country = $country;
		$this->template->imagePath = $country['image'] !== ''
			? $this->storageDirProvider->getCountryImages() . '/' . $country['image']
			: null;
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	protected function createComponentCountryUpdateForm(): Form
	{
		return $this->countryUpdateFormFactory->create(
			$this->getCountry(),
			$this->countryUpdateFormSucceeded(...),
		);
	}

	protected function createComponentCreateCountryForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::COUNTRY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Pridať novú krajinu',
			'Naozaj chcete vytvoriť novú krajinu?',
			$this->createCountryFormSucceeded(...),
			'',
		);
	}

	protected function createComponentCountryImageUpdateForm(): Form
	{
		return $this->countryUpdateFormFactory->createImageForm(
			$this->countryImageUpdateFormSucceeded(...),
		);
	}

	/**
	 * @param array{name:mixed,german:mixed} $data
	 */
	private function countryUpdateFormSucceeded(int $id, array $data): void
	{
		if (!$this->getUser()->isAllowed(Resource::COUNTRY->value) || $id !== $this->getCountry()['id']) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->tryHandleAutosavePartialRequest();
		$this->countryRepository->updateTextFields($id, $data);

		if ($this->isAjax()) {
			$this->sendJson(['success' => true]);
		}

		$this->flashMessage('Krajina bola uložená.', 'success');
		$this->redirect('this');
	}

	private function createCountryFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::COUNTRY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->countryRepository->createEmpty();
		$this->changeAuditLogger->logCreated('country.update', CountryTableMap::TABLE_NAME, $id, 'Krajina');
		$this->redirect('update', $id);
	}

	private function countryImageUpdateFormSucceeded(Form $form, ArrayHash $values): void
	{
		if (!$this->getUser()->isAllowed(Resource::COUNTRY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$upload = $values->image;
		assert($upload instanceof FileUpload);
		$country = $this->getCountry();
		$directory = $this->storageDirProvider->getCountryImages();

		try {
			$this->imageReplacementService->replace($upload, new ImageReplacement(
				context: 'country.image',
				entityTable: CountryTableMap::TABLE_NAME,
				entityId: $country['id'],
				directory: $directory,
				filePrefix: 'country-' . $country['id'],
				currentPath: $country['image'] === '' ? null : $directory . '/' . $country['image'],
			), fn (string $fileName) => $this->countryRepository->updateImage($country['id'], $fileName));
		} catch (InvalidImageException $e) {
			$form->addError($e->getMessage());
			return;
		}

		$this->flashMessage('Obrázok bol nahraný.', 'success');
		$this->redirect('this');
	}

	/**
	 * @return array{id:int,name:string,german:string,image:string,active:int}
	 */
	private function getCountry(): array
	{
		if ($this->country === null) {
			$id = $this->getParameter('id');
			$this->country = is_numeric($id) ? $this->countryRepository->findRowById((int) $id) : null;
		}

		if ($this->country === null) {
			$this->error('Krajina neexistuje.', 404);
		}

		return $this->country;
	}
}
