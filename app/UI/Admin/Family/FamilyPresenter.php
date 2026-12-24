<?php declare(strict_types=1);

namespace App\UI\Admin\Family;

use App\Model\DTO\Family\FamilyDetail;
use App\Model\DTO\Turnus\RelatedTurnusRow;
use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Enum\Family\FamilyType;
use App\Model\Query\Family\FamilyCountQuery;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Query\Proposal\RelatedProposalQuery;
use App\Model\Query\Turnus\RelatedTurnusQuery;
use App\Model\Repository\FamilyRepository;
use App\Model\Repository\OptionRepository;
use App\Model\Repository\TurnusRepository;
use App\Model\Repository\UserRepository;
use App\Model\Repository\FamilyProposalRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Table\FamilyProposalTableMap;
use App\Model\Table\FamilyTableMap;
use App\Model\Table\TurnusTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Family\FamilyDocuments\FamilyDocumentsControl;
use App\UI\Admin\Control\Family\FamilyDocuments\FamilyDocumentsControlFactory;
use App\UI\Admin\Control\Family\FamilyList\FamilyListPresenterTrait;
use App\UI\Admin\Control\Filter\AlphabetFilter\AlphabetFilterPresenterTrait;
use App\UI\Admin\Form\ConfirmedDeleteFormFactory;
use App\UI\Admin\Form\Family\FamilyAddress\FamilyAddressFormFactory;
use App\UI\Admin\Form\Family\FamilyInfo\FamilyInfoFormFactory;
use App\UI\Admin\Form\Family\FamilyProjectInfo\FamilyProjectInfoFormFactory;
use App\UI\Admin\Form\Family\FamilyShortInfo\FamilyShortInfoFormFactory;
use Nette\Application\UI\Form;

class FamilyPresenter extends AdminPresenter
{
	use AlphabetFilterPresenterTrait;
	use FamilyListPresenterTrait;

	private int $familyId = 0;

	private string $activeTab = 'main';

	private ?FamilyDetail $family = null;

	public function __construct(
		private readonly FamilyRepository $familyRepository,
		private readonly TurnusRepository $turnusRepository,
		private readonly FamilyCountQuery $familyCountQuery,
		private readonly FamilyListQuery $familyListQuery,
		private readonly RelatedTurnusQuery $relatedTurnusQuery,
		private readonly OptionRepository $optionRepository,
		private readonly UserRepository $userRepository,
		private readonly FamilyProposalRepository $familyProposalRepository,
		private readonly RelatedProposalQuery $relatedProposalQuery,
		private readonly FamilyInfoFormFactory $familyInfoFormFactory,
		private readonly FamilyProjectInfoFormFactory $familyProjectInfoFormFactory,
		private readonly FamilyAddressFormFactory $familyAddressFormFactory,
		private readonly FamilyShortInfoFormFactory $familyShortInfoFormFactory,
		private readonly FamilyDocumentsControlFactory $familyDocumentsControlFactory,
		private readonly ChangeAuditLogger $changeAuditLogger,
		private readonly ConfirmedDeleteFormFactory $confirmedDeleteFormFactory,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::FAMILY->value;
	}

	public function actionDefault(
		?int $page = null,
		?int $status = null,
		?int $country = null,
		?int $partner = null,
		?string $city = null,
		?int $user = null,
	): void
	{
		$firstLetterRaw = $this->getHttpRequest()->getQuery('first-letter');
		$firstLetter = is_string($firstLetterRaw) && $firstLetterRaw !== '' ? $firstLetterRaw : null;
		$canManageFamilies = $this->getUser()->isLoggedIn()
			&& $this->getUser()->isAllowed(Resource::FAMILY_MANAGEMENT->value);

		$this->template->page = $page;
		$this->template->status = $status;
		$this->template->country = $country;
		$this->template->partner = $partner;
		$this->template->city = $city;
		$this->template->managerUser = $user;
		$this->template->firstLetter = $firstLetter;
		$this->template->canManageFamilies = $canManageFamilies;
		$this->template->countries = $this->optionRepository->findOptions(Codelist::COUNTRY);
		$this->template->statuses = $this->optionRepository->findOptions(Codelist::FAMILY_STATUS);
		$this->template->partners = $this->optionRepository->findOptions(Codelist::PARTNER);
		$this->template->cities = $this->familyListQuery->findCities(FamilyType::FAMILY);
		$this->template->managerCounts = $canManageFamilies ? $this->familyCountQuery->countByManager(FamilyType::FAMILY) : [];
	}

