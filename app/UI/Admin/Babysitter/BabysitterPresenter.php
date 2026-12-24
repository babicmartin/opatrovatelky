<?php declare(strict_types=1);

namespace App\UI\Admin\Babysitter;

use App\Model\DataProvider\Directory\StorageDirProvider;
use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Babysitter\PersonType;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Form\Factory\BaseFormFactory;
use App\Model\Repository\BabysitterRepository;
use App\Model\Repository\OptionRepository;
use App\Model\Repository\UserRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Service\Hhs\HhsPresentationService;
use App\Model\Service\Image\BabysitterPhotoFinder;
use App\Model\Service\Image\ImageReplacement;
use App\Model\Service\Image\ImageReplacementService;
use App\Model\Service\Image\InvalidImageException;
use App\Model\Service\Pdf\BabysitterPdfService;
use App\Model\Table\OpatrovatelkaTableMap;
use App\Model\Table\TurnusTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Babysitter\BabysitterDocuments\BabysitterDocumentsControl;
use App\UI\Admin\Control\Babysitter\BabysitterDocuments\BabysitterDocumentsControlFactory;
use App\UI\Admin\Control\Babysitter\BabysitterList\BabysitterListPresenterTrait;
use App\UI\Admin\Control\Babysitter\BabysitterVideos\BabysitterVideosControl;
use App\UI\Admin\Control\Babysitter\BabysitterVideos\BabysitterVideosControlFactory;
use App\UI\Admin\Control\Filter\AlphabetFilter\AlphabetFilterPresenterTrait;
use App\UI\Admin\Form\Babysitter\BabysitterAddress\BabysitterAddressFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterEducation\BabysitterEducationFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterMain\BabysitterMainFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterPdf\BabysitterPdfFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterHhs\BabysitterHhsFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterProfile\BabysitterProfileFormFactory;
use App\UI\Admin\Form\Babysitter\BabysitterWorkProfile\BabysitterWorkProfileFormFactory;
use Nette\Application\Responses\FileResponse;
use Nette\Application\UI\Form;
use Nette\Http\FileUpload;
use Nette\Utils\ArrayHash;
use Psr\Log\LoggerInterface;
use Throwable;

class BabysitterPresenter extends AdminPresenter
{
	use AlphabetFilterPresenterTrait;
	use BabysitterListPresenterTrait;

	private int $babysitterId = 0;

	private string $activeTab = 'main';

	/** @var array<string, mixed>|null */
	private ?array $babysitter = null;

	public function __construct(
		private readonly BabysitterRepository $babysitterRepository,
		private readonly OptionRepository $optionRepository,
		private readonly UserRepository $userRepository,
		private readonly BabysitterMainFormFactory $babysitterMainFormFactory,
		private readonly BabysitterAddressFormFactory $babysitterAddressFormFactory,
		private readonly BabysitterEducationFormFactory $babysitterEducationFormFactory,
		private readonly BabysitterHhsFormFactory $babysitterHhsFormFactory,
		private readonly BabysitterProfileFormFactory $babysitterProfileFormFactory,
		private readonly BabysitterPdfFormFactory $babysitterPdfFormFactory,
		private readonly BabysitterWorkProfileFormFactory $babysitterWorkProfileFormFactory,
		private readonly BabysitterDocumentsControlFactory $babysitterDocumentsControlFactory,
		private readonly BabysitterVideosControlFactory $babysitterVideosControlFactory,
		private readonly BaseFormFactory $baseFormFactory,
		private readonly StorageDirProvider $storageDirProvider,
		private readonly BabysitterPhotoFinder $babysitterPhotoFinder,
		private readonly ImageReplacementService $imageReplacementService,
		private readonly BabysitterPdfService $babysitterPdfService,
		private readonly HhsPresentationService $hhsPresentationService,
		private readonly LoggerInterface $exportLogger,
		private readonly ChangeAuditLogger $changeAuditLogger,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::BABYSITTER->value;
	}

