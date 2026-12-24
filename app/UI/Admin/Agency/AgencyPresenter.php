<?php declare(strict_types=1);

namespace App\UI\Admin\Agency;

use App\Model\DTO\Agency\AgencyDetail;
use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Query\Babysitter\BabysitterListQuery;
use App\Model\Query\Family\FamilyListQuery;
use App\Model\Repository\AgencyRepository;
use App\Model\Repository\OptionRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Table\AgencyTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Agency\AgencyDocuments\AgencyDocumentsControl;
use App\UI\Admin\Control\Agency\AgencyDocuments\AgencyDocumentsControlFactory;
use App\UI\Admin\Control\Agency\AgencyList\AgencyListPresenterTrait;
use App\UI\Admin\Form\Agency\AgencyUpdate\AgencyUpdateFormFactory;
use Nette\Application\UI\Form;

class AgencyPresenter extends AdminPresenter
{
	use AgencyListPresenterTrait;

	private int $agencyId = 0;

	private ?AgencyDetail $agency = null;

	public function __construct(
		private readonly AgencyRepository $agencyRepository,
		private readonly BabysitterListQuery $babysitterListQuery,
		private readonly FamilyListQuery $familyListQuery,
		private readonly OptionRepository $optionRepository,
		private readonly AgencyUpdateFormFactory $agencyUpdateFormFactory,
		private readonly AgencyDocumentsControlFactory $agencyDocumentsControlFactory,
		private readonly ChangeAuditLogger $changeAuditLogger,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::AGENCY->value;
	}

	public function actionDefault(?int $status = null, ?int $country = null): void
	{
		$this->template->status = $status;
		$this->template->country = $country;
		$this->template->countries = $this->optionRepository->findOptions(Codelist::COUNTRY);
		$this->template->statuses = $this->optionRepository->findOptions(Codelist::PARTNER_STATUS);
		$this->template->canManageAgency = $this->getUser()->isAllowed(Resource::AGENCY->value);
	}

	public function actionUpdate(int $id): void
	{
		if (!$this->getUser()->isAllowed(Resource::AGENCY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$this->agencyId = $id;
		$this->agency = $this->agencyRepository->find($id);
		if ($this->agency === null) {
			$this->error('Agentúra neexistuje.', 404);
		}

		$this->template->id = $id;
		$this->template->agency = $this->agency;
		$this->template->canManageAgency = $this->getUser()->isAllowed(Resource::AGENCY->value);
		$this->template->canOpenBabysitter = $this->getUser()->isAllowed(Resource::BABYSITTER->value);
		$this->template->canOpenFamily = $this->getUser()->isAllowed(Resource::FAMILY->value);
		$this->template->babysitterRows = $this->babysitterListQuery->findForAgency($id);
		$this->template->familyRows = $this->familyListQuery->findForAgency($id);
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	protected function createComponentAgencyUpdateForm(): Form
	{
		return $this->agencyUpdateFormFactory->create(
			$this->getAgency(),
			$this->optionRepository->findOptions(Codelist::COUNTRY, withEmpty: true),
			$this->optionRepository->findOptions(Codelist::PARTNER_STATUS, withEmpty: true),
		);
	}

	protected function createComponentCreateAgencyForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::AGENCY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Pridať novú agentúru',
			'Naozaj chcete vytvoriť novú agentúru?',
			$this->createAgencyFormSucceeded(...),
		);
	}

	protected function createComponentAgencyDocuments(): AgencyDocumentsControl
	{
		return $this->agencyDocumentsControlFactory->create()
			->setContext($this->agencyId);
	}

	private function createAgencyFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::AGENCY->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->agencyRepository->createEmptyAgency();
		$this->changeAuditLogger->logCreated('agency.update', AgencyTableMap::TABLE_NAME, $id, 'Agentúra');
		$this->redirect('update', $id);
	}

	private function getAgency(): AgencyDetail
	{
		if ($this->agency === null) {
			$this->agency = $this->agencyRepository->find($this->agencyId);
			if ($this->agency === null) {
				$this->error('Agentúra neexistuje.', 404);
			}
		}

		return $this->agency;
	}
}
