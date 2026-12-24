<?php declare(strict_types=1);

namespace App\UI\Admin\Turnus;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Enum\Turnus\InvoiceStatus;
use App\Model\Enum\Turnus\TurnusStatus;
use App\Model\Query\Turnus\TurnusFilterOptionQuery;
use App\Model\Query\Turnus\TurnusListFilter;
use App\Model\Repository\BabysitterRepository;
use App\Model\Repository\FamilyRepository;
use App\Model\Repository\OptionRepository;
use App\Model\Repository\TurnusRepository;
use App\Model\Repository\UserRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Table\TurnusTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Turnus\TurnusDocuments\TurnusDocumentsControl;
use App\UI\Admin\Control\Turnus\TurnusDocuments\TurnusDocumentsControlFactory;
use App\UI\Admin\Control\Turnus\TurnusList\TurnusListPresenterTrait;
use App\UI\Admin\Form\ConfirmedDeleteFormFactory;
use App\UI\Admin\Form\Turnus\TurnusUpdate\TurnusUpdateFormFactory;
use DateTimeImmutable;
use Nette\Application\UI\Form;

class TurnusPresenter extends AdminPresenter
{
	use TurnusListPresenterTrait;

	private const int FIRST_MONTH_YEAR = 2023;
	private const array MONTHS = [
		1 => 'Január',
		2 => 'Február',
		3 => 'Marec',
		4 => 'Apríl',
		5 => 'Máj',
		6 => 'Jún',
		7 => 'Júl',
		8 => 'August',
		9 => 'September',
		10 => 'Október',
		11 => 'November',
		12 => 'December',
	];

	private int $turnusId = 0;

	/** @var array<string, mixed>|null */
	private ?array $turnus = null;

	public function __construct(
		private readonly TurnusRepository $turnusRepository,
		private readonly TurnusFilterOptionQuery $turnusFilterOptionQuery,
		private readonly FamilyRepository $familyRepository,
		private readonly BabysitterRepository $babysitterRepository,
		private readonly UserRepository $userRepository,
		private readonly OptionRepository $optionRepository,
		private readonly TurnusUpdateFormFactory $turnusUpdateFormFactory,
		private readonly TurnusDocumentsControlFactory $turnusDocumentsControlFactory,
		private readonly ChangeAuditLogger $changeAuditLogger,
		private readonly ConfirmedDeleteFormFactory $confirmedDeleteFormFactory,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::TURNUS->value;
	}

	public function actionDefault(?int $page = null, ?int $finish = null, ?int $status = null, ?int $country = null, ?int $agency = null, ?int $order = null): void
	{
		$statusId = $status !== null && $status > 0 ? $status : null;
		$countryId = $country !== null && $country > 0 ? $country : null;
		$agencyId = $agency !== null && $agency > 0 ? $agency : null;
		$finish = $finish === 1 ? 1 : 0;
		$order = in_array($order, [1, 2, 3, 4], true) ? $order : 0;

		$this->template->page = $page;
		$this->template->finish = $finish;
		$this->template->status = $statusId;
		$this->template->country = $countryId;
		$this->template->agency = $agencyId;
		$this->template->order = $order;
		$this->template->listMode = $statusId === TurnusStatus::STORNO ? 'cancelled' : ($finish === 1 ? 'finished' : 'current');
		$filter = new TurnusListFilter(
			isFinished: $finish === 1,
			isSortedByDate: $order !== 0,
			statusId: $statusId,
			countryId: $countryId,
			agencyId: $agencyId,
		);
		$this->template->statuses = $this->optionRepository->findOptions(Codelist::TURNUS_STATUS);
		$this->template->countries = $this->turnusFilterOptionQuery->findCountries($filter);
		$this->template->agencies = $this->turnusFilterOptionQuery->findAgencies($filter);
		$this->template->canManageTurnus = $this->getUser()->isAllowed(Resource::TURNUS->value);
	}