	public function actionDefault(
		?int $page = null,
		?int $country = null,
		?int $language = null,
		?int $gender = null,
		?int $driver = null,
		?int $smoker = null,
		?int $agency = null,
		?int $status = null,
	): void
	{
		$query = $this->getHttpRequest()->getQuery();
		$firstLetterRaw = $query['first-letter'] ?? null;
		$workingStatusRaw = $query['working-status'] ?? null;

		$firstLetter = is_string($firstLetterRaw) && $firstLetterRaw !== '' ? $firstLetterRaw : null;
		$workingStatusId = is_string($workingStatusRaw) && $workingStatusRaw !== '' ? (int) $workingStatusRaw : null;

		$this->template->page = $page;
		$this->template->country = $country;
		$this->template->language = $language;
		$this->template->workingStatus = $workingStatusId;
		$this->template->gender = $gender;
		$this->template->driver = $driver;
		$this->template->smoker = $smoker;
		$this->template->agency = $agency;
		$this->template->status = $status;
		$this->template->firstLetter = $firstLetter;

		$this->template->countries = $this->optionRepository->findOptions(Codelist::COUNTRY);
		$this->template->languages = $this->optionRepository->findOptions(Codelist::LANGUAGE);
		$this->template->workingStatuses = $this->optionRepository->findOptions(Codelist::WORKING_STATUS);
		$this->template->genders = $this->optionRepository->findOptions(Codelist::GENDER);
		$this->template->yesNoOptions = $this->optionRepository->findOptions(Codelist::YES_NO);
		$this->template->agencies = $this->optionRepository->findOptions(Codelist::AGENCY);
		$this->template->statuses = $this->optionRepository->findOptions(Codelist::BABYSITTER_STATUS);

		$this->template->canManageBabysitter = $this->getUser()->isAllowed(Resource::BABYSITTER->value);
	}

