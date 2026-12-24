<?php declare(strict_types=1);

namespace App\UI\Admin\Proposal;

use App\Model\Enum\Acl\Resource;
use App\Model\Enum\Codelist\Codelist;
use App\Model\Repository\BabysitterRepository;
use App\Model\Repository\FamilyProposalRepository;
use App\Model\Repository\FamilyRepository;
use App\Model\Repository\OptionRepository;
use App\UI\Admin\AdminPresenter;
use App\UI\Admin\Control\Proposal\ProposalList\ProposalListPresenterTrait;
use App\UI\Admin\Form\Proposal\ProposalUpdate\ProposalUpdateFormFactory;
use Nette\Application\UI\Form;

class ProposalPresenter extends AdminPresenter
{
	use ProposalListPresenterTrait;

	private int $proposalId = 0;

	/** @var array<string, mixed>|null */
	private ?array $proposal = null;

	public function __construct(
		private readonly FamilyProposalRepository $familyProposalRepository,
		private readonly FamilyRepository $familyRepository,
		private readonly BabysitterRepository $babysitterRepository,
		private readonly OptionRepository $optionRepository,
		private readonly ProposalUpdateFormFactory $proposalUpdateFormFactory,
	) {
		parent::__construct();
	}

	protected function getResource(): string
	{
		return Resource::PROPOSAL->value;
	}

	public function actionDefault(?int $page = null): void
	{
	}

	public function actionUpdate(int $id): void
	{
		$this->proposalId = $id;
		$this->proposal = $this->familyProposalRepository->findUpdateRow($id);
		if ($this->proposal === null) {
			$this->error('Návrh neexistuje.');
		}

		$this->template->proposal = $this->proposal;
		$this->template->canOpenFamily = $this->getUser()->isAllowed(Resource::FAMILY->value)
			&& $this->familyRepository->exists((int) $this->proposal['familyId']);
	}

	protected function createComponentProposalUpdateForm(): Form
	{
		$proposal = $this->proposal ?? $this->familyProposalRepository->findUpdateRow($this->proposalId);
		if ($proposal === null) {
			$this->error('Návrh neexistuje.');
		}

		return $this->proposalUpdateFormFactory->create(
			$proposal,
			$this->optionRepository->findOptions(Codelist::PROPOSAL_STATUS, withEmpty: true),
			$this->babysitterRepository->findOptionsForProposal((int) $proposal['babysitterId']),
		);
	}
}