	public function actionUpdate(int $id): void
	{
		$this->assertCanManage();

		$this->turnusId = $id;
		$this->turnus = $this->turnusRepository->findUpdateRow($id);
		if ($this->turnus === null) {
			$this->error('Turnus neexistuje.', 404);
		}

		$this->template->id = $id;
		$this->template->turnus = $this->turnus;
		$this->template->showWorkPosition = (int) ($this->turnus['workerType'] ?? 0) === 2;
		$this->template->canManageTurnus = $this->getUser()->isAllowed(Resource::TURNUS->value);
		$this->template->canOpenFamily = $this->getUser()->isAllowed(Resource::FAMILY->value)
			&& $this->familyRepository->exists((int) $this->turnus['familyId']);
		$this->template->canOpenBabysitter = $this->getUser()->isAllowed(Resource::BABYSITTER->value);
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	public function actionSelectMonth(): void
	{
		$this->template->years = range($this->getCurrentYear(), self::FIRST_MONTH_YEAR);
		$this->template->months = self::MONTHS;
	}

	public function actionMonth(?int $year = null, int $month = 1): void
	{
		$year ??= $this->getCurrentYear();
		$month = max(1, min(12, $month));

		$this->template->year = $year;
		$this->template->month = $month;
		$this->template->monthName = self::MONTHS[$month];
		$this->template->turnuses = $this->turnusRepository->findForMonth($year, $month);
	}

	protected function createComponentTurnusUpdateForm(): Form
	{
		$turnus = $this->getTurnus();

		return $this->turnusUpdateFormFactory->create(
			$turnus,
			$this->optionRepository->findOptions(Codelist::TURNUS_STATUS, withEmpty: true),
			$this->familyRepository->findOptionsForTurnus((int) $turnus['familyId']),
			$this->babysitterRepository->findOptionsForTurnus(),
			$this->userRepository->findOptions([(int) $turnus['userId']]),
			$this->optionRepository->findOptions(Codelist::AGENCY, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::PARTNER, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::WORKING_STATUS, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::WORK_POSITION, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::INVOICE_STATUS, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::PAYMENT_PERIOD, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::COMPLAINT_STATUS, withEmpty: true),
			(int) ($turnus['workerType'] ?? 0) === 2,
		);
	}

	protected function createComponentCreateTurnusForm(): Form
	{
		$this->assertCanManage();

		return $this->createConfirmedCreateForm(
			'Pridať nový turnus',
			'Naozaj chcete vytvoriť nový turnus?',
			$this->createTurnusFormSucceeded(...),
		);
	}

	protected function createComponentTurnusStatusA1Form(): Form
	{
		$turnus = $this->getTurnus();

		return $this->turnusUpdateFormFactory->createStatusA1(
			$turnus,
			$this->optionRepository->findOptions(Codelist::DOCUMENT_A1_STATUS, withEmpty: true),
		);
	}

	protected function createComponentDeleteTurnusForm(): Form
	{
		return $this->confirmedDeleteFormFactory->create(
			$this->createDeleteConfirmation(),
			$this->deleteTurnusFormSucceeded(...),
		);
	}

	/**
	 * An invoice the client already has is easy to lose from sight with its turnus.
	 */
	private function createDeleteConfirmation(): string
	{
		$question = 'Naozaj chcete odstrániť turnus?';
		$turnus = $this->getTurnus();
		$invoiceStatus = InvoiceStatus::tryFrom((int) $turnus['invoiceStatus']);
		if ($invoiceStatus === null || !$invoiceStatus->isAwaitingPayment()) {
			return $question;
		}

		$statusLabel = $this->optionRepository->findOptions(Codelist::INVOICE_STATUS)[$invoiceStatus->value] ?? '';
		$preinvoiceNumber = trim((string) $turnus['preinvoiceNumber']);

		return 'Turnus má faktúru v stave ' . $statusLabel
			. ', predfaktúra ' . ($preinvoiceNumber === '' ? 'bez čísla' : $preinvoiceNumber) . '. ' . $question;
	}

	protected function createComponentTurnusDocuments(): TurnusDocumentsControl
	{
		$this->assertCanManage();

		return $this->turnusDocumentsControlFactory->create()
			->setContext($this->turnusId);
	}

	private function createTurnusFormSucceeded(Form $form): void
	{
		$this->assertCanManage();

		$id = $this->turnusRepository->createEmptyTurnus((int) $this->getUser()->getId());
		$this->changeAuditLogger->logCreated('turnus.update', TurnusTableMap::TABLE_NAME, $id, 'Turnus');
		$this->redirect('update', $id);
	}

	private function deleteTurnusFormSucceeded(): void
	{
		$this->assertCanManage();
		if (!$this->turnusRepository->softDelete($this->turnusId)) {
			$this->error('Turnus neexistuje.', 404);
		}

		$this->changeAuditLogger->logDeleted('turnus.update', TurnusTableMap::TABLE_NAME, $this->turnusId, 'Turnus');
		$this->flashMessage('Turnus bol odstránený.', 'success');
		$this->redirect('default');
	}

	/**
	 * @return array<string, mixed>
	 */
	private function getTurnus(): array
	{
		if ($this->turnus === null) {
			$this->turnus = $this->turnusRepository->findUpdateRow($this->turnusId);
			if ($this->turnus === null) {
				$this->error('Turnus neexistuje.', 404);
			}
		}

		return $this->turnus;
	}

	private function assertCanManage(): void
	{
		if (!$this->getUser()->isAllowed(Resource::TURNUS->value)) {
			$this->error('Prístup zamietnutý', 403);
		}
	}

	private function getCurrentYear(): int
	{
		return (int) (new DateTimeImmutable())->format('Y');
	}
}
