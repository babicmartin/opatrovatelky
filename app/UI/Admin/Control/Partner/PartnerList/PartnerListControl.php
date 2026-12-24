<?php declare(strict_types=1);

namespace App\UI\Admin\Control\Partner\PartnerList;

use App\Model\DTO\Company\CompanyListRow;
use App\Model\Enum\Company\CompanyType;
use App\Model\Query\Company\CompanyListFilter;
use App\Model\Query\Company\CompanyListQuery;
use Nette\Application\UI\Control;

class PartnerListControl extends Control
{
	private CompanyListFilter $filter;

	/** @var list<CompanyListRow>|null */
	private ?array $rows = null;

	public function __construct(
		private readonly CompanyListQuery $companyListQuery,
	) {
		$this->filter = new CompanyListFilter();
	}

	public function setFilter(CompanyListFilter $filter): static
	{
		$this->filter = $filter;

		return $this;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		$template->setFile(__DIR__ . '/templates/PartnerListControl.latte');
		$template->rows = $this->getRows();
		$template->render();
	}

	/**
	 * @return list<CompanyListRow>
	 */
	private function getRows(): array
	{
		return $this->rows ??= $this->companyListQuery->find(CompanyType::PARTNER, $this->filter);
	}
}