	public function actionUpdate(
		int $id,
		?string $tab = null,
		?int $address = null,
		?int $education = null,
		?int $profil = null,
		?int $documents = null,
		?int $pdf = null,
		?int $video = null,
	): void
	{
		if (!$this->getUser()->isAllowed(Resource::BABYSITTER->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$workProfileRaw = $this->getHttpRequest()->getQuery('work-profile');
		$workProfile = is_string($workProfileRaw) || is_int($workProfileRaw) ? (int) $workProfileRaw : null;

		$this->babysitterId = $id;
		$this->babysitterRepository->generateClientNumberIfMissing($id);
		$this->babysitter = $this->babysitterRepository->findUpdateRow($id);
		if ($this->babysitter === null) {
			$this->error('Opatrovateľka neexistuje.', 404);
		}

		$this->activeTab = $this->normalizeTab($tab, $address, $education, $profil, $workProfile, $documents, $pdf, $video);

		$this->template->id = $id;
		$this->template->babysitter = $this->babysitter;
		$this->template->profileImagePath = $this->babysitterPhotoFinder->find((string) $this->babysitter['image'])
			?? $this->storageDirProvider->getUserImagesEmpty();
		if ($tab === 'hhs' && (int) $this->babysitter['type'] === 1) {
			$this->activeTab = 'hhs';
		}
		$this->template->activeTab = $this->activeTab;
		$this->template->pageTitleText = (int) $this->babysitter['type'] === 1 ? 'Opatrovateľka' : 'Pracovník';
		$this->template->canManageBabysitter = $this->getUser()->isAllowed(Resource::BABYSITTER->value);
		$this->template->canOpenFamily = $this->getUser()->isAllowed(Resource::FAMILY->value);
		$this->template->canOpenTurnus = $this->getUser()->isAllowed(Resource::TURNUS->value);
		$this->template->turnusRows = $this->activeTab === 'main' ? $this->babysitterRepository->findTurnusRowsForBabysitter($id) : [];
		$this->template->pdfExists = $this->babysitterPdfService->exists($id);
		$this->template->pdfGeneratedAt = $this->babysitterPdfService->getGeneratedAt($id);
		if ($this->activeTab === 'pdf' && (int) $this->babysitter['type'] === 1) {
			$this->template->hhsGeneratedAt = $this->hhsPresentationService->getGeneratedAt($id);
		}
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	public function handleCreateTurnus(int $babysitterId): void
	{
		if (!$this->getUser()->isAllowed(Resource::BABYSITTER->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->redirect('update', ['id' => $babysitterId, 'tab' => 'main']);
	}

	public function handleGeneratePdf(int $id): void
	{
		$this->assertCanManage();

		$this->assertPdfAvailable($id);

		try {
			$this->babysitterPdfService->generate($id);
		} catch (\Throwable $e) {
			if ($this->isAjax()) {
				$this->sendJson(['success' => false, 'message' => 'PDF sa nepodarilo vygenerovať.']);
			}
			throw $e;
		}

		if ($this->isAjax()) {
			$this->sendJson(['success' => true]);
		}

		$this->flashMessage('PDF bolo vygenerované.', 'success');
		$this->redirect('update', ['id' => $id, 'tab' => 'pdf']);
	}

	public function handleDownloadPdf(int $id): void
	{
		$this->assertCanManage();
		$this->assertPdfAvailable($id);

		$path = $this->babysitterPdfService->getAbsolutePath($id);
		if (!is_file($path)) {
			$this->error('PDF ešte nebolo vygenerované.', 404);
		}

		$this->sendResponse(new FileResponse($path, 'babysitter-' . $id . '.pdf', 'application/pdf'));
	}

	/**
	 * The ID comes from the URL and the file stays on the disk, so the card itself has to be available.
	 */
	private function assertPdfAvailable(int $id): void
	{
		$babysitter = $this->babysitterRepository->findUpdateRow($id);
		if ($babysitter === null) {
			$this->refusePdf('Opatrovateľka neexistuje.', 404);
		}
		if ((int) $babysitter['type'] !== PersonType::BABYSITTER->value) {
			$this->refusePdf('PDF je dostupné iba pre opatrovateľky.', 403);
		}
	}

	private function refusePdf(string $message, int $code): never
	{
		if ($this->isAjax()) {
			$this->sendJson(['success' => false, 'message' => $message]);
		}
		$this->error($message, $code);
	}

	public function handleDownloadHhsPresentation(): void
	{
		$this->assertHhsProfileAccess();
		$path = $this->hhsPresentationService->getAbsolutePath($this->babysitterId);
		if (!is_file($path)) {
			$this->error('Prezentácia pre HHS ešte nebola vytvorená.', 404);
		}

		$this->sendResponse(new FileResponse(
			$path,
			'hhs-' . $this->babysitterId . '.pptx',
			'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		));
	}

	protected function createComponentGenerateHhsPresentationForm(): Form
	{
		$this->assertHhsProfileAccess();
		$form = $this->baseFormFactory->create();
		$form->addSubmit('generate');
		$form->onSuccess[] = $this->generateHhsPresentation(...);
		return $form;
	}

	private function generateHhsPresentation(): void
	{
		try {
			$this->hhsPresentationService->generate($this->babysitterId);
			$this->flashMessage('Prezentácia pre HHS bola vygenerovaná.', 'success');
		} catch (Throwable $e) {
			$this->exportLogger->error('HHS presentation generation failed.', ['babysitterId' => $this->babysitterId, 'exception' => $e]);
			$this->flashMessage('Prezentáciu pre HHS sa nepodarilo vygenerovať.', 'danger');
		}

		$this->redirect('update', ['id' => $this->babysitterId, 'tab' => 'pdf']);
	}

	private function assertHhsProfileAccess(): void
	{
		$this->assertCanManage();
		if ((int) $this->getBabysitter()['type'] !== 1) {
			$this->error('Partnerské údaje HHS sú dostupné iba pre opatrovateľky.', 403);
		}
	}

	protected function createComponentBabysitterMainForm(): Form
	{
		$babysitter = $this->getBabysitter();

		return $this->babysitterMainFormFactory->create(
			$babysitter,
			// Without "---": a card with no type is in neither the list of babysitters nor the list of workers.
			$this->optionRepository->findOptions(Codelist::PERSON_TYPE),
			$this->optionRepository->findOptions(Codelist::AGENCY, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::WORKING_STATUS, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::BABYSITTER_STATUS, withEmpty: true),
			$this->userRepository->findOptions([(int) $babysitter['firstContactUserId']]),
			$this->optionRepository->findOptions(Codelist::YES_NO, withEmpty: true),
		);
	}

	protected function createComponentCreateBabysitterForm(): Form
	{
		$this->assertCanManage();

		return $this->createConfirmedCreateForm(
			'Pridať novú opatrovateľku',
			'Naozaj chcete vytvoriť novú opatrovateľku?',
			$this->createBabysitterFormSucceeded(...),
		);
	}

	protected function createComponentCreateBabysitterTurnusForm(): Form
	{
		$this->assertCanManage();

		return $this->createConfirmedCreateForm(
			'Vytvoriť novú evidenciu',
			'Naozaj chcete vytvoriť novú evidenciu?',
			$this->createBabysitterTurnusFormSucceeded(...),
		);
	}

	protected function createComponentBabysitterAddressForm(): Form
	{
		return $this->babysitterAddressFormFactory->create(
			$this->getBabysitter(),
			$this->optionRepository->findOptions(Codelist::GENDER, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::COUNTRY, withEmpty: true),
		);
	}

	protected function createComponentBabysitterEducationForm(): Form
	{
		return $this->babysitterEducationFormFactory->create(
			$this->getBabysitter(),
			$this->optionRepository->findOptions(Codelist::EDUCATION, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::DRIVING_LICENCE, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::YES_NO, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::LANGUAGE, withEmpty: true),
		);
	}

	protected function createComponentHhsForm(): Form
	{
		$this->assertHhsProfileAccess();
		return $this->babysitterHhsFormFactory->create($this->getBabysitter());
	}

	protected function createComponentBabysitterProfileForm(): Form
	{
		return $this->babysitterProfileFormFactory->create(
			$babysitter = $this->getBabysitter(),
			$this->optionRepository->findOptions(Codelist::SMOKER, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::YES_NO, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::ACCOMMODATION_TYPE, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::DISEASE, withEmpty: true),
			$this->babysitterRepository->findDiseaseIds((int) $babysitter['id']),
		);
	}

	protected function createComponentBabysitterPdfForm(): Form
	{
		return $this->babysitterPdfFormFactory->create(
			$this->getBabysitter(),
			$this->optionRepository->findOptions(Codelist::YES_NO, withEmpty: true),
		);
	}

	protected function createComponentBabysitterWorkProfileForm(): Form
	{
		$babysitter = $this->getBabysitter();

		return $this->babysitterWorkProfileFormFactory->create(
			$babysitter,
			$this->optionRepository->findOptions(Codelist::WORK_POSITION, withEmpty: true),
			$this->babysitterRepository->findQualificationIds((int) $babysitter['id']),
			$this->babysitterRepository->findPreferenceIds((int) $babysitter['id']),
		);
	}

	protected function createComponentBabysitterDocuments(): BabysitterDocumentsControl
	{
		return $this->babysitterDocumentsControlFactory->create()
			->setContext($this->babysitterId);
	}

	protected function createComponentBabysitterVideos(): BabysitterVideosControl
	{
		return $this->babysitterVideosControlFactory->create()
			->setContext($this->babysitterId);
	}

	protected function createComponentBabysitterImageForm(): Form
	{
		$this->assertCanManage();
		$this->getBabysitter();

		$form = $this->baseFormFactory->create();
		$form->getElementPrototype()->setAttribute('enctype', 'multipart/form-data');
		$form->addUpload('image', 'Obrázok')
			->setRequired('Vyberte obrázok.')
			->addRule(Form::Image, 'Iba obrázky typu .png, .jpg')
			->setHtmlAttribute('class', 'js-babysitter-image-input')
			->setHtmlAttribute('style', 'display:none');
		$form->addSubmit('save', 'Nahrať')
			->setHtmlAttribute('class', 'btn btn-success btn-sm js-babysitter-image-upload');

		$form->onSuccess[] = function (Form $form, ArrayHash $values): void {
			$this->assertCanManage();

			$upload = $values->image;
			assert($upload instanceof FileUpload);
			$id = (int) $this->getBabysitter()['id'];

			try {
				$this->imageReplacementService->replace($upload, new ImageReplacement(
					context: 'babysitter.image',
					entityTable: OpatrovatelkaTableMap::TABLE_NAME,
					entityId: $id,
					directory: $this->storageDirProvider->getUserImages(),
					filePrefix: 'babysitter-' . $id,
					currentPath: $this->babysitterPhotoFinder->find((string) $this->getBabysitter()['image']),
				), fn (string $fileName) => $this->babysitterRepository->updateImage($id, $fileName));
			} catch (InvalidImageException $e) {
				$form->addError($e->getMessage());
				return;
			}

			$this->redirect('this');
		};

		return $form;
	}

	private function createBabysitterFormSucceeded(Form $form): void
	{
		$this->assertCanManage();

		$id = $this->babysitterRepository->createEmptyBabysitter();
		$this->changeAuditLogger->logCreated('babysitter.main', OpatrovatelkaTableMap::TABLE_NAME, $id, 'Opatrovateľka', [
			'created_as' => 'babysitter',
		]);
		$this->redirect('update', $id);
	}

	private function createBabysitterTurnusFormSucceeded(Form $form): void
	{
		$this->assertCanManage();

		$id = $this->babysitterRepository->createTurnusForBabysitter($this->babysitterId, (int) $this->getUser()->getId());
		$this->changeAuditLogger->logCreated('turnus.update', TurnusTableMap::TABLE_NAME, $id, 'Turnus', [
			'created_from' => 'babysitter',
			'babysitter_id' => $this->babysitterId,
		]);
		$this->redirect(':Admin:Turnus:update', $id);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function getBabysitter(): array
	{
		if ($this->babysitter === null) {
			$this->babysitter = $this->babysitterRepository->findUpdateRow($this->babysitterId);
			if ($this->babysitter === null) {
				$this->error('Opatrovateľka neexistuje.', 404);
			}
		}

		return $this->babysitter;
	}

	private function assertCanManage(): void
	{
		if (!$this->getUser()->isAllowed(Resource::BABYSITTER->value)) {
			$this->error('Prístup zamietnutý', 403);
		}
	}

	private function normalizeTab(?string $tab, ?int $address, ?int $education, ?int $profil, ?int $workProfile, ?int $documents, ?int $pdf, ?int $video): string
	{
		if ($tab === null) {
			if ($address === 1) {
				return 'info';
			}
			if ($education === 1) {
				return 'education';
			}
			if ($profil === 1) {
				return 'profil';
			}
			if ($workProfile === 1) {
				return 'work-profile';
			}
			if ($documents === 1) {
				return 'documents';
			}
			if ($pdf === 1) {
				return 'pdf';
			}
			if ($video === 1) {
				return 'video';
			}

			return 'main';
		}

		return in_array($tab, ['main', 'info', 'education', 'profil', 'work-profile', 'documents', 'pdf', 'video'], true) ? $tab : 'main';
	}
}