	public function actionUpdate(
		int $id,
		?string $tab = null,
		?int $address = null,
		?int $proposal = null,
		?int $contract = null,
		?int $order = null,
	): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->familyId = $id;
		$this->familyRepository->generateClientNumberIfMissing($id);
		$this->family = $this->familyRepository->find($id);
		if ($this->family === null) {
			$this->error('Rodina neexistuje.', 404);
		}

		$this->activeTab = $this->normalizeTab($tab, $address, $proposal, $contract, $order);

		$this->template->id = $id;
		$this->template->family = $this->family;
		$this->template->activeTab = $this->activeTab;
		$this->template->pageTitleText = $this->family->type->label();
		$this->template->canManageFamily = $this->getUser()->isAllowed(Resource::FAMILY->value);
		$this->template->canOpenProposal = $this->getUser()->isAllowed(Resource::PROPOSAL->value);
		$this->template->canOpenBabysitter = $this->getUser()->isAllowed(Resource::BABYSITTER->value);
		$this->template->canOpenTurnus = $this->getUser()->isAllowed(Resource::TURNUS->value);
		$this->template->canDeleteFamily = $this->getUser()->isAllowed(Resource::FAMILY_DELETE->value)
			&& $this->familyRepository->canDeleteFamily($id);
		$turnusRows = $this->activeTab === 'main' ? $this->relatedTurnusQuery->findForFamily($id) : [];
		$this->template->turnusRowsWithoutDate = array_values(array_filter(
			$turnusRows,
			static fn (RelatedTurnusRow $turnus): bool => $turnus->dateFrom === null,
		));
		$this->template->turnusRowsWithDate = array_values(array_filter(
			$turnusRows,
			static fn (RelatedTurnusRow $turnus): bool => $turnus->dateFrom !== null,
		));
		$this->template->proposalRows = $this->activeTab === 'proposals' ? $this->relatedProposalQuery->findForFamily($id) : [];
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	public function handleCreateTurnus(int $familyId): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->redirect('update', ['id' => $familyId, 'tab' => 'main']);
	}

	public function handleCreateProposal(int $familyId): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->redirect('update', ['id' => $familyId, 'tab' => 'proposals']);
	}

	protected function createComponentFamilyShortInfoForm(): Form
	{
		$family = $this->getFamily();

		return $this->familyShortInfoFormFactory->create(
			$family,
			$this->optionRepository->findOptions(Codelist::COUNTRY),
		);
	}

	protected function createComponentCreateFamilyForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Pridať novú rodinu',
			'Naozaj chcete vytvoriť novú rodinu?',
			$this->createFamilyFormSucceeded(...),
		);
	}

	protected function createComponentCreateFamilyTurnusForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Vytvoriť novú evidenciu',
			'Naozaj chcete vytvoriť novú evidenciu?',
			$this->createFamilyTurnusFormSucceeded(...),
		);
	}

	protected function createComponentCreateFamilyProposalForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$family = $this->getFamily();

		return $this->createConfirmedCreateForm(
			'Vytvoriť nový návrh',
			$family->isProject()
				? 'Naozaj chceš vytvoriť návrh pre projekt?'
				: 'Naozaj chceš vytvoriť návrh pre rodinu?',
			$this->createFamilyProposalFormSucceeded(...),
		);
	}

	/** Deleting is a submitted form, not a link: an address that deletes can be pasted, linked or prefetched. */
	protected function createComponentDeleteFamilyForm(): Form
	{
		$this->assertCanDelete();
		$this->getFamily();

		return $this->confirmedDeleteFormFactory->create(
			'Naozaj chcete vymazať túto rodinu?',
			$this->deleteFamilyFormSucceeded(...),
		);
	}

	protected function createComponentFamilyInfoForm(): Form
	{
		$family = $this->getFamily();
		$userOptions = $this->userRepository->findOptions([$family->acquiredByUserId, $family->userId]);

		return $this->familyInfoFormFactory->create(
			$family,
			$this->optionRepository->findOptions(Codelist::FAMILY_TYPE),
			$this->optionRepository->findOptions(Codelist::PARTNER, withEmpty: true),
			$userOptions,
			$this->optionRepository->findOptions(Codelist::FAMILY_STATUS, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::DOCUMENT_STATUS, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::WORK_STATUS_STAFF, withEmpty: true),
		);
	}

	protected function createComponentFamilyProjectInfoForm(): Form
	{
		return $this->familyProjectInfoFormFactory->create(
			$this->getFamily(),
		);
	}

	protected function createComponentFamilyAddressForm(): Form
	{
		return $this->familyAddressFormFactory->create(
			$this->getFamily(),
		);
	}

	protected function createComponentFamilyContractsDocuments(): FamilyDocumentsControl
	{
		return $this->familyDocumentsControlFactory->create()
			->setContext($this->familyId, 'families-orders', 'Zmluvy');
	}

	protected function createComponentFamilyOrdersDocuments(): FamilyDocumentsControl
	{
		return $this->familyDocumentsControlFactory->create()
			->setContext($this->familyId, 'families-contracts', 'Objednávky');
	}

	private function deleteFamilyFormSucceeded(): void
	{
		$this->assertCanDelete();

		$familyId = $this->getFamily()->id;
		if (!$this->familyRepository->canDeleteFamily($familyId)) {
			$this->flashMessage('Rodina má turnus, preto sa nedá odstrániť.', 'danger');
			$this->redirect('this');
		}

		$this->familyRepository->softDeleteIfNoTurnus($familyId);
		$this->changeAuditLogger->logDeleted('family.shortInfo', FamilyTableMap::TABLE_NAME, $familyId, 'Rodina/projekt');
		$this->flashMessage('Rodina bola odstránená.', 'success');
		$this->redirect('default');
	}

	private function assertCanDelete(): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY_DELETE->value)) {
			$this->error('Prístup zamietnutý', 403);
		}
	}

	private function createFamilyFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->familyRepository->createEmptyFamily();
		$this->changeAuditLogger->logCreated('family.shortInfo', FamilyTableMap::TABLE_NAME, $id, 'Rodina', [
			'created_as' => 'family',
		]);
		$this->redirect('update', $id);
	}

	private function createFamilyTurnusFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->turnusRepository->createForFamily($this->getFamily(), (int) $this->getUser()->getId());
		$this->changeAuditLogger->logCreated('turnus.update', TurnusTableMap::TABLE_NAME, $id, 'Turnus', [
			'created_from' => 'family',
			'family_id' => $this->familyId,
		]);
		$this->redirect(':Admin:Turnus:update', $id);
	}

	private function createFamilyProposalFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::FAMILY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->familyProposalRepository->createForFamily($this->familyId, (int) $this->getUser()->getId());
		$this->changeAuditLogger->logCreated('proposal.update', FamilyProposalTableMap::TABLE_NAME, $id, 'Návrh', [
			'created_from' => 'family',
			'family_id' => $this->familyId,
		]);
		$this->redirect(':Admin:Proposal:update', $id);
	}

	private function getFamily(): FamilyDetail
	{
		if ($this->family === null) {
			$this->family = $this->familyRepository->find($this->familyId);
			if ($this->family === null) {
				$this->error('Rodina neexistuje.', 404);
			}
		}

		return $this->family;
	}

	private function normalizeTab(?string $tab, ?int $address, ?int $proposal, ?int $contract, ?int $order): string
	{
		if ($tab === null) {
			if ($address === 1) {
				return 'info';
			}
			if ($proposal === 1) {
				return 'proposals';
			}
			if ($contract === 1) {
				return 'contracts';
			}
			if ($order === 1) {
				return 'orders';
			}

			return 'main';
		}

		return in_array($tab, ['main', 'info', 'proposals', 'contracts', 'orders'], true) ? $tab : 'main';
	}
}
