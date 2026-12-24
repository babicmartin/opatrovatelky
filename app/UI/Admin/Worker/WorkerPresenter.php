<?php declare(strict_types=1);

namespace App\UI\Admin\Worker;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Repository\BabysitterRepository;
use App\Model\Repository\OptionRepository;
use App\Model\Service\Audit\ChangeAuditLogger;
use App\Model\Table\OpatrovatelkaTableMap;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Filter\AlphabetFilter\AlphabetFilterPresenterTrait;
use App\UI\Admin\Control\Worker\WorkerList\WorkerListPresenterTrait;
use Nette\Application\UI\Form;

class WorkerPresenter extends AdminPresenter
{
	use AlphabetFilterPresenterTrait;
	use WorkerListPresenterTrait;

	public function __construct(
		private readonly BabysitterRepository $babysitterRepository,
		private readonly OptionRepository $optionRepository,
		private readonly ChangeAuditLogger $changeAuditLogger,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::WORKER->value;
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

		$canManageWorkers = $this->getUser()->isLoggedIn()
			&& $this->getUser()->isAllowed(Resource::WORKER_MANAGEMENT->value);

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
		$this->template->canManageWorkers = $canManageWorkers;
		$this->template->activeWorkerCount = $canManageWorkers ? $this->babysitterRepository->countActiveWorkers() : 0;

		$this->template->countries = $this->optionRepository->findOptions(Codelist::COUNTRY);
		$this->template->languages = $this->optionRepository->findOptions(Codelist::LANGUAGE);
		$this->template->workingStatuses = $this->optionRepository->findOptions(Codelist::WORKING_STATUS);
		$this->template->genders = $this->optionRepository->findOptions(Codelist::GENDER);
		$this->template->yesNoOptions = $this->optionRepository->findOptions(Codelist::YES_NO);
		$this->template->agencies = $this->optionRepository->findOptions(Codelist::AGENCY);
		$this->template->statuses = $this->optionRepository->findOptions(Codelist::BABYSITTER_STATUS);
	}

	public function handleCreate(): void
	{
		$this->redirect('default');
	}

	protected function createComponentCreateWorkerForm(): Form
	{
		if (!$this->getUser()->isAllowed(Resource::WORKER->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		return $this->createConfirmedCreateForm(
			'Pridať nového pracovníka',
			'Naozaj chcete vytvoriť nového pracovníka?',
			$this->createWorkerFormSucceeded(...),
		);
	}

	private function createWorkerFormSucceeded(Form $form): void
	{
		if (!$this->getUser()->isAllowed(Resource::WORKER->value)) {
			$this->error('Prístup zamietnutý', 403);
		}

		$id = $this->babysitterRepository->createEmptyWorker();
		$this->changeAuditLogger->logCreated('babysitter.main', OpatrovatelkaTableMap::TABLE_NAME, $id, 'Pracovník', [
			'created_as' => 'worker',
		]);
		$this->redirect(':Admin:Babysitter:update', $id);
	}
}
