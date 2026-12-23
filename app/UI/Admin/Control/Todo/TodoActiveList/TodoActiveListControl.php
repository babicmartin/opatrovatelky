<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Todo\TodoActiveList;

use App\Model\Repository\TodoClientRepository;
use App\Model\Security\Authorization\TodoAccessPolicy;
use Nette\Application\UI\Control;

class TodoActiveListControl extends Control
{
	private ?int $statusId = null;

	public function __construct(
		private readonly TodoClientRepository $todoClientRepository,
		private readonly TodoAccessPolicy $policy,
	) {
	}

	public function setStatusFilter(?int $statusId): static
	{
		$this->statusId = $statusId;

		return $this;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/TodoActiveListControl.latte');
		$template->rows = $this->todoClientRepository->findActiveTodoRows(
			$this->policy->getCurrentUserId(),
			$this->policy->canViewAll(),
			$this->statusId,
		);
		$template->canManage = $this->policy->canManage();
		$template->render();
	}
}
